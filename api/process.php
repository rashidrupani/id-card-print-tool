<?php
/**
 * CNIC Merger – Process API
 * POST /api/process.php
 *
 * Takes uploaded file IDs, pairs front/back, extracts PDF pages.
 * Returns base64-encoded preview images and metadata.
 */

session_start();
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method not allowed.']);
    exit;
}

require_once '../includes/config.php';
require_once '../includes/validation.php';
require_once '../includes/image_processing.php';
require_once '../includes/cleanup.php';

// Check imaging backend is available before doing anything
if (IMG_BACKEND === 'none') {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error'   => 'No image processing library found on this server. Please ask your host to enable the PHP "imagick" or "gd" extension.',
    ]);
    exit;
}

if (!isset($_SESSION['uploaded_files']) || empty($_SESSION['uploaded_files'])) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'No uploaded files found in session. Please re-upload your files.']);
    exit;
}

// Parse JSON body
$body    = file_get_contents('php://input');
$payload = json_decode($body, true);

if (json_last_error() !== JSON_ERROR_NONE) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Invalid JSON payload.']);
    exit;
}

// Extract and validate parameters
$pairs   = $payload['pairs']   ?? [];   // Array of {front_id, back_id|null}
$quality = $payload['quality'] ?? 'medium';

if (!in_array($quality, ['high', 'medium', 'low'], true)) {
    $quality = 'medium';
}

$dpi = DPI_SETTINGS[$quality];

if (empty($pairs) || !is_array($pairs)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'No CNIC pairs provided.']);
    exit;
}

// Build indexed lookup for session files
$session_index = [];
foreach ($_SESSION['uploaded_files'] as $sf) {
    $session_index[$sf['id']] = $sf;
}

$cnics    = [];
$errors   = [];

foreach ($pairs as $pair_index => $pair) {
    $front_id = $pair['front_id'] ?? null;
    $back_id  = $pair['back_id']  ?? null;

    // Validate IDs look like our generated safe names (hex + extension)
    if ($front_id !== null && !validate_file_id($front_id)) {
        $errors[] = "Invalid front file ID in pair $pair_index.";
        continue;
    }
    if ($back_id !== null && !validate_file_id($back_id)) {
        $errors[] = "Invalid back file ID in pair $pair_index.";
        continue;
    }

    // Ensure front file exists in session
    if ($front_id === null || !isset($session_index[$front_id])) {
        $errors[] = "Front file not found for pair $pair_index. Please re-upload.";
        continue;
    }

    $front_file = $session_index[$front_id];
    $front_img_path = null;
    $back_img_path  = null;

    // ── Process FRONT ──────────────────────────────────────────────────────
    if ($front_file['type'] === 'pdf') {
        // Extract page 0 (front)
        $out = PROCESSED_DIR . 'front_' . bin2hex(random_bytes(8)) . '.png';
        $result = pdf_page_to_image($front_file['path'], 0, $dpi, $out);
        if (!$result['ok']) {
            $errors[] = "Failed to extract front from PDF '{$front_file['original_name']}': {$result['error']}";
            continue;
        }
        $front_img_path = $out;

        // Extract page 1 (back) if available
        if ($front_file['has_back'] ?? false) {
            $out2 = PROCESSED_DIR . 'back_' . bin2hex(random_bytes(8)) . '.png';
            $result2 = pdf_page_to_image($front_file['path'], 1, $dpi, $out2);
            if ($result2['ok']) {
                $back_img_path = $out2;
            }
            // Back failure is non-fatal
        }

    } else {
        // Image file: normalize it
        $out = PROCESSED_DIR . 'front_' . bin2hex(random_bytes(8)) . '.png';
        $result = normalize_image($front_file['path'], $out, $dpi);
        if (!$result['ok']) {
            $errors[] = "Failed to process front image '{$front_file['original_name']}': {$result['error']}";
            continue;
        }
        $front_img_path = $out;
    }

    // ── Process BACK ───────────────────────────────────────────────────────
    // If back_id provided separately (image mode)
    if ($back_id !== null && isset($session_index[$back_id]) && $back_img_path === null) {
        $back_file = $session_index[$back_id];
        $out = PROCESSED_DIR . 'back_' . bin2hex(random_bytes(8)) . '.png';
        $result = normalize_image($back_file['path'], $out, $dpi);
        if ($result['ok']) {
            $back_img_path = $out;
        }
    }

    // ── Get dimensions ─────────────────────────────────────────────────────
    $front_dims = get_image_dimensions($front_img_path);
    $back_dims  = $back_img_path ? get_image_dimensions($back_img_path) : null;

    // ── Encode previews as base64 (downsized for speed) ───────────────────
    $front_preview = image_to_base64_preview($front_img_path, 400);
    $back_preview  = $back_img_path ? image_to_base64_preview($back_img_path, 400) : null;

    // Track processed files for cleanup
    if (!isset($_SESSION['processed_files'])) $_SESSION['processed_files'] = [];
    $_SESSION['processed_files'][] = $front_img_path;
    if ($back_img_path) $_SESSION['processed_files'][] = $back_img_path;

    $cnics[] = [
        'pair_index'     => $pair_index,
        'front_file'     => basename($front_img_path),
        'back_file'      => $back_img_path ? basename($back_img_path) : null,
        'front_dims'     => $front_dims,
        'back_dims'      => $back_dims,
        'front_preview'  => $front_preview,
        'back_preview'   => $back_preview,
        'has_back'       => ($back_img_path !== null),
    ];
}

