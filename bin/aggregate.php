<?php
/**
 * Aggregation job. Run hourly via cron.
 *
 *   php bin/aggregate.php                 # process all pending dates
 *   php bin/aggregate.php --date=2026-07-22   # (re)process a single date
 *   php bin/aggregate.php --batch=1000    # flag-update batch size
 *
 * - Idempotent + resumable (see app/Services/Aggregator.php).
 * - Concurrency-safe: holds an exclusive file lock so overlapping cron runs
 *   do not collide.
 *
 * Cron example (hourly, at minute 5):
 *   5 * * * * /usr/bin/php /home/USER/analytics-lite/bin/aggregate.php >> /home/USER/analytics-lite/storage/logs/cron-aggregate.log 2>&1
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "CLI only\n");
    exit(1);
}

require __DIR__ . '/../app/bootstrap.php';

use AnalyticsLite\Core\FileLock;
use AnalyticsLite\Services\Aggregator;
use AnalyticsLite\Services\DateRange;

ini_set('memory_limit', '128M');

$opts  = getopt('', ['date::', 'batch::']);
$date  = isset($opts['date']) && DateRange::valid((string) $opts['date']) ? (string) $opts['date'] : null;
$batch = isset($opts['batch']) ? max(100, (int) $opts['batch']) : 1000;

$log = static function (string $m): void {
    fwrite(STDOUT, '[' . date('Y-m-d H:i:s') . "] {$m}\n");
};

$lock = new FileLock('aggregate');
if (!$lock->acquire()) {
    $log('Another aggregate run is in progress; exiting.');
    exit(0);
}

$start = microtime(true);
try {
    $processed = (new Aggregator())->run($date, $batch, $log);
    $log(sprintf('Aggregated %d date(s) in %.2fs.', $processed, microtime(true) - $start));
    exit(0);
} catch (\Throwable $e) {
    \AnalyticsLite\Core\Logger::error('aggregate failed: ' . $e->getMessage());
    $log('ERROR: ' . $e->getMessage());
    exit(1);
} finally {
    $lock->release();
}
