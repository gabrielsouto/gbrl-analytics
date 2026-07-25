<?php
declare(strict_types=1);

namespace AnalyticsLite\Services;

/**
 * Server-side normalization/validation of the values the tracker sends.
 * The tracker already strips fragments and disallowed query params, but we
 * never trust the client - everything is re-validated and length-capped here.
 */
final class Sanitizer
{
    public static function text(mixed $v, int $max): string
    {
        if (!is_string($v)) {
            return '';
        }
        // Strip control chars (incl. newlines) that have no place in these fields.
        $v = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $v) ?? '';
        $v = trim($v);
        return mb_substr($v, 0, $max, 'UTF-8');
    }

    /** A hostname like "calculator.example.com". Lowercased, validated. */
    public static function hostname(mixed $v): string
    {
        if (!is_string($v)) {
            return '';
        }
        $v = strtolower(trim($v));
        if (str_contains($v, '://')) {
            $v = (string) (parse_url($v, PHP_URL_HOST) ?: '');
        }
        $v = preg_split('/[\/?#\s:]+/', $v, 2)[0] ?? '';
        $v = preg_replace('/[^a-z0-9.\-]/', '', $v) ?? '';
        return substr(trim($v, '.'), 0, 191);
    }

    /** Clean a path: ensure leading slash, drop fragment, cap length. */
    public static function path(mixed $v, int $max): string
    {
        if (!is_string($v) || $v === '') {
            return '/';
        }
        $v = explode('#', $v, 2)[0];      // defensive: strip any fragment
        if ($v === '' || $v[0] !== '/') {
            $v = '/' . ltrim($v, '/');
        }
        $v = preg_replace('/[\x00-\x1F\x7F]+/', '', $v) ?? '/';
        return substr($v, 0, $max) ?: '/';
    }

    /**
     * Split a normalized referrer URL into [domain, path]. The tracker already
     * removes the query string; we only keep host + path.
     * @return array{0:string,1:string}
     */
    public static function referrer(mixed $v, int $maxPath): array
    {
        if (!is_string($v) || $v === '') {
            return ['', ''];
        }
        $parts = parse_url($v);
        if ($parts === false) {
            return ['', ''];
        }
        $host = isset($parts['host']) ? self::hostname($parts['host']) : '';
        $path = isset($parts['path']) ? self::path($parts['path'], $maxPath) : '';
        if ($path === '/') {
            $path = '';
        }
        return [$host, $path];
    }

    /** UTM values: printable, short, single line. */
    public static function utm(mixed $v): string
    {
        return self::text($v, 128);
    }

    public static function language(mixed $v): string
    {
        if (!is_string($v)) {
            return '';
        }
        $v = strtolower(trim($v));
        // Keep only the primary tag like "pt-br".
        if (!preg_match('/^[a-z]{2,3}(-[a-z0-9]{2,8})?$/', $v)) {
            $v = substr(preg_replace('/[^a-z0-9\-]/', '', $v) ?? '', 0, 16);
        }
        return substr($v, 0, 16);
    }

    public static function screen(mixed $v): int
    {
        $n = is_numeric($v) ? (int) $v : 0;
        return ($n >= 0 && $n <= 20000) ? $n : 0;
    }
}