echo json_encode([
    'success' => count($cnics) > 0,
    'cnics'   => $cnics,
    'errors'  => $errors,
    'quality' => $quality,
    'dpi'     => $dpi,
], JSON_UNESCAPED_UNICODE);
exit;

// ─── Helpers ───────────────────────────────────────────────────────────────

/**
 * Validate a file ID matches our generated safe format.
 * Format: 32 hex chars + dot + extension
 */
function validate_file_id(string $id): bool {
    return (bool)preg_match('/^[a-f0-9]{32}\.(pdf|jpg|jpeg|png)$/i', $id);
}

/**
 * Resize an image to a preview width and encode as base64 data URI.
 * This keeps the response payload small for live preview.
 */
function image_to_base64_preview(string $path, int $max_width = 400): ?string {
    if (!file_exists($path)) {
        return null;
    }

    if (IMG_BACKEND === 'imagick') {
        try {
            $img = new Imagick($path);
            $dims = $img->getImageGeometry();

            if ($dims['width'] > $max_width) {
                $ratio  = $max_width / $dims['width'];
                $new_h  = (int)round($dims['height'] * $ratio);
                $img->resizeImage($max_width, $new_h, Imagick::FILTER_LANCZOS, 1);
            }

            $img->setImageFormat('jpeg');
            $img->setImageCompressionQuality(80);
            $data = $img->getImageBlob();
            $img->clear();

            return 'data:image/jpeg;base64,' . base64_encode($data);
        } catch (Exception $e) {
            return null;
        }
    }

    if (IMG_BACKEND === 'gd') {
        $src = @imagecreatefrompng($path);
        if (!$src) {
            return null;
        }

        $orig_w = imagesx($src);
        $orig_h = imagesy($src);

        if ($orig_w > $max_width) {
            $ratio  = $max_width / $orig_w;
            $new_w  = $max_width;
            $new_h  = (int)round($orig_h * $ratio);
            $dest   = imagecreatetruecolor($new_w, $new_h);
            $white  = imagecolorallocate($dest, 255, 255, 255);
            imagefill($dest, 0, 0, $white);
            imagecopyresampled($dest, $src, 0, 0, 0, 0, $new_w, $new_h, $orig_w, $orig_h);
            imagedestroy($src);
            $src = $dest;
        }

        ob_start();
        imagejpeg($src, null, 80);
        $data = ob_get_clean();
        imagedestroy($src);

        return 'data:image/jpeg;base64,' . base64_encode($data);
    }

    // Fallback: serve file directly as base64 (no resize)
    $data = @file_get_contents($path);
    if (!$data) {
        return null;
    }
    return 'data:image/png;base64,' . base64_encode($data);
}
