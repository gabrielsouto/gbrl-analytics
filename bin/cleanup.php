<?php
/**
 * Retention cleanup. Deletes raw hits/events older than the configured window
 * (default 30 days) that have ALREADY been aggregated. Aggregate tables are
 * never touched.
 *
 *   php bin/cleanup.php
 *   php bin/cleanup.php --days=30 --batch=2000
 *
 * Cron example (daily, 03:30):
 *   30 3 * * * /usr/bin/php /home/USER/analytics-lite/bin/cleanup.php >> /home/USER/analytics-lite/storage/logs/cron-cleanup.log 2>&1
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "CLI only\n");
    exit(1);
}

require __DIR__ . '/../app/bootstrap.php';

use AnalyticsLite\Core\Config;
use AnalyticsLite\Core\FileLock;
use AnalyticsLite\Services\CleanupService;

ini_set('memory_limit', '128M');

$opts  = getopt('', ['days::', 'batch::']);
$days  = isset($opts['days']) ? max(1, (int) $opts['days']) : (int) Config::get('raw_retention_days', 30);
$batch = isset($opts['batch']) ? max(100, (int) $opts['batch']) : 2000;

$log = static function (string $m): void {
    fwrite(STDOUT, '[' . date('Y-m-d H:i:s') . "] {$m}\n");
};

$lock = new FileLock('cleanup');
if (!$lock->acquire()) {
    $log('Another cleanup run is in progress; exiting.');
    exit(0);
}

try {
    $res = (new CleanupService())->run($days, $batch, $log);
    $log("Cleanup complete: {$res['hits']} hits, {$res['events']} events removed.");
    exit(0);
} catch (\Throwable $e) {
    \AnalyticsLite\Core\Logger::error('cleanup failed: ' . $e->getMessage());
    $log('ERROR: ' . $e->getMessage());
    exit(1);
} finally {
    $lock->release();
}
