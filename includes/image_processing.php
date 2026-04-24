<?php
/**
 * CNIC Merger – Image Processing Library
 * Supports Imagick (preferred) with GD fallback.
 */

/**
 * Convert a PDF page to a PNG image file.
 *
 * @param string $pdf_path   Absolute path to PDF
 * @param int    $page        0-indexed page number
 * @param int    $dpi         Resolution in DPI
 * @param string $out_path    Output PNG path
 * @return array              ['ok' => bool, 'path' => string|null, 'error' => string|null]
 */
function pdf_page_to_image(string $pdf_path, int $page, int $dpi, string $out_path): array {
    if (IMG_BACKEND === 'imagick') {
        return pdf_page_to_image_imagick($pdf_path, $page, $dpi, $out_path);
    }

    return ['ok' => false, 'path' => null,
            'error' => 'PDF processing requires Imagick or GhostScript. Please install the PHP Imagick extension.'];
}

/**
 * Convert PDF page using Imagick + GhostScript.
 */
function pdf_page_to_image_imagick(string $pdf_path, int $page, int $dpi, string $out_path): array {
    try {
        $imagick = new Imagick();
        $imagick->setResolution($dpi, $dpi);

        // Load specific page only (prevents loading full PDF into memory)
        $imagick->readImage($pdf_path . '[' . $page . ']');
        $imagick->setImageFormat('png');

        // Flatten: merge alpha onto white background (for PDFs with transparency)
        $imagick->setImageBackgroundColor('white');
        $imagick->setImageAlphaChannel(Imagick::ALPHACHANNEL_REMOVE);

        // Strip metadata (privacy + size reduction)
        $imagick->stripImage();

        // Check dimensions
        $geom = $imagick->getImageGeometry();
        if ($geom['width'] > MAX_DIMENSION_PX || $geom['height'] > MAX_DIMENSION_PX) {
            $imagick->clear();
            return ['ok' => false, 'path' => null, 'error' => 'Extracted image exceeds maximum dimensions.'];
        }

        $imagick->writeImage($out_path);
        $imagick->clear();

        return ['ok' => true, 'path' => $out_path, 'error' => null];

    } catch (Exception $e) {
        return ['ok' => false, 'path' => null, 'error' => 'PDF processing failed: ' . sanitize_string($e->getMessage())];
    }
}

/**
 * Count pages in a PDF using Imagick.
 *
 * @param string $pdf_path
 * @return int  Number of pages (-1 on error)
 */
function pdf_page_count(string $pdf_path): int {
    if (IMG_BACKEND !== 'imagick') {
        return -1;
    }

    try {
        $imagick = new Imagick();
        // pingImage only reads metadata – far more efficient
        $imagick->pingImage($pdf_path);
        $count = $imagick->getNumberImages();
        $imagick->clear();
        return $count;
    } catch (Exception $e) {
        return -1;
    }
}

/**
 * Process an image file: validate dimensions, normalize format, strip metadata.
 *
 * @param string $src_path   Source image path
 * @param string $out_path   Output path
 * @param int    $dpi        Target DPI (metadata only, no actual resampling)
 * @return array
 */
function normalize_image(string $src_path, string $out_path, int $dpi = 150): array {
    if (IMG_BACKEND === 'imagick') {
        return normalize_image_imagick($src_path, $out_path, $dpi);
    }
    if (IMG_BACKEND === 'gd') {
        return normalize_image_gd($src_path, $out_path);
    }

    return ['ok' => false, 'path' => null, 'error' => 'No image processing library available.'];
}

function normalize_image_imagick(string $src_path, string $out_path, int $dpi): array {
    try {
        $imagick = new Imagick();
        $imagick->setResolution($dpi, $dpi);
        $imagick->readImage($src_path);

        // Collapse multi-frame images (e.g. animated GIF, multi-page) to first frame
        $imagick = $imagick->mergeImageLayers(Imagick::LAYERMETHOD_FLATTEN);

        // Auto-rotate based on EXIF orientation
        $imagick->autoOrient();

        // Flatten alpha onto white background
        $imagick->setImageBackgroundColor('white');
        $imagick->setImageAlphaChannel(Imagick::ALPHACHANNEL_REMOVE);

        // Strip EXIF/metadata
        $imagick->stripImage();

        // Sanity check dimensions
        $geom = $imagick->getImageGeometry();
        if ($geom['width'] > MAX_DIMENSION_PX || $geom['height'] > MAX_DIMENSION_PX) {
            $imagick->clear();
            return ['ok' => false, 'path' => null, 'error' => 'Image dimensions exceed maximum allowed size.'];
        }

        $imagick->setImageFormat('png');
        $imagick->writeImage($out_path);
        $imagick->clear();
        unset($imagick);

        return ['ok' => true, 'path' => $out_path, 'error' => null];

    } catch (Exception $e) {
        return ['ok' => false, 'path' => null, 'error' => 'Image processing failed: ' . sanitize_string($e->getMessage())];
    }
}

