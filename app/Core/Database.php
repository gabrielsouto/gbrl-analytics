<?php
declare(strict_types=1);

namespace AnalyticsLite\Core;

use PDO;
use PDOException;

/**
 * PDO factory. Single shared connection per process (no persistent daemon).
 * Emulated prepares OFF so real prepared statements are used everywhere.
 */
final class Database
{
    private static ?PDO $pdo = null;

    public static function pdo(): PDO
    {
        if (self::$pdo instanceof PDO) {
            return self::$pdo;
        }

        $c = Config::get('db');
        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=%s',
            $c['host'],
            (int)$c['port'],
            $c['name'],
            $c['charset'] ?? 'utf8mb4'
        );

        try {
            self::$pdo = new PDO($dsn, $c['user'], $c['pass'], [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
                PDO::ATTR_STRINGIFY_FETCHES  => false,
                // Keep memory low for CLI batch jobs.
                PDO::MYSQL_ATTR_USE_BUFFERED_QUERY => true,
            ]);
        } catch (PDOException $e) {
            // Never expose credentials/DSN to the client.
            Logger::error('DB connect failed: ' . $e->getCode());
            throw new \RuntimeException('Database unavailable', 0, $e);
        }

        // Align the MySQL session timezone with the app timezone so NOW(),
        // INTERVAL and TIMESTAMPDIFF agree with PHP-generated datetimes.
        // (Some MySQL servers run in UTC; without this, last_hit_at and
        // other NOW()-based values would be off by the UTC offset.)
        try {
            $tz = (string) Config::get('app.timezone', 'UTC');
            $offset = (new \DateTime('now', new \DateTimeZone($tz)))->format('P'); // e.g. -03:00
            // $offset is a strict [+-]HH:MM string from format('P'); safe to inline.
            self::$pdo->exec("SET time_zone = '{$offset}'");
        } catch (\Throwable $e) {
            // Non-fatal: fall back to the server default timezone.
            Logger::error('DB set time_zone failed');
        }

        return self::$pdo;
    }

    /** For long-running batch loops we sometimes want an unbuffered cursor. */
    public static function unbufferedPdo(): PDO
    {
        $pdo = self::pdo();
        $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
        return $pdo;
    }

    public static function rebuffer(): void
    {
        self::pdo()->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, true);
    }
}
