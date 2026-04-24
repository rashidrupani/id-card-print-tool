<?php
/**
 * CNIC Merger – Clear Session Files API
 * POST /api/clear.php
 * Deletes all temp files for the current session from uploads/ and processed/
 */
session_start();
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

require_once '../includes/config.php';
require_once '../includes/cleanup.php';

$deleted = 0;

if (!empty($_SESSION['uploaded_files'])) {
    foreach ($_SESSION['uploaded_files'] as $f) {
        if (!empty($f['path'])) {
            $real = realpath($f['path']);
            $uploadReal = realpath(UPLOAD_DIR);
            if ($real && $uploadReal && strpos($real, $uploadReal) === 0) {
                if (@unlink($real)) $deleted++;
            }
        }
    }
    $_SESSION['uploaded_files'] = [];
}

// Also delete any processed files tracked in session
if (!empty($_SESSION['processed_files'])) {
    foreach ($_SESSION['processed_files'] as $path) {
        $real = realpath($path);
        $procReal = realpath(PROCESSED_DIR);
        if ($real && $procReal && strpos($real, $procReal) === 0) {
            if (@unlink($real)) $deleted++;
        }
    }
    $_SESSION['processed_files'] = [];
}

// Destroy the session entirely
session_destroy();

echo json_encode(['success' => true, 'deleted' => $deleted]);
