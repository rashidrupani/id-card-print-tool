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
 * Most recent moment the daily cleanup should have run (unix timestamp).
 * If today's CLEANUP_TIME hasn't happened yet, that is yesterday's.
 */
function last_scheduled_cleanup_time(?DateTimeImmutable $now = null): int {
    $tz  = new DateTimeZone(CLEANUP_TIMEZONE);
    $now = $now ? $now->setTimezone($tz) : new DateTimeImmutable('now', $tz);

    [$h, $m] = array_map('intval', explode(':', CLEANUP_TIME) + [0, 0]);
    $scheduled = $now->setTime($h, $m, 0);
    if ($scheduled > $now) {
        $scheduled = $scheduled->modify('-1 day');
    }
    return $scheduled->getTimestamp();
}

/**
 * Run the daily cleanup if it is due. Safe to call on every page load and from cron:
 * it runs at most once per day (after CLEANUP_TIME), guarded by a lock + marker file.
 *
 * - First ever call only records "now" and deletes nothing, so deploying this
 *   never wipes files that are in use.
 * - Pass $force = true to run immediately (used for manual testing).
 *
 * @return array{ran:bool,deleted:int,reason:string}
 */
function run_scheduled_cleanup(bool $force = false): array {
    $marker = CLEANUP_MARKER_FILE;

    $fh = @fopen($marker, 'c+');
    if (!$fh) {
        return ['ran' => false, 'deleted' => 0, 'reason' => 'cannot open marker file'];
    }
    // Non-blocking lock: if another request is already cleaning, just skip
    if (!flock($fh, LOCK_EX | LOCK_NB)) {
        fclose($fh);
        return ['ran' => false, 'deleted' => 0, 'reason' => 'already running'];
    }

    $result  = ['ran' => false, 'deleted' => 0, 'reason' => 'not due'];
    $lastRun = (int)trim((string)stream_get_contents($fh));

    if ($lastRun === 0 && !$force) {
        $result['reason'] = 'first run – initialised';        // start the clock, delete nothing
        $lastRun = time();
        ftruncate($fh, 0); rewind($fh); fwrite($fh, (string)$lastRun);
    } elseif ($force || $lastRun < last_scheduled_cleanup_time()) {
        $deleted  = delete_files_in_dir(UPLOAD_DIR,    CLEANUP_MIN_AGE_SECONDS);
        $deleted += delete_files_in_dir(PROCESSED_DIR, CLEANUP_MIN_AGE_SECONDS);
        ftruncate($fh, 0); rewind($fh); fwrite($fh, (string)time());
        $result = ['ran' => true, 'deleted' => $deleted, 'reason' => 'cleanup done'];
    }

    fflush($fh);
    flock($fh, LOCK_UN);
    fclose($fh);
    return $result;
}

/**
 * Delete temp files (pdf/jpg/jpeg/png/json) in $dir that are at least $min_age_seconds old.
 * Dot-files such as the cleanup marker are never matched.
 *
 * @return int number of files deleted
 */
function delete_files_in_dir(string $dir, int $min_age_seconds = 0): int {
    if (!is_dir($dir)) return 0;

    $now     = time();
    $deleted = 0;
    foreach (['*.pdf', '*.jpg', '*.jpeg', '*.png', '*.json'] as $pattern) {
        foreach (glob(rtrim($dir, '/') . '/' . $pattern) ?: [] as $file) {
            if (!is_file($file)) continue;
            $mtime = @filemtime($file);
            if ($mtime !== false && ($now - $mtime) >= $min_age_seconds && @unlink($file)) {
                $deleted++;
            }
        }
    }
    return $deleted;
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