function normalize_image_gd(string $src_path, string $out_path): array {
    $info = @getimagesize($src_path);
    if (!$info) {
        return ['ok' => false, 'path' => null, 'error' => 'Cannot read image file. File may be corrupt.'];
    }

    $w        = $info[0];
    $h        = $info[1];
    $img_type = $info[2];

    if ($w > MAX_DIMENSION_PX || $h > MAX_DIMENSION_PX) {
        return ['ok' => false, 'path' => null, 'error' => 'Image dimensions exceed maximum allowed size.'];
    }

    // Load image using correct function for its actual type
    switch ($img_type) {
        case IMAGETYPE_JPEG:
            $src = @imagecreatefromjpeg($src_path);
            break;
        case IMAGETYPE_PNG:
            $src = @imagecreatefrompng($src_path);
            break;
        case IMAGETYPE_WEBP:
            $src = function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($src_path) : false;
            break;
        default:
            return ['ok' => false, 'path' => null, 'error' => 'Unsupported image format (type ' . $img_type . '). Use JPG or PNG.'];
    }

    if (!$src) {
        return ['ok' => false, 'path' => null, 'error' => 'GD failed to open the image. File may be corrupt or too large.'];
    }

    // Handle EXIF rotation for JPEGs
    if ($img_type === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
        $exif = @exif_read_data($src_path);
        if ($exif && isset($exif['Orientation'])) {
            $rotated = gd_auto_orient($src, (int)$exif['Orientation']);
            if ($rotated !== $src) {
                imagedestroy($src);
                $src = $rotated;
            }
            $w = imagesx($src);
            $h = imagesy($src);
        }
    }

    // Create white-background canvas (handles transparent PNGs correctly)
    $canvas = imagecreatetruecolor($w, $h);
    if (!$canvas) {
        imagedestroy($src);
        return ['ok' => false, 'path' => null, 'error' => 'Failed to create image canvas (out of memory?).'];
    }

    $white = imagecolorallocate($canvas, 255, 255, 255);
    imagefill($canvas, 0, 0, $white);

    // For PNGs with alpha: enable alpha blending before copy
    if ($img_type === IMAGETYPE_PNG) {
        imagealphablending($canvas, true);
        imagesavealpha($src, true);
    }

    imagecopy($canvas, $src, 0, 0, 0, 0, $w, $h);
    imagedestroy($src);

    $ok = imagepng($canvas, $out_path, 3);
    imagedestroy($canvas);

    if (!$ok) {
        return ['ok' => false, 'path' => null, 'error' => 'Failed to save processed image. Check directory permissions.'];
    }

    return ['ok' => true, 'path' => $out_path, 'error' => null];
}

/**
 * GD EXIF auto-orientation.
 */
function gd_auto_orient($image, int $orientation) {
    switch ($orientation) {
        case 3:
            return imagerotate($image, 180, 0);
        case 6:
            return imagerotate($image, -90, 0);
        case 8:
            return imagerotate($image, 90, 0);
        default:
            return $image;
    }
}

/**
 * Get image dimensions (width, height) from a file.
 *
 * @param string $path
 * @return array|null  ['width' => int, 'height' => int] or null
 */
function get_image_dimensions(string $path): ?array {
    if (IMG_BACKEND === 'imagick') {
        try {
            $imagick = new Imagick();
            $imagick->pingImage($path);
            $geom = $imagick->getImageGeometry();
            $imagick->clear();
            return ['width' => $geom['width'], 'height' => $geom['height']];
        } catch (Exception $e) {
            return null;
        }
    }

    $info = @getimagesize($path);
    if (!$info) {
        return null;
    }

    return ['width' => $info[0], 'height' => $info[1]];
}
