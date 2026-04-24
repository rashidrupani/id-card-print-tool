<?php
/**
 * CNIC Merger – Server Diagnostics
 * GET /api/check.php
 *
 * Returns JSON showing what extensions/features are available.
 * Safe to leave on server - no sensitive info exposed.
 */

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

require_once '../includes/config.php';

$checks = [];

// PHP version
$checks['php_version']     = PHP_VERSION;
$checks['php_version_ok']  = version_compare(PHP_VERSION, '7.4.0', '>=');

// Imaging extensions
$checks['imagick_loaded']  = extension_loaded('imagick');
$checks['gd_loaded']       = extension_loaded('gd');
$checks['img_backend']     = IMG_BACKEND;

// GD info
if (extension_loaded('gd')) {
    $gd = gd_info();
    $checks['gd_jpeg_support'] = !empty($gd['JPEG Support']);
    $checks['gd_png_support']  = !empty($gd['PNG Support']);
    $checks['gd_version']      = $gd['GD Version'] ?? 'unknown';
}

// Imagick formats
if (extension_loaded('imagick')) {
    try {
        $im = new Imagick();
        $formats = $im->queryFormats();
        $checks['imagick_pdf_support']  = in_array('PDF', $formats);
        $checks['imagick_jpeg_support'] = in_array('JPEG', $formats);
        $checks['imagick_png_support']  = in_array('PNG', $formats);
    } catch (Exception $e) {
        $checks['imagick_error'] = $e->getMessage();
    }
}

// Other extensions
$checks['fileinfo_loaded'] = extension_loaded('fileinfo');
$checks['exif_loaded']     = extension_loaded('exif');
$checks['session_loaded']  = extension_loaded('session');

// Directory writability
$checks['uploads_writable']   = is_writable(UPLOAD_DIR);
$checks['processed_writable'] = is_writable(PROCESSED_DIR);

// PHP limits
$checks['upload_max_filesize'] = ini_get('upload_max_filesize');
$checks['post_max_size']       = ini_get('post_max_size');
$checks['memory_limit']        = ini_get('memory_limit');
$checks['max_execution_time']  = ini_get('max_execution_time');

// Overall status
$checks['overall_ok'] = (
    $checks['php_version_ok'] &&
    ($checks['imagick_loaded'] || $checks['gd_loaded']) &&
    $checks['uploads_writable'] &&
    $checks['processed_writable']
);

// Human-readable summary
$issues = [];
if (!$checks['php_version_ok'])      $issues[] = 'PHP 7.4+ required (found ' . PHP_VERSION . ')';
if (!$checks['imagick_loaded'] && !$checks['gd_loaded']) $issues[] = 'Neither Imagick nor GD extension is loaded';
if (!$checks['imagick_loaded'])      $issues[] = 'Imagick not loaded — PDF support unavailable (images only)';
if (!$checks['uploads_writable'])    $issues[] = 'uploads/ directory is not writable';
if (!$checks['processed_writable'])  $issues[] = 'processed/ directory is not writable';
if (!$checks['fileinfo_loaded'])     $issues[] = 'fileinfo extension not loaded — MIME validation degraded';

$checks['issues'] = $issues;

echo json_encode($checks, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
