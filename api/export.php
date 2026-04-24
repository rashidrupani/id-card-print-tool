<?php
/**
 * ID Card Print Tool – export.php
 * POST /api/export.php
 * Builds PDF / PNG / JPG output. Supports left-right, top-bottom, duplex layouts.
 */

session_start();
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'error' => 'Method not allowed.']);
    exit;
}

require_once '../includes/config.php';
require_once '../includes/validation.php';
require_once '../includes/image_processing.php';
require_once '../includes/cleanup.php';

// ── Parse & sanitize payload ──────────────────────────────────────────────
$body    = file_get_contents('php://input');
$payload = json_decode($body, true);

if (json_last_error() !== JSON_ERROR_NONE) {
    http_response_code(400);
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'error' => 'Invalid JSON.']);
    exit;
}

$format     = $payload['format']     ?? 'pdf';
$quality    = $payload['quality']    ?? 'medium';
$layout     = $payload['layout']     ?? 'left-right';
$copies     = (int)($payload['copies']     ?? 1);
$width_pct  = (float)($payload['width_pct']  ?? 85);
$spacing_mm = (float)($payload['spacing_mm'] ?? 6);   // between copy rows
$inner_mm   = (float)($payload['inner_mm']   ?? 4);   // gap between front & back
$cnics      = $payload['cnics']      ?? [];

$format     = in_array($format,  ['pdf','png','jpg'],                   true) ? $format  : 'pdf';
$quality    = in_array($quality, ['high','medium','low'],               true) ? $quality : 'medium';
$layout     = in_array($layout,  ['left-right','top-bottom','duplex'],  true) ? $layout  : 'left-right';
$copies     = max(1, min(16, $copies));
$width_pct  = max(30.0, min(100.0, $width_pct));
$spacing_mm = max(0.0,  min(30.0,  $spacing_mm));
$inner_mm   = max(0.0,  min(20.0,  $inner_mm));

$dpi = DPI_SETTINGS[$quality];

if (empty($cnics) || !is_array($cnics)) {
    http_response_code(400);
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'error' => 'No card data provided.']);
    exit;
}

// ── Validate file references ──────────────────────────────────────────────
foreach ($cnics as &$cnic) {
    $front = $cnic['front_file'] ?? null;
    $back  = $cnic['back_file']  ?? null;

    if (!$front || !validate_processed_filename($front)) {
        http_response_code(400);
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'error' => 'Invalid file reference.']);
        exit;
    }

    $cnic['front_path'] = PROCESSED_DIR . basename($front);
    $cnic['back_path']  = ($back && validate_processed_filename($back))
                          ? PROCESSED_DIR . basename($back)
                          : null;

    if (!file_exists($cnic['front_path'])) {
        http_response_code(400);
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'error' => 'Processed file not found. Please re-upload.']);
        exit;
    }
}
unset($cnic);

// ── Build & output ────────────────────────────────────────────────────────
$filename = 'idcard_' . date('Ymd_His');

try {
    if ($layout === 'duplex') {
        // Duplex: page 1 = all fronts, page 2 = all backs
        build_and_output_duplex($cnics, $copies, $width_pct, $spacing_mm, $dpi, $format, $quality, $filename);
    } else {
        $composite = build_composite($cnics, $layout, $copies, $width_pct, $spacing_mm, $inner_mm, $dpi);
        if (!$composite) throw new RuntimeException('Failed to build composite image.');
        output_composite($composite, $format, $quality, $dpi, $filename);
        free_composite($composite);
    }
} catch (Exception $e) {
    http_response_code(500);
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'error' => sanitize_string($e->getMessage())]);
}
exit;

// ═══════════════════════════════════════════════════════════════════════════
// DUPLEX OUTPUT
// ═══════════════════════════════════════════════════════════════════════════

