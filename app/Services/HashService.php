<?php
declare(strict_types=1);

namespace AnalyticsLite\Services;

use AnalyticsLite\Core\Config;

/**
 * Privacy-preserving identifiers.
 *
 * visitor_day_hash = HMAC-SHA256(secret, "v1|site|YYYY-MM-DD|ipPrefix|uaNorm")
 * session_hash     = HMAC-SHA256(secret, "s1|site|YYYY-MM-DD|slot|ipPrefix|uaNorm")
 *
 * IMPORTANT PRIVACY PROPERTIES
 *  - The secret key lives outside the public root (config/config.php) and is
 *    never sent to the client.
 *  - The date component makes the hash rotate every day, so the same visitor
 *    produces a DIFFERENT hash on a different day -> no cross-day tracking.
 *  - Only an anonymized IP prefix is used (last IPv4 octet dropped; IPv6
 *    truncated to /48). The raw IP is never hashed-in in full and never stored.
 *  - Because two different people on the same network + same browser can
 *    collide, and one person clearing state cannot be re-linked across days,
 *    "unique visitors" is explicitly an ESTIMATE, not a precise count.
 *
 * Session note: with no persistent cookie we cannot track a real session. We
 * approximate it by bucketing time into `session_timeout_minutes` slots. Two
 * pageviews from the same anonymized visitor within the same slot share a
 * session_hash. This under/over-counts at slot boundaries; documented as an
 * approximation.
 */
final class HashService
{
    public static function secret(): string
    {
        $s = (string) Config::get('hash_secret', '');
        if ($s === '' || str_starts_with($s, 'CHANGE_ME')) {
            // Fail loudly in logs but never expose; still return something so
            // the collector does not 500 in a fresh/misconfigured install.
            \AnalyticsLite\Core\Logger::error('hash_secret is not configured');
        }
        return $s;
    }

    public static function visitorDayHash(int $siteId, string $date, string $ipPrefix, string $uaNorm): string
    {
        $msg = 'v1|' . $siteId . '|' . $date . '|' . $ipPrefix . '|' . $uaNorm;
        return hash_hmac('sha256', $msg, self::secret());
    }

    public static function sessionHash(
        int $siteId,
        string $date,
        int $timestamp,
        string $ipPrefix,
        string $uaNorm,
        int $timeoutMinutes
    ): string {
        $slot = intdiv($timestamp, max(1, $timeoutMinutes) * 60);
        $msg  = 's1|' . $siteId . '|' . $date . '|' . $slot . '|' . $ipPrefix . '|' . $uaNorm;
        return hash_hmac('sha256', $msg, self::secret());
    }

    /**
     * Normalize a User-Agent so trivial version churn does not fragment the
     * hash while still separating major browser/OS families. Lowercased,
     * digits and punctuation stripped, collapsed whitespace.
     */
    public static function normalizeUserAgent(string $ua): string
    {
        $ua = strtolower($ua);
        $ua = preg_replace('/[0-9._;:\/\\\\()\-]+/', ' ', $ua) ?? '';
        $ua = preg_replace('/\s+/', ' ', $ua) ?? '';
        return trim(substr($ua, 0, 160));
    }
}
