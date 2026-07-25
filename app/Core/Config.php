<?php
declare(strict_types=1);

namespace AnalyticsLite\Core;

/**
 * Tiny config holder with dot-path access. Loaded once from config/config.php.
 */
final class Config
{
    /** @var array<string,mixed> */
    private static array $data = [];

    /** @param array<string,mixed> $data */
    public static function load(array $data): void
    {
        self::$data = $data;
    }

    public static function get(string $path, mixed $default = null): mixed
    {
        $node = self::$data;
        foreach (explode('.', $path) as $key) {
            if (!is_array($node) || !array_key_exists($key, $node)) {
                return $default;
            }
            $node = $node[$key];
        }
        return $node;
    }

    /** @return array<string,mixed> */
    public static function all(): array
    {
        return self::$data;
    }
}