function build_and_output_duplex(array $cnics, int $copies, float $width_pct,
                                  float $spacing_mm, int $dpi, string $format,
                                  string $quality, string $filename): void
{
    // Build page1 (all fronts) and page2 (all backs) as separate composites
    $p1 = build_duplex_page($cnics, 'front', $copies, $width_pct, $spacing_mm, $dpi);
    $p2 = build_duplex_page($cnics, 'back',  $copies, $width_pct, $spacing_mm, $dpi);

    if ($format === 'pdf') {
        output_duplex_pdf($p1, $p2, $dpi, $filename);
    } elseif ($format === 'png') {
        // For PNG/JPG in duplex: output page1 only (page2 as separate would need zip)
        // We stack both pages vertically as a tall image
        $stacked = stack_pages($p1, $p2);
        header('Content-Type: image/png');
        header('Content-Disposition: attachment; filename="'.$filename.'_duplex.png"');
        header('Cache-Control: no-cache, no-store, must-revalidate');
        if (IMG_BACKEND === 'imagick') {
            $stacked->setImageFormat('png');
            echo $stacked->getImageBlob();
            $stacked->clear();
        } else {
            imagepng($stacked, null, 3);
            imagedestroy($stacked);
        }
    } else { // jpg
        $q = ['high'=>95,'medium'=>82,'low'=>65][$quality] ?? 82;
        $stacked = stack_pages($p1, $p2);
        header('Content-Type: image/jpeg');
        header('Content-Disposition: attachment; filename="'.$filename.'_duplex.jpg"');
        header('Cache-Control: no-cache, no-store, must-revalidate');
        if (IMG_BACKEND === 'imagick') {
            $stacked->setImageFormat('jpeg');
            $stacked->setImageCompressionQuality($q);
            echo $stacked->getImageBlob();
            $stacked->clear();
        } else {
            imagejpeg($stacked, null, $q);
            imagedestroy($stacked);
        }
    }

    free_composite($p1);
    free_composite($p2);
}

/**
 * Build one page of duplex output: copies of either front or back,
 * arranged as a column of rows centred on A4.
 */
function build_duplex_page(array $cnics, string $side, int $copies,
                             float $width_pct, float $spacing_mm, int $dpi)
{
    $mm   = $dpi / 25.4;
    $a4_w = (int)round(A4_WIDTH_MM  * $mm);
    $a4_h = (int)round(A4_HEIGHT_MM * $mm);
    $marg = (int)round(A4_MARGIN_MM * $mm);
    $gap  = (int)round($spacing_mm  * $mm);

    $avail_w = $a4_w - 2 * $marg;

    $ref_path = $cnics[0]['front_path']; // always use front for dimensions
    $dims     = get_image_dimensions($ref_path);
    if (!$dims) throw new RuntimeException('Cannot read image dimensions.');

    $unit_w = (int)round($avail_w * $width_pct / 100);
    $unit_h = (int)round($unit_w * $dims['height'] / $dims['width']);
    $x_off  = $marg + (int)round(($avail_w - $unit_w) / 2);

    $canvas_h = max($a4_h, $marg * 2 + $copies * $unit_h + max(0, $copies - 1) * $gap);

    $img_path_key = $side === 'front' ? 'front_path' : 'back_path';

    if (IMG_BACKEND === 'imagick') {
        $canvas = new Imagick();
        $canvas->newImage($a4_w, $canvas_h, new ImagickPixel('white'));
        $canvas->setImageFormat('png');
        $canvas->setImageResolution($dpi, $dpi);
        $canvas->setImageUnits(imagick::RESOLUTION_PIXELSPERINCH);

        for ($i = 0; $i < $copies; $i++) {
            $y = $marg + $i * ($unit_h + $gap);
            if ($y + $unit_h > $canvas_h - $marg) break;

            $src_path = $cnics[0][$img_path_key] ?? null;
            if ($src_path && file_exists($src_path)) {
                $tile = new Imagick($src_path);
                $tile->resizeImage($unit_w, $unit_h, Imagick::FILTER_LANCZOS, 1);
                $tile->stripImage();
                $canvas->compositeImage($tile, Imagick::COMPOSITE_OVER, $x_off, $y);
                $tile->clear();
            } else {
                // placeholder: draw a grey rect
                $draw = new ImagickDraw();
                $draw->setFillColor('#f1f5f9');
                $draw->setStrokeColor('#cbd5e1');
                $draw->setStrokeWidth(1);
                $draw->rectangle($x_off, $y, $x_off + $unit_w - 1, $y + $unit_h - 1);
                $canvas->drawImage($draw);
            }
        }
        return $canvas;
    }

    // GD
    $canvas = imagecreatetruecolor($a4_w, $canvas_h);
    imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));

    for ($i = 0; $i < $copies; $i++) {
        $y = $marg + $i * ($unit_h + $gap);
        if ($y + $unit_h > $canvas_h - $marg) break;

        $src_path = $cnics[0][$img_path_key] ?? null;
        if ($src_path && file_exists($src_path)) {
            $tile = @imagecreatefrompng($src_path);
            if ($tile) {
                imagecopyresampled($canvas, $tile, $x_off, $y, 0, 0,
                    $unit_w, $unit_h, imagesx($tile), imagesy($tile));
                imagedestroy($tile);
            }
        }
    }
    return $canvas;
}

