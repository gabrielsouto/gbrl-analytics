<?php
declare(strict_types=1);

namespace AnalyticsLite\Repositories;

use AnalyticsLite\Core\Database;

/**
 * Live ("right now") read model. Unlike MetricsRepository, this reads RAW
 * analytics_hits so numbers reflect the last few minutes with no cron delay.
 *
 * It therefore only works inside the raw retention window, and the query window
 * (window_minutes) must stay well below raw_retention_days.
 *
 * The cutoff timestamp is computed in PHP using the app timezone (the same
 * clock collect.php uses to write occurred_at) and bound as a parameter, so the
 * comparison is exact regardless of the MySQL session timezone.
 *
 * Bots (is_bot = 1) are excluded, matching the dashboard KPIs.
 */
final class RealtimeRepository
{
    /** Cutoff datetime string for "last N minutes", in the app timezone. */
    private static function cutoff(int $windowMinutes): string
    {
        $w = max(1, min(1440, $windowMinutes));
        return (new \DateTimeImmutable("-{$w} minutes"))->format('Y-m-d H:i:s');
    }

    /**
     * Per-site live snapshot.
     *
     * @return array{
     *   active_visitors:int, pageviews:int,
     *   pages:array<int,array{path:string,pageviews:int}>
     * }
     */
    public static function forSite(int $siteId, int $windowMinutes, int $topPages = 8): array
    {
        $cutoff = self::cutoff($windowMinutes);
        $pdo    = Database::pdo();

        $st = $pdo->prepare(
            'SELECT COUNT(DISTINCT session_hash) AS active_visitors,
                    COUNT(*)                      AS pageviews
             FROM analytics_hits
             WHERE site_id = ? AND is_bot = 0 AND occurred_at >= ?'
        );
        $st->execute([$siteId, $cutoff]);
        $head = $st->fetch() ?: ['active_visitors' => 0, 'pageviews' => 0];

        $limit = max(1, min(50, $topPages));
        $st = $pdo->prepare(
            'SELECT path, COUNT(*) AS pageviews
             FROM analytics_hits
             WHERE site_id = ? AND is_bot = 0 AND occurred_at >= ?
             GROUP BY path
             ORDER BY pageviews DESC
             LIMIT ' . $limit
        );
        $st->execute([$siteId, $cutoff]);

        $pages = array_map(static fn ($r) => [
            'path'      => (string) $r['path'],
            'pageviews' => (int) $r['pageviews'],
        ], $st->fetchAll());

        return [
            'active_visitors' => (int) $head['active_visitors'],
            'pageviews'       => (int) $head['pageviews'],
            'pages'           => $pages,
        ];
    }

    /**
     * Global live snapshot across all sites.
     *
     * @return array{
     *   active_visitors:int, pageviews:int,
     *   sites:array<int,array{id:int,name:string,active_visitors:int}>
     * }
     */
    public static function global(int $windowMinutes, int $topSites = 10): array
    {
        $cutoff = self::cutoff($windowMinutes);
        $pdo    = Database::pdo();

        // session_hash is derived per-site, so it is globally unique; counting
        // distinct hashes gives total concurrent visitors without double count.
        $st = $pdo->prepare(
            'SELECT COUNT(DISTINCT session_hash) AS active_visitors,
                    COUNT(*)                      AS pageviews
             FROM analytics_hits
             WHERE is_bot = 0 AND occurred_at >= ?'
        );
        $st->execute([$cutoff]);
        $head = $st->fetch() ?: ['active_visitors' => 0, 'pageviews' => 0];

        $limit = max(1, min(100, $topSites));
        $st = $pdo->prepare(
            'SELECT h.site_id, s.name,
                    COUNT(DISTINCT h.session_hash) AS active_visitors
             FROM analytics_hits h
             JOIN analytics_sites s ON s.id = h.site_id
             WHERE h.is_bot = 0 AND h.occurred_at >= ?
             GROUP BY h.site_id, s.name
             ORDER BY active_visitors DESC
             LIMIT ' . $limit
        );
        $st->execute([$cutoff]);

        $sites = array_map(static fn ($r) => [
            'id'              => (int) $r['site_id'],
            'name'            => (string) $r['name'],
            'active_visitors' => (int) $r['active_visitors'],
        ], $st->fetchAll());

        return [
            'active_visitors' => (int) $head['active_visitors'],
            'pageviews'       => (int) $head['pageviews'],
            'sites'           => $sites,
        ];
    }
}
