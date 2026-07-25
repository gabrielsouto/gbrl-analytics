<?php
declare(strict_types=1);

namespace AnalyticsLite\Services;

use AnalyticsLite\Core\Config;

/**
 * File-based fixed-window rate limiter. No Redis / no daemon - just small
 * counter files under storage/cache/rl, safe on shared hosting.
 *
 * Keyed by anonymized IP prefix so it cannot be used to track individuals.
 */
final class RateLimiter
{
    public static function allow(string $ipPrefix): bool
    {
        $max    = (int) Config::get('collector.rate_limit_max', 240);
        $window = max(1, (int) Config::get('collector.rate_limit_window', 60));
        $slot   = intdiv(time(), $window);

        $dir = Config::get('paths.cache', ANALYTICS_ROOT . '/storage/cache') . '/rl';
        if (!is_dir($dir)) {
            @mkdir($dir, 0770, true);
        }

        // Opportunistic cleanup of stale slot files (~1% of requests).
        if (random_int(1, 100) === 1) {
            self::gc($dir, $slot);
        }

        $key  = hash('sha256', $ipPrefix);
        $file = $dir . '/' . $slot . '_' . substr($key, 0, 24) . '.cnt';

        $fh = @fopen($file, 'c+');
        if ($fh === false) {
            // Fail open rather than block legitimate traffic if disk is full.
            return true;
        }
        try {
            flock($fh, LOCK_EX);
            $count = (int) stream_get_contents($fh);
            $count++;
            rewind($fh);
            ftruncate($fh, 0);
            fwrite($fh, (string) $count);
            fflush($fh);
            return $count <= $max;
        } finally {
            flock($fh, LOCK_UN);
            fclose($fh);
        }
    }

    private static function gc(string $dir, int $currentSlot): void
    {
        $files = @glob($dir . '/*.cnt') ?: [];
        foreach ($files as $f) {
            $base = basename($f);
            $slot = (int) strtok($base, '_');
            if ($slot < $currentSlot - 2) {
                @unlink($f);
            }
        }
    }
}
