<?php
/**
 * CNIC Merger – File Validation Helpers
 */

/**
 * Validate an uploaded file for type, size, and content safety.
 *
 * @param array $file  $_FILES element
 * @return array       ['ok' => bool, 'error' => string|null]
 */
function validate_upload(array $file): array {
    // Check for upload errors
    if ($file['error'] !== UPLOAD_ERR_OK) {
        $msg = upload_error_message($file['error']);
        return ['ok' => false, 'error' => $msg];
    }

    // File size check
    if ($file['size'] > MAX_FILE_SIZE_BYTES) {
        return ['ok' => false, 'error' => 'File exceeds maximum allowed size of ' . MAX_FILE_SIZE_MB . 'MB.'];
    }

    if ($file['size'] === 0) {
        return ['ok' => false, 'error' => 'File is empty.'];
    }

    // Extension check
    $original_name = basename($file['name']);
    $ext = strtolower(pathinfo($original_name, PATHINFO_EXTENSION));
    if (!in_array($ext, ALLOWED_EXTENSIONS, true)) {
        return ['ok' => false, 'error' => 'Invalid file extension. Allowed: PDF, JPG, PNG.'];
    }

    // MIME type check via fileinfo (more reliable than extension alone)
    if (extension_loaded('fileinfo')) {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime  = finfo_file($finfo, $file['tmp_name']);
        finfo_close($finfo);

        if (!in_array($mime, ALLOWED_MIME_TYPES, true)) {
            return ['ok' => false, 'error' => 'Invalid file type detected. Allowed: PDF, JPG, PNG.'];
        }
    } else {
        // Fallback: magic bytes check
        $mime = mime_check_fallback($file['tmp_name'], $ext);
        if ($mime === false) {
            return ['ok' => false, 'error' => 'File type validation failed.'];
        }
    }

    // Extra safety: check for PHP/script code in image files
    if (in_array($ext, ['jpg', 'jpeg', 'png'], true)) {
        if (file_contains_php($file['tmp_name'])) {
            return ['ok' => false, 'error' => 'File contains suspicious content and was rejected.'];
        }

        // Check for decompression bombs in images
        $img_info = @getimagesize($file['tmp_name']);
        if ($img_info) {
            $w = $img_info[0] ?? 0;
            $h = $img_info[1] ?? 0;
            if ($w > MAX_DIMENSION_PX || $h > MAX_DIMENSION_PX) {
                return ['ok' => false, 'error' => 'Image dimensions too large (max ' . MAX_DIMENSION_PX . 'px).'];
            }
        }
    }

    return ['ok' => true, 'error' => null];
}

/**
 * Check if file contains PHP open tags (malicious file disguised as image).
 */
function file_contains_php(string $path): bool {
    $handle = fopen($path, 'rb');
    if (!$handle) {
        return false;
    }
    // Read first 8 KB – sufficient to detect embedded PHP
    $chunk = fread($handle, 8192);
    fclose($handle);

    return (stripos($chunk, '<?php') !== false || stripos($chunk, '<?=') !== false);
}

/**
 * Magic bytes MIME check fallback (when fileinfo extension is unavailable).
 */
function mime_check_fallback(string $path, string $ext): bool {
    $handle = fopen($path, 'rb');
    if (!$handle) {
        return false;
    }
    $bytes = fread($handle, 8);
    fclose($handle);

    $signatures = [
        'pdf'  => "\x25\x50\x44\x46", // %PDF
        'jpg'  => "\xFF\xD8\xFF",
        'jpeg' => "\xFF\xD8\xFF",
        'png'  => "\x89\x50\x4E\x47\x0D\x0A\x1A\x0A",
    ];

    if (!isset($signatures[$ext])) {
        return false;
    }

    return strpos($bytes, $signatures[$ext]) === 0;
}

/**
 * Generate a safe filename for storage (UUID-based).
 */
function generate_safe_filename(string $extension): string {
    return bin2hex(random_bytes(16)) . '.' . strtolower($extension);
}

/**
 * Translate PHP upload error codes to human-readable messages.
 */
function upload_error_message(int $code): string {
    $messages = [
        UPLOAD_ERR_INI_SIZE   => 'File exceeds server upload limit.',
        UPLOAD_ERR_FORM_SIZE  => 'File exceeds form size limit.',
        UPLOAD_ERR_PARTIAL    => 'File was only partially uploaded.',
        UPLOAD_ERR_NO_FILE    => 'No file was uploaded.',
        UPLOAD_ERR_NO_TMP_DIR => 'Server temporary directory is missing.',
        UPLOAD_ERR_CANT_WRITE => 'Failed to write file to server.',
        UPLOAD_ERR_EXTENSION  => 'A PHP extension blocked the upload.',
    ];

    return $messages[$code] ?? 'An unknown upload error occurred.';
}

/**
 * Sanitize a string for safe output (prevent XSS in JSON responses).
 */
function sanitize_string(string $input): string {
    return htmlspecialchars(strip_tags(trim($input)), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