function stack_pages($p1, $p2) {
    if (IMG_BACKEND === 'imagick') {
        $g1 = $p1->getImageGeometry();
        $g2 = $p2->getImageGeometry();
        $w  = max($g1['width'], $g2['width']);
        $h  = $g1['height'] + $g2['height'];
        $out = new Imagick();
        $out->newImage($w, $h, new ImagickPixel('white'));
        $out->setImageFormat('png');
        $out->compositeImage($p1, Imagick::COMPOSITE_OVER, 0, 0);
        $out->compositeImage($p2, Imagick::COMPOSITE_OVER, 0, $g1['height']);
        return $out;
    }
    $w1 = imagesx($p1); $h1 = imagesy($p1);
    $w2 = imagesx($p2); $h2 = imagesy($p2);
    $out = imagecreatetruecolor(max($w1,$w2), $h1+$h2);
    imagefill($out, 0, 0, imagecolorallocate($out, 255,255,255));
    imagecopy($out, $p1, 0,  0, 0, 0, $w1, $h1);
    imagecopy($out, $p2, 0, $h1, 0, 0, $w2, $h2);
    return $out;
}

function output_duplex_pdf($p1, $p2, int $dpi, string $filename): void {
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="'.$filename.'_duplex.pdf"');
    header('Cache-Control: no-cache, no-store, must-revalidate');

    if (IMG_BACKEND === 'imagick') {
        // Combine into multi-page PDF
        $pdf = new Imagick();
        $p1->setImageFormat('pdf');
        $p1->setImageResolution($dpi, $dpi);
        $p2->setImageFormat('pdf');
        $p2->setImageResolution($dpi, $dpi);
        $pdf->addImage($p1);
        $pdf->addImage($p2);
        $pdf->setImageFormat('pdf');
        echo $pdf->getImagesBlob();
        $pdf->clear();
        return;
    }

    // GD fallback: two-page PDF using two PNG embeds
    ob_start(); imagepng($p1); $png1 = ob_get_clean();
    ob_start(); imagepng($p2); $png2 = ob_get_clean();
    echo build_two_page_pdf($png1, imagesx($p1), imagesy($p1),
                             $png2, imagesx($p2), imagesy($p2), $dpi);
}

// ═══════════════════════════════════════════════════════════════════════════
// SINGLE-PAGE COMPOSITE (left-right / top-bottom)
// ═══════════════════════════════════════════════════════════════════════════

function build_composite(array $cnics, string $layout, int $copies,
                          float $width_pct, float $spacing_mm, float $inner_mm, int $dpi)
{
    if (IMG_BACKEND === 'imagick') {
        return build_composite_imagick($cnics, $layout, $copies, $width_pct, $spacing_mm, $inner_mm, $dpi);
    }
    if (IMG_BACKEND === 'gd') {
        return build_composite_gd($cnics, $layout, $copies, $width_pct, $spacing_mm, $inner_mm, $dpi);
    }
    throw new RuntimeException('No image processing library available.');
}

