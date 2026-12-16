<?php
/**
 * ID Card Print Tool – daily cleanup (cron entry point)
 *
 * Deletes temp files from uploads/ and processed/ once per day.
 * The time is set by CLEANUP_TIME / CLEANUP_TIMEZONE in includes/config.php.
 *
 * cPanel → Cron Jobs → run this every hour (or more often); it only deletes
 * once per day, after CLEANUP_TIME:
 *
 *   0 * * * *     /usr/local/bin/php /home/USER/public_html/cron/cleanup.php
 *
 * Or run it once a day at the cleanup time (e.g. 03:00 server time) with --force:
 *
 *   0 3 * * *     /usr/local/bin/php /home/USER/public_html/cron/cleanup.php --force
 *
 * Command line only – refuses to run through the web server.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden');
}

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/cleanup.php';

$force  = in_array('--force', $argv ?? [], true);
$result = run_scheduled_cleanup($force);

echo date('Y-m-d H:i:s') . ' – ' . $result['reason']
   . ($result['ran'] ? ' (' . $result['deleted'] . ' files deleted)' : '') . PHP_EOL;
