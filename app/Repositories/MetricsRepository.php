<?php
declare(strict_types=1);

namespace AnalyticsLite\Repositories;

use AnalyticsLite\Core\Database;

/**
 * Read model for the dashboard. All reads hit the aggregate tables (fast,
 * index-backed) except the approximate session-duration proxy, which needs raw
 * timestamps and therefore only reflects data still inside the retention
 * window.
 *
 * IMPORTANT: period "unique_visitors" and "sessions" are SUMS of per-day
 * values. Because the visitor hash rotates daily, a person visiting on 3 days
 * counts as 3. This is an intentional, documented ESTIMATE.
 */
final class MetricsRepository
{
    // ---------------- Global ----------------------------------------------

    public static function globalTotals(string $from, string $to): array
    {
        $st = Database::pdo()->prepare(
            'SELECT COALESCE(SUM(pageviews),0)       AS pageviews,
                    COALESCE(SUM(unique_visitors),0) AS unique_visitors,
                    COALESCE(SUM(sessions),0)        AS sessions,
                    COALESCE(SUM(events),0)          AS events,
                    COALESCE(SUM(bot_hits),0)        AS bot_hits
             FROM analytics_daily
             WHERE date BETWEEN ? AND ?'
        );
        $st->execute([$from, $to]);
        return $st->fetch() ?: self::zeroTotals();
    }

    /** @return array<int,array{date:string,pageviews:int,unique_visitors:int,sessions:int,events:int}> */
    public static function globalDaily(string $from, string $to): array
    {
        $st = Database::pdo()->prepare(
            'SELECT date,
                    SUM(pageviews) AS pageviews,
                    SUM(unique_visitors) AS unique_visitors,
                    SUM(sessions) AS sessions,
                    SUM(events) AS events
             FROM analytics_daily
             WHERE date BETWEEN ? AND ?
             GROUP BY date ORDER BY date ASC'
        );
        $st->execute([$from, $to]);
        return $st->fetchAll();
    }

    /** Ranking of sites by pageviews in the range. */
    public static function siteRanking(string $from, string $to, int $limit = 100): array
    {
        $limit = max(1, min(1000, $limit));
        $st = Database::pdo()->prepare(
            "SELECT s.id, s.name, s.site_key, s.active, s.last_hit_at,
                    COALESCE(SUM(d.pageviews),0)       AS pageviews,
                    COALESCE(SUM(d.unique_visitors),0) AS unique_visitors,
                    COALESCE(SUM(d.sessions),0)        AS sessions
             FROM analytics_sites s
             LEFT JOIN analytics_daily d
                    ON d.site_id = s.id AND d.date BETWEEN ? AND ?
             GROUP BY s.id, s.name, s.site_key, s.active, s.last_hit_at
             ORDER BY pageviews DESC
             LIMIT {$limit}"
        );
        $st->execute([$from, $to]);
        return $st->fetchAll();
    }

    /** Per-site pageviews for a range keyed by site_id (for growth/drop calc). */
    private static function sitePageviewMap(string $from, string $to): array
    {
        $st = Database::pdo()->prepare(
            'SELECT site_id, SUM(pageviews) AS pv
             FROM analytics_daily WHERE date BETWEEN ? AND ?
             GROUP BY site_id'
        );
        $st->execute([$from, $to]);
        $map = [];
        foreach ($st->fetchAll() as $r) {
            $map[(int) $r['site_id']] = (int) $r['pv'];
        }
        return $map;
    }

    /**
     * Sites that grew the most (and, with $wantDrops, the ones that dropped
     * abnormally) comparing the current range to the previous one.
     * @return array{growth:array,drops:array,no_traffic:array}
     */
    public static function siteMovements(string $from, string $to, string $prevFrom, string $prevTo): array
    {
        $cur   = self::sitePageviewMap($from, $to);
        $prev  = self::sitePageviewMap($prevFrom, $prevTo);
        $sites = SiteRepository::all();

        $growth = [];
        $drops  = [];
        $noTraffic = [];

        foreach ($sites as $s) {
            $id = (int) $s['id'];
            $c  = $cur[$id] ?? 0;
            $p  = $prev[$id] ?? 0;

            if ($c === 0) {
                $noTraffic[] = ['id' => $id, 'name' => $s['name'], 'last_hit_at' => $s['last_hit_at']];
            }

            $deltaPct = $p > 0 ? (($c - $p) / $p) * 100.0 : ($c > 0 ? 100.0 : 0.0);
            $row = [
                'id'        => $id,
                'name'      => $s['name'],
                'current'   => $c,
                'previous'  => $p,
                'delta_pct' => round($deltaPct, 1),
            ];
            if ($c > $p) {
                $growth[] = $row;
            }
            // "Abnormal drop": had meaningful volume before and lost >= 40%.
            if ($p >= 20 && $deltaPct <= -40.0) {
                $drops[] = $row;
            }
        }

        usort($growth, static fn ($a, $b) => $b['delta_pct'] <=> $a['delta_pct']);
        usort($drops, static fn ($a, $b) => $a['delta_pct'] <=> $b['delta_pct']);
        usort($noTraffic, static fn ($a, $b) => strcmp((string) $a['name'], (string) $b['name']));

        return [
            'growth'     => array_slice($growth, 0, 20),
            'drops'      => array_slice($drops, 0, 20),
            'no_traffic' => $noTraffic,
        ];
    }

    // ---------------- Per-site --------------------------------------------

