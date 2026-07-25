<?php
declare(strict_types=1);

namespace AnalyticsLite\Services;

/**
 * Produces an anonymized IP *prefix* string. The full IP is NEVER returned,
 * stored, or logged. Only this prefix feeds the daily visitor hash and the
 * rate limiter.
 *
 *  - IPv4: drop the last octet          203.0.113.42   -> 203.0.113.0
 *  - IPv6: keep only the /48 prefix      2001:db8:abcd:1234::1 -> 2001:db8:abcd
 */
final class IpAnonymizer
{
    public static function prefix(string $ip): string
    {
        $ip = trim($ip);

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $p = explode('.', $ip);
            return $p[0] . '.' . $p[1] . '.' . $p[2] . '.0';
        }

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            // Expand and keep the first 3 hextets (~/48), enough to bucket a
            // network without identifying a single address.
            $bin = inet_pton($ip);
            if ($bin === false) {
                return 'invalid';
            }
            $hex   = bin2hex($bin);                 // 32 hex chars
            $parts = str_split($hex, 4);            // 8 hextets
            return ltrim($parts[0], '0') . ':' . ltrim($parts[1], '0') . ':' . ltrim($parts[2], '0');
        }

        return 'invalid';
    }

    /**
     * Best-effort client IP. Behind Apache or a reverse proxy the connecting address is
     * REMOTE_ADDR; proxy headers are intentionally ignored to avoid spoofing
     * the rate limiter / visitor buckets.
     */
    public static function clientIp(): string
    {
        return (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    }
}