function build_composite_imagick(array $cnics, string $layout, int $copies,
                                   float $width_pct, float $spacing_mm, float $inner_mm, int $dpi): Imagick
{
    $mm      = $dpi / 25.4;
    $a4_w    = (int)round(A4_WIDTH_MM  * $mm);
    $a4_h    = (int)round(A4_HEIGHT_MM * $mm);
    $marg    = (int)round(A4_MARGIN_MM * $mm);
    $row_gap = (int)round($spacing_mm  * $mm);  // between copy rows
    $in_gap  = (int)round($inner_mm    * $mm);  // between front & back

    $avail_w = $a4_w - 2 * $marg;

    $ref_dims = get_image_dimensions($cnics[0]['front_path']);
    if (!$ref_dims) throw new RuntimeException('Cannot read image dimensions.');
    $ref_w = $ref_dims['width'];
    $ref_h = $ref_dims['height'];
    $aspect = $ref_w / $ref_h;

    if ($layout === 'left-right') {
        $total_w = (int)round($avail_w * $width_pct / 100);
        $unit_w  = (int)round(($total_w - $in_gap) / 2);
        $unit_h  = (int)round($unit_w / $aspect);
        $row_h   = $unit_h;
        $x_start = $marg + (int)round(($avail_w - $total_w) / 2);
    } else { // top-bottom
        $unit_w  = (int)round($avail_w * $width_pct / 100);
        $unit_h  = (int)round($unit_w / $aspect);
        $row_h   = $unit_h * 2 + $in_gap;
        $x_start = $marg + (int)round(($avail_w - $unit_w) / 2);
    }

    $canvas_h = max($a4_h, $marg * 2 + $copies * $row_h + max(0, $copies - 1) * $row_gap);

    $canvas = new Imagick();
    $canvas->newImage($a4_w, $canvas_h, new ImagickPixel('white'));
    $canvas->setImageFormat('png');
    $canvas->setImageResolution($dpi, $dpi);
    $canvas->setImageUnits(imagick::RESOLUTION_PIXELSPERINCH);

    for ($i = 0; $i < $copies; $i++) {
        $y = $marg + $i * ($row_h + $row_gap);
        if ($y + $row_h > $canvas_h - $marg) break;

        $front_img = new Imagick($cnics[0]['front_path']);
        $front_img->resizeImage($unit_w, $unit_h, Imagick::FILTER_LANCZOS, 1);
        $front_img->stripImage();
        $canvas->compositeImage($front_img, Imagick::COMPOSITE_OVER, $x_start, $y);
        $front_img->clear();

        $back_path = $cnics[0]['back_path'] ?? null;
        if ($back_path && file_exists($back_path)) {
            $back_img = new Imagick($back_path);
            $back_img->resizeImage($unit_w, $unit_h, Imagick::FILTER_LANCZOS, 1);
            $back_img->stripImage();
            if ($layout === 'left-right') {
                $canvas->compositeImage($back_img, Imagick::COMPOSITE_OVER,
                    $x_start + $unit_w + $in_gap, $y);
            } else {
                $canvas->compositeImage($back_img, Imagick::COMPOSITE_OVER,
                    $x_start, $y + $unit_h + $in_gap);
            }
            $back_img->clear();
        }
    }
    return $canvas;
}

function build_composite_gd(array $cnics, string $layout, int $copies,
                              float $width_pct, float $spacing_mm, float $inner_mm, int $dpi)
{
    $mm      = $dpi / 25.4;
    $a4_w    = (int)round(A4_WIDTH_MM  * $mm);
    $a4_h    = (int)round(A4_HEIGHT_MM * $mm);
    $marg    = (int)round(A4_MARGIN_MM * $mm);
    $row_gap = (int)round($spacing_mm  * $mm);
    $in_gap  = (int)round($inner_mm    * $mm);
    $avail_w = $a4_w - 2 * $marg;

    $ref = @getimagesize($cnics[0]['front_path']);
    if (!$ref) throw new RuntimeException('Cannot read image dimensions.');
    $aspect = $ref[0] / $ref[1];

    if ($layout === 'left-right') {
        $total_w = (int)round($avail_w * $width_pct / 100);
        $unit_w  = (int)round(($total_w - $in_gap) / 2);
        $unit_h  = (int)round($unit_w / $aspect);
        $row_h   = $unit_h;
        $x_start = $marg + (int)round(($avail_w - $total_w) / 2);
    } else {
        $unit_w  = (int)round($avail_w * $width_pct / 100);
        $unit_h  = (int)round($unit_w / $aspect);
        $row_h   = $unit_h * 2 + $in_gap;
        $x_start = $marg + (int)round(($avail_w - $unit_w) / 2);
    }

    $canvas_h = max($a4_h, $marg * 2 + $copies * $row_h + max(0, $copies - 1) * $row_gap);
    $canvas   = imagecreatetruecolor($a4_w, $canvas_h);
    imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));

    for ($i = 0; $i < $copies; $i++) {
        $y = $marg + $i * ($row_h + $row_gap);
        if ($y + $row_h > $canvas_h - $marg) break;

        $front = @imagecreatefrompng($cnics[0]['front_path']);
        if ($front) {
            imagecopyresampled($canvas, $front, $x_start, $y, 0, 0,
                $unit_w, $unit_h, imagesx($front), imagesy($front));
            imagedestroy($front);
        }

        $back_path = $cnics[0]['back_path'] ?? null;
        if ($back_path && file_exists($back_path)) {
            $back = @imagecreatefrompng($back_path);
            if ($back) {
                $bx = ($layout === 'left-right') ? $x_start + $unit_w + $in_gap : $x_start;
                $by = ($layout === 'top-bottom')  ? $y + $unit_h + $in_gap       : $y;
                imagecopyresampled($canvas, $back, $bx, $by, 0, 0,
                    $unit_w, $unit_h, imagesx($back), imagesy($back));
                imagedestroy($back);
            }
        }
    }
    return $canvas;
}

