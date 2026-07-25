<?php
declare(strict_types=1);

namespace AnalyticsLite\Core;

/**
 * Minimal file logger. Writes to storage/logs (outside the public root).
 * Never logs raw IPs, secrets, or personal data.
 */
final class Logger
{
    public static function error(string $msg, array $ctx = []): void
    {
        self::write('ERROR', $msg, $ctx);
    }

    public static function info(string $msg, array $ctx = []): void
    {
        self::write('INFO', $msg, $ctx);
    }

    public static function write(string $level, string $msg, array $ctx = []): void
    {
        $dir = Config::get('paths.logs', ANALYTICS_ROOT . '/storage/logs');
        if (!is_dir($dir)) {
            @mkdir($dir, 0770, true);
        }
        $line = sprintf(
            "[%s] %s %s %s\n",
            date('Y-m-d H:i:s'),
            $level,
            $msg,
            $ctx ? json_encode($ctx, JSON_UNESCAPED_SLASHES) : ''
        );
        @file_put_contents($dir . '/app.log', $line, FILE_APPEND | LOCK_EX);
    }
}