    public static function siteTotals(int $siteId, string $from, string $to): array
    {
        $st = Database::pdo()->prepare(
            'SELECT COALESCE(SUM(pageviews),0) AS pageviews,
                    COALESCE(SUM(unique_visitors),0) AS unique_visitors,
                    COALESCE(SUM(sessions),0) AS sessions,
                    COALESCE(SUM(events),0) AS events,
                    COALESCE(SUM(bot_hits),0) AS bot_hits
             FROM analytics_daily WHERE site_id = ? AND date BETWEEN ? AND ?'
        );
        $st->execute([$siteId, $from, $to]);
        return $st->fetch() ?: self::zeroTotals();
    }

    public static function siteDaily(int $siteId, string $from, string $to): array
    {
        $st = Database::pdo()->prepare(
            'SELECT date, pageviews, unique_visitors, sessions, events
             FROM analytics_daily WHERE site_id = ? AND date BETWEEN ? AND ?
             ORDER BY date ASC'
        );
        $st->execute([$siteId, $from, $to]);
        return $st->fetchAll();
    }

    public static function topPages(int $siteId, string $from, string $to, int $limit = 20): array
    {
        return self::rankBreakdown(
            'SELECT path AS label, MAX(page_title) AS title,
                    SUM(pageviews) AS pageviews, SUM(visitors) AS visitors
             FROM analytics_pages_daily WHERE site_id = ? AND date BETWEEN ? AND ?
             GROUP BY path ORDER BY pageviews DESC LIMIT ' . self::lim($limit),
            [$siteId, $from, $to]
        );
    }

    public static function topReferrers(int $siteId, string $from, string $to, int $limit = 20): array
    {
        return self::rankBreakdown(
            'SELECT referrer_domain AS label, SUM(pageviews) AS pageviews, SUM(visitors) AS visitors
             FROM analytics_referrers_daily WHERE site_id = ? AND date BETWEEN ? AND ?
             GROUP BY referrer_domain ORDER BY pageviews DESC LIMIT ' . self::lim($limit),
            [$siteId, $from, $to]
        );
    }

    public static function topCampaigns(int $siteId, string $from, string $to, int $limit = 20): array
    {
        return self::rankBreakdown(
            "SELECT CONCAT_WS(' / ', NULLIF(utm_source,''), NULLIF(utm_medium,''), NULLIF(utm_campaign,'')) AS label,
                    SUM(pageviews) AS pageviews, SUM(visitors) AS visitors
             FROM analytics_campaigns_daily WHERE site_id = ? AND date BETWEEN ? AND ?
             GROUP BY utm_source, utm_medium, utm_campaign
             ORDER BY pageviews DESC LIMIT " . self::lim($limit),
            [$siteId, $from, $to]
        );
    }

    public static function devices(int $siteId, string $from, string $to): array
    {
        return self::rankBreakdown(
            'SELECT device_type AS label, SUM(pageviews) AS pageviews, SUM(visitors) AS visitors
             FROM analytics_devices_daily WHERE site_id = ? AND date BETWEEN ? AND ?
             GROUP BY device_type ORDER BY pageviews DESC',
            [$siteId, $from, $to]
        );
    }

    public static function dimension(int $siteId, string $from, string $to, string $dimension, int $limit = 20): array
    {
        return self::rankBreakdown(
            'SELECT value AS label, SUM(pageviews) AS pageviews, SUM(visitors) AS visitors
             FROM analytics_dimension_daily
             WHERE site_id = ? AND date BETWEEN ? AND ? AND dimension = ?
             GROUP BY value ORDER BY pageviews DESC LIMIT ' . self::lim($limit),
            [$siteId, $from, $to, $dimension]
        );
    }

    public static function topEvents(int $siteId, string $from, string $to, int $limit = 50): array
    {
        return self::rankBreakdown(
            'SELECT event_name AS label, SUM(event_count) AS pageviews, SUM(visitors) AS visitors
             FROM analytics_events_daily WHERE site_id = ? AND date BETWEEN ? AND ?
             GROUP BY event_name ORDER BY pageviews DESC LIMIT ' . self::lim($limit),
            [$siteId, $from, $to]
        );
    }

    /**
     * Approximate average session duration in seconds, computed from raw
     * timestamps. Only meaningful for ranges within the raw retention window;
     * returns null when no raw rows are available.
     */
    public static function approxAvgSessionSeconds(int $siteId, string $from, string $to): ?float
    {
        $st = Database::pdo()->prepare(
            'SELECT AVG(dur) FROM (
                SELECT TIMESTAMPDIFF(SECOND, MIN(occurred_at), MAX(occurred_at)) AS dur
                FROM analytics_hits
                WHERE site_id = ? AND date BETWEEN ? AND ? AND is_bot = 0
                GROUP BY session_hash
             ) t'
        );
        $st->execute([$siteId, $from, $to]);
        $v = $st->fetchColumn();
        return $v === null || $v === false ? null : (float) $v;
    }

    // ---------------- helpers ---------------------------------------------

    private static function rankBreakdown(string $sql, array $params): array
    {
        $st = Database::pdo()->prepare($sql);
        $st->execute($params);
        return $st->fetchAll();
    }

    private static function lim(int $n): string
    {
        return (string) max(1, min(1000, $n));
    }

    private static function zeroTotals(): array
    {
        return [
            'pageviews' => 0, 'unique_visitors' => 0, 'sessions' => 0,
            'events' => 0, 'bot_hits' => 0,
        ];
    }
}