// ═══════════════════════════════════════════════════════════════════════════
// OUTPUT HELPERS
// ═══════════════════════════════════════════════════════════════════════════

function output_composite($composite, string $format, string $quality, int $dpi, string $filename): void {
    switch ($format) {
        case 'pdf': output_as_pdf($composite, $filename, $dpi); break;
        case 'png': output_as_png($composite, $filename);       break;
        case 'jpg': output_as_jpg($composite, $filename, $quality); break;
    }
}

function output_as_pdf($composite, string $filename, int $dpi): void {
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="'.$filename.'.pdf"');
    header('Cache-Control: no-cache, no-store, must-revalidate');

    if (IMG_BACKEND === 'imagick') {
        $composite->setImageFormat('pdf');
        $composite->setImageResolution($dpi, $dpi);
        $composite->setImagePage((int)round(A4_WIDTH_MM*$dpi/25.4),(int)round(A4_HEIGHT_MM*$dpi/25.4),0,0);
        echo $composite->getImageBlob();
        return;
    }
    ob_start(); imagepng($composite); $png = ob_get_clean();
    echo build_simple_pdf($png, imagesx($composite), imagesy($composite), $dpi);
}

function output_as_png($composite, string $filename): void {
    header('Content-Type: image/png');
    header('Content-Disposition: attachment; filename="'.$filename.'.png"');
    header('Cache-Control: no-cache, no-store, must-revalidate');
    if (IMG_BACKEND === 'imagick') { $composite->setImageFormat('png'); echo $composite->getImageBlob(); return; }
    imagepng($composite, null, 3);
}

function output_as_jpg($composite, string $filename, string $ql): void {
    $q = ['high'=>95,'medium'=>82,'low'=>65][$ql] ?? 82;
    header('Content-Type: image/jpeg');
    header('Content-Disposition: attachment; filename="'.$filename.'.jpg"');
    header('Cache-Control: no-cache, no-store, must-revalidate');
    if (IMG_BACKEND === 'imagick') {
        $composite->setImageFormat('jpeg');
        $composite->setImageCompressionQuality($q);
        $composite->setImageBackgroundColor('white');
        $composite->setImageAlphaChannel(Imagick::ALPHACHANNEL_REMOVE);
        echo $composite->getImageBlob();
        return;
    }
    imagejpeg($composite, null, $q);
}

function free_composite($c): void {
    if (IMG_BACKEND === 'imagick' && $c instanceof Imagick) { $c->clear(); }
    elseif (is_resource($c) || (is_object($c) && get_class($c) === 'GdImage')) { imagedestroy($c); }
}

// ── Simple single-page PDF (GD fallback) ─────────────────────────────────
function build_simple_pdf(string $png, int $iw, int $ih, int $dpi): string {
    $pw = 595; $ph = 842;
    $wpx = round($iw*72/$dpi); $hpx = round($ih*72/$dpi);
    if ($wpx>$pw||$hpx>$ph) { $s=min($pw/$wpx,$ph/$hpx); $wpx=round($wpx*$s); $hpx=round($hpx*$s); }
    $x=round(($pw-$wpx)/2); $y=round(($ph-$hpx)/2);
    $pl=strlen($png);
    $o=[]; $o[1]="1 0 obj\n<</Type/Catalog/Pages 2 0 R>>\nendobj\n";
    $o[2]="2 0 obj\n<</Type/Pages/Kids[3 0 R]/Count 1>>\nendobj\n";
    $o[3]="3 0 obj\n<</Type/Page/Parent 2 0 R/MediaBox[0 0 $pw $ph]/Contents 4 0 R/Resources<</XObject<</I 5 0 R>>>>>>\nendobj\n";
    $s="q\n$wpx 0 0 $hpx $x $y cm\n/I Do\nQ\n";
    $o[4]="4 0 obj\n<</Length ".strlen($s).">>\nstream\n".$s."\nendstream\nendobj\n";
    $o[5]="5 0 obj\n<</Type/XObject/Subtype/Image/Width $iw/Height $ih/ColorSpace/DeviceRGB/BitsPerComponent 8/Filter/FlateDecode/Length $pl>>\nstream\n".$png."\nendstream\nendobj\n";
    $pdf="%PDF-1.4\n"; $off=[];
    foreach($o as $n=>$obj){$off[$n]=strlen($pdf);$pdf.=$obj;}
    $xo=strlen($pdf); $cnt=count($o)+1;
    $pdf.="xref\n0 $cnt\n0000000000 65535 f \n";
    foreach($off as $v){$pdf.=str_pad($v,10,'0',STR_PAD_LEFT)." 00000 n \n";}
    $pdf.="trailer\n<</Size $cnt/Root 1 0 R>>\nstartxref\n$xo\n%%EOF\n";
    return $pdf;
}

