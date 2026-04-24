<?php
/**
 * CNIC Merger – Upload API
 * POST /api/upload.php
 *
 * Accepts: multipart/form-data with files[]
 * Returns: JSON
 */

session_start();
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');

// Only allow POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method not allowed.']);
    exit;
}

require_once '../includes/config.php';
require_once '../includes/validation.php';
require_once '../includes/image_processing.php';
require_once '../includes/cleanup.php';

// Always clear previous session files before a new upload batch
// This prevents old files accumulating across restarts
require_once '../includes/cleanup.php';

if (!empty($_SESSION['uploaded_files'])) {
    foreach ($_SESSION['uploaded_files'] as $old_f) {
        if (!empty($old_f['path'])) {
            $real = realpath($old_f['path']);
            $upReal = realpath(UPLOAD_DIR);
            if ($real && $upReal && strpos($real, $upReal) === 0) {
                @unlink($real);
            }
        }
    }
}
if (!empty($_SESSION['processed_files'])) {
    foreach ($_SESSION['processed_files'] as $ppath) {
        $real = realpath($ppath);
        $prReal = realpath(PROCESSED_DIR);
        if ($real && $prReal && strpos($real, $prReal) === 0) {
            @unlink($real);
        }
    }
}
$_SESSION['uploaded_files'] = [];
$_SESSION['processed_files'] = [];

// Validate that files were sent
if (empty($_FILES['files'])) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'No files received.']);
    exit;
}

// Normalize $_FILES array for multiple uploads
$files = normalize_files_array($_FILES['files']);

if (count($files) > MAX_FILES_PER_BATCH) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Too many files. Maximum is ' . MAX_FILES_PER_BATCH . ' files per batch.']);
    exit;
}

$results  = [];
$errors   = [];
$uploaded = [];

foreach ($files as $index => $file) {
    // Validate
    $validation = validate_upload($file);
    if (!$validation['ok']) {
        $errors[] = [
            'file'  => sanitize_string($file['name']),
            'error' => $validation['error'],
        ];
        continue;
    }

    $ext       = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    $safe_name = generate_safe_filename($ext);
    $dest_path = UPLOAD_DIR . $safe_name;

    // Move uploaded file
    if (!move_uploaded_file($file['tmp_name'], $dest_path)) {
        $errors[] = [
            'file'  => sanitize_string($file['name']),
            'error' => 'Failed to save file. Check server permissions.',
        ];
        continue;
    }

    // Set safe permissions
    chmod($dest_path, 0640);

    $file_info = [
        'id'            => $safe_name,
        'original_name' => sanitize_string($file['name']),
        'path'          => $dest_path,
        'ext'           => $ext,
        'size'          => $file['size'],
        'type'          => ($ext === 'pdf') ? 'pdf' : 'image',
    ];

    // For PDFs: detect page count
    if ($ext === 'pdf') {
        $pages = pdf_page_count($dest_path);
        $file_info['pages'] = ($pages > 0) ? $pages : 1;
        $file_info['has_back'] = ($pages >= 2);
    }

    $uploaded[] = $file_info;
    $results[]  = [
        'id'            => $file_info['id'],
        'original_name' => $file_info['original_name'],
        'type'          => $file_info['type'],
        'size'          => $file_info['size'],
        'pages'         => $file_info['pages'] ?? null,
        'has_back'      => $file_info['has_back'] ?? null,
    ];
}

// Store in session for later processing
$_SESSION['uploaded_files'] = array_merge($_SESSION['uploaded_files'], $uploaded);

$response = [
    'success'  => count($uploaded) > 0,
    'uploaded' => $results,
    'errors'   => $errors,
    'message'  => count($uploaded) . ' file(s) uploaded successfully.',
];

if (count($uploaded) === 0) {
    $response['success'] = false;
    $response['message'] = 'No files were uploaded successfully.';
}

echo json_encode($response, JSON_UNESCAPED_UNICODE);
exit;

// ─── Helpers ───────────────────────────────────────────────────────────────

/**
 * Normalize PHP's confusing multi-file upload array structure.
 *
 * PHP gives: files[name][0], files[name][1], ...
 * We want:   files[0][name], files[1][name], ...
 */
function normalize_files_array(array $files_raw): array {
    $files = [];
    $count = count($files_raw['name']);

    for ($i = 0; $i < $count; $i++) {
        $files[] = [
            'name'     => $files_raw['name'][$i],
            'type'     => $files_raw['type'][$i],
            'tmp_name' => $files_raw['tmp_name'][$i],
            'error'    => $files_raw['error'][$i],
            'size'     => $files_raw['size'][$i],
        ];
    }

    return $files;
}
