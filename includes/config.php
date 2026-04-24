<?php
/**
 * CNIC Merger – Application Configuration
 */

// ─── Path Constants ────────────────────────────────────────────────────────
define('ROOT_DIR',     __DIR__ . '/..');
define('UPLOAD_DIR',   ROOT_DIR . '/uploads/');
define('PROCESSED_DIR',ROOT_DIR . '/processed/');

// ─── Upload Limits ─────────────────────────────────────────────────────────
define('MAX_FILE_SIZE_MB',     15);
define('MAX_FILE_SIZE_BYTES',  MAX_FILE_SIZE_MB * 1024 * 1024);
define('MAX_FILES_PER_BATCH',  20);

// ─── Allowed MIME Types ────────────────────────────────────────────────────
define('ALLOWED_MIME_TYPES', [
    'application/pdf',
    'image/jpeg',
    'image/png',
    'image/jpg',
]);

define('ALLOWED_EXTENSIONS', ['pdf', 'jpg', 'jpeg', 'png']);

// ─── Image Processing ──────────────────────────────────────────────────────
// DPI settings per quality level
define('DPI_SETTINGS', [
    'high'   => 300,
    'medium' => 150,
    'low'    => 72,
]);

// Standard CNIC dimensions (mm) – 85.6 × 54 mm (ISO/IEC 7810 ID-1)
define('CNIC_WIDTH_MM',  85.6);
define('CNIC_HEIGHT_MM', 54.0);

// A4 page (mm)
define('A4_WIDTH_MM',  210);
define('A4_HEIGHT_MM', 297);
define('A4_MARGIN_MM', 10);

// ─── Temp File TTL ─────────────────────────────────────────────────────────
define('TEMP_FILE_TTL_SECONDS', 3600); // 1 hour

// ─── Security ──────────────────────────────────────────────────────────────
define('MAX_DIMENSION_PX', 8000); // prevent decompression bomb

// ─── Detect Imaging Library ────────────────────────────────────────────────
if (extension_loaded('imagick')) {
    define('IMG_BACKEND', 'imagick');
} elseif (extension_loaded('gd')) {
    define('IMG_BACKEND', 'gd');
} else {
    define('IMG_BACKEND', 'none');
}

// ─── Ensure Directories Exist ──────────────────────────────────────────────
foreach ([UPLOAD_DIR, PROCESSED_DIR] as $dir) {
    if (!is_dir($dir)) {
        mkdir($dir, 0750, true);
    }
}

// ─── Session Security ──────────────────────────────────────────────────────
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}
