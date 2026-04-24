<?php
/**
 * CNIC Merger – Temp File Cleanup Utility
 */

/**
 * Delete files older than $ttl_seconds from a directory.
 *
 * @param string $dir        Directory to scan
 * @param int    $ttl_seconds Files older than this are deleted
 */
function cleanup_old_files(string $dir, int $ttl_seconds = 3600): void {
    if (!is_dir($dir)) {
        return;
    }

    $now = time();

    // Use glob for safety – only match specific extensions
    $patterns = ['*.pdf', '*.jpg', '*.jpeg', '*.png', '*.json'];

    foreach ($patterns as $pattern) {
        $files = glob(rtrim($dir, '/') . '/' . $pattern);
        if (!$files) {
            continue;
        }
        foreach ($files as $file) {
            if (!is_file($file)) {
                continue;
            }
            $mtime = @filemtime($file);
            if ($mtime !== false && ($now - $mtime) > $ttl_seconds) {
                @unlink($file);
            }
        }
    }
}

/**
 * Delete a specific file safely (must be inside allowed dirs).
 *
 * @param string $filepath Absolute path to file
 * @return bool
 */
function safe_delete_file(string $filepath): bool {
    $real = realpath($filepath);
    if ($real === false) {
        return false;
    }

    // Only allow deletion inside upload/processed dirs
    $allowed_roots = [
        realpath(UPLOAD_DIR),
        realpath(PROCESSED_DIR),
    ];

    $allowed = false;
    foreach ($allowed_roots as $root) {
        if ($root && strpos($real, $root) === 0) {
            $allowed = true;
            break;
        }
    }

    if (!$allowed) {
        return false;
    }

    return @unlink($real);
}

/**
 * Delete all session-tracked files for the current session.
 */
function cleanup_session_files(): void {
    if (!isset($_SESSION['uploaded_files'])) {
        return;
    }

    foreach ($_SESSION['uploaded_files'] as $file) {
        if (isset($file['path'])) {
            safe_delete_file($file['path']);
        }
        if (isset($file['front_path'])) {
            safe_delete_file($file['front_path']);
        }
        if (isset($file['back_path'])) {
            safe_delete_file($file['back_path']);
        }
    }

    $_SESSION['uploaded_files'] = [];
}