// ── Two-page PDF (GD duplex fallback) ────────────────────────────────────
function build_two_page_pdf(string $png1, int $w1, int $h1,
                             string $png2, int $w2, int $h2, int $dpi): string
{
    $pw=595; $ph=842;
    $scale_page = function($iw,$ih,$pw,$ph,$dpi) {
        $wpx=round($iw*72/$dpi); $hpx=round($ih*72/$dpi);
        if($wpx>$pw||$hpx>$ph){$s=min($pw/$wpx,$ph/$hpx);$wpx=round($wpx*$s);$hpx=round($hpx*$s);}
        return [round(($pw-$wpx)/2),round(($ph-$hpx)/2),$wpx,$hpx];
    };
    [$x1,$y1,$wp1,$hp1] = $scale_page($w1,$h1,$pw,$ph,$dpi);
    [$x2,$y2,$wp2,$hp2] = $scale_page($w2,$h2,$pw,$ph,$dpi);
    $l1=strlen($png1); $l2=strlen($png2);
    $o=[];
    $o[1]="1 0 obj\n<</Type/Catalog/Pages 2 0 R>>\nendobj\n";
    $o[2]="2 0 obj\n<</Type/Pages/Kids[3 0 R 6 0 R]/Count 2>>\nendobj\n";
    $o[3]="3 0 obj\n<</Type/Page/Parent 2 0 R/MediaBox[0 0 $pw $ph]/Contents 4 0 R/Resources<</XObject<</I1 5 0 R>>>>>>\nendobj\n";
    $s1="q\n$wp1 0 0 $hp1 $x1 $y1 cm\n/I1 Do\nQ\n";
    $o[4]="4 0 obj\n<</Length ".strlen($s1).">>\nstream\n".$s1."\nendstream\nendobj\n";
    $o[5]="5 0 obj\n<</Type/XObject/Subtype/Image/Width $w1/Height $h1/ColorSpace/DeviceRGB/BitsPerComponent 8/Filter/FlateDecode/Length $l1>>\nstream\n".$png1."\nendstream\nendobj\n";
    $o[6]="6 0 obj\n<</Type/Page/Parent 2 0 R/MediaBox[0 0 $pw $ph]/Contents 7 0 R/Resources<</XObject<</I2 8 0 R>>>>>>\nendobj\n";
    $s2="q\n$wp2 0 0 $hp2 $x2 $y2 cm\n/I2 Do\nQ\n";
    $o[7]="7 0 obj\n<</Length ".strlen($s2).">>\nstream\n".$s2."\nendstream\nendobj\n";
    $o[8]="8 0 obj\n<</Type/XObject/Subtype/Image/Width $w2/Height $h2/ColorSpace/DeviceRGB/BitsPerComponent 8/Filter/FlateDecode/Length $l2>>\nstream\n".$png2."\nendstream\nendobj\n";
    $pdf="%PDF-1.4\n"; $off=[];
    foreach($o as $n=>$obj){$off[$n]=strlen($pdf);$pdf.=$obj;}
    $xo=strlen($pdf); $cnt=count($o)+1;
    $pdf.="xref\n0 $cnt\n0000000000 65535 f \n";
    foreach($off as $v){$pdf.=str_pad($v,10,'0',STR_PAD_LEFT)." 00000 n \n";}
    $pdf.="trailer\n<</Size $cnt/Root 1 0 R>>\nstartxref\n$xo\n%%EOF\n";
    return $pdf;
}

function validate_processed_filename(string $name): bool {
    return (bool)preg_match('/^(front|back)_[a-f0-9]{16}\.png$/i', $name);
}
