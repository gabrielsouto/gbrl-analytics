<?php
declare(strict_types=1);

namespace AnalyticsLite\Services;

use AnalyticsLite\Core\Database;
use PDO;

/**
 * Folds raw hits/events into the daily aggregate tables.
 *
 * Design goals (all required by the spec):
 *  - Idempotent: a date is fully RECOMPUTED from raw each run, so running it
 *    twice yields identical results (no double counting).
 *  - Resumable: progress is tracked by the `aggregated` flag on raw rows; a
 *    crash mid-run simply leaves those dates flagged 0 to be retried.
 *  - Batched + low memory: all counting happens server-side in SQL; the only
 *    client-side loop is the batched UPDATE that flips the aggregated flag.
 *  - Concurrency-safe: the CLI wrapper (bin/aggregate.php) holds an exclusive
 *    file lock, and each date is committed in a single transaction.
 *
 * Note on retention: cleanup.php only deletes raw rows that are already
 * aggregated AND older than the retention window, so a date is always fully
 * present in raw at the moment it is (re)aggregated.
 */
final class Aggregator
{
    /** @param callable(string):void $log */
    public function run(?string $onlyDate, int $batch, $log): int
    {
        $pdo   = Database::pdo();
        $dates = $onlyDate !== null ? [$onlyDate] : $this->pendingDates($pdo);

        if (!$dates) {
            $log('Nothing to aggregate.');
            return 0;
        }

        $processed = 0;
        foreach ($dates as $date) {
            $log("Aggregating {$date} ...");
            $pdo->beginTransaction();
            try {
                $this->rebuildDaily($pdo, $date);
                $this->rebuildPages($pdo, $date);
                $this->rebuildReferrers($pdo, $date);
                $this->rebuildCampaigns($pdo, $date);
                $this->rebuildDevices($pdo, $date);
                $this->rebuildDimensions($pdo, $date);
                $this->rebuildEvents($pdo, $date);
                $pdo->commit();
            } catch (\Throwable $e) {
                $pdo->rollBack();
                throw $e;
            }

            // Flag raw rows as aggregated in small batches (separate txns) so a
            // single day with millions of rows never builds a huge undo log.
            $flagged  = $this->flag($pdo, 'analytics_hits', $date, $batch);
            $flagged += $this->flag($pdo, 'analytics_events', $date, $batch);
            $log("  done {$date} (flagged {$flagged} raw rows)");
            $processed++;
        }

        return $processed;
    }

    /** @return string[] */
    private function pendingDates(PDO $pdo): array
    {
        $sql = 'SELECT DISTINCT date FROM analytics_hits WHERE aggregated = 0
                UNION
                SELECT DISTINCT date FROM analytics_events WHERE aggregated = 0
                ORDER BY date ASC';
        return array_map(static fn ($r) => $r['date'], $pdo->query($sql)->fetchAll());
    }

    private function rebuildDaily(PDO $pdo, string $date): void
    {
        // Reset events to 0 for the date first so removed events don't linger.
        $pdo->prepare('UPDATE analytics_daily SET events = 0 WHERE date = ?')->execute([$date]);

        $pdo->prepare(
            'INSERT INTO analytics_daily
                (site_id, date, pageviews, unique_visitors, sessions, bot_hits, events)
             SELECT site_id, date,
                    SUM(is_bot = 0),
                    COUNT(DISTINCT CASE WHEN is_bot = 0 THEN visitor_day_hash END),
                    COUNT(DISTINCT CASE WHEN is_bot = 0 THEN session_hash END),
                    SUM(is_bot = 1),
                    0
             FROM analytics_hits
             WHERE date = :d
             GROUP BY site_id, date
             ON DUPLICATE KEY UPDATE
                 pageviews       = VALUES(pageviews),
                 unique_visitors = VALUES(unique_visitors),
                 sessions        = VALUES(sessions),
                 bot_hits        = VALUES(bot_hits)'
        )->execute([':d' => $date]);

        $pdo->prepare(
            'INSERT INTO analytics_daily (site_id, date, events)
             SELECT site_id, date, COUNT(*)
             FROM analytics_events
             WHERE date = :d AND is_bot = 0
             GROUP BY site_id, date
             ON DUPLICATE KEY UPDATE events = VALUES(events)'
        )->execute([':d' => $date]);
    }

    private function rebuildPages(PDO $pdo, string $date): void
    {
        $pdo->prepare('DELETE FROM analytics_pages_daily WHERE date = ?')->execute([$date]);
        $pdo->prepare(
            'INSERT INTO analytics_pages_daily (site_id, date, path, page_title, pageviews, visitors)
             SELECT site_id, date, path, MAX(page_title), COUNT(*), COUNT(DISTINCT visitor_day_hash)
             FROM analytics_hits
             WHERE date = :d AND is_bot = 0
             GROUP BY site_id, date, path'
        )->execute([':d' => $date]);
    }

    private function rebuildReferrers(PDO $pdo, string $date): void
    {
        $pdo->prepare('DELETE FROM analytics_referrers_daily WHERE date = ?')->execute([$date]);
        $pdo->prepare(
            'INSERT INTO analytics_referrers_daily (site_id, date, referrer_domain, pageviews, visitors)
             SELECT site_id, date, referrer_domain, COUNT(*), COUNT(DISTINCT visitor_day_hash)
             FROM analytics_hits
             WHERE date = :d AND is_bot = 0 AND referrer_domain <> \'\'
             GROUP BY site_id, date, referrer_domain'
        )->execute([':d' => $date]);
    }

    private function rebuildCampaigns(PDO $pdo, string $date): void
    {
        $pdo->prepare('DELETE FROM analytics_campaigns_daily WHERE date = ?')->execute([$date]);
        $pdo->prepare(
            'INSERT INTO analytics_campaigns_daily
                (site_id, date, utm_source, utm_medium, utm_campaign, pageviews, visitors)
             SELECT site_id, date, utm_source, utm_medium, utm_campaign,
                    COUNT(*), COUNT(DISTINCT visitor_day_hash)
             FROM analytics_hits
             WHERE date = :d AND is_bot = 0
               AND (utm_source <> \'\' OR utm_medium <> \'\' OR utm_campaign <> \'\')
             GROUP BY site_id, date, utm_source, utm_medium, utm_campaign'
        )->execute([':d' => $date]);
    }

    private function rebuildDevices(PDO $pdo, string $date): void
    {
        $pdo->prepare('DELETE FROM analytics_devices_daily WHERE date = ?')->execute([$date]);
        $pdo->prepare(
            'INSERT INTO analytics_devices_daily (site_id, date, device_type, pageviews, visitors)
             SELECT site_id, date, device_type, COUNT(*), COUNT(DISTINCT visitor_day_hash)
             FROM analytics_hits
             WHERE date = :d AND is_bot = 0
             GROUP BY site_id, date, device_type'
        )->execute([':d' => $date]);
    }

    private function rebuildDimensions(PDO $pdo, string $date): void
    {
        $pdo->prepare('DELETE FROM analytics_dimension_daily WHERE date = ?')->execute([$date]);

        // browser
        $pdo->prepare(
            "INSERT INTO analytics_dimension_daily (site_id, date, dimension, value, pageviews, visitors)
             SELECT site_id, date, 'browser', browser, COUNT(*), COUNT(DISTINCT visitor_day_hash)
             FROM analytics_hits WHERE date = :d AND is_bot = 0
             GROUP BY site_id, date, browser"
        )->execute([':d' => $date]);

        // operating system
        $pdo->prepare(
            "INSERT INTO analytics_dimension_daily (site_id, date, dimension, value, pageviews, visitors)
             SELECT site_id, date, 'os', operating_system, COUNT(*), COUNT(DISTINCT visitor_day_hash)
             FROM analytics_hits WHERE date = :d AND is_bot = 0
             GROUP BY site_id, date, operating_system"
        )->execute([':d' => $date]);

        // language
        $pdo->prepare(
            "INSERT INTO analytics_dimension_daily (site_id, date, dimension, value, pageviews, visitors)
             SELECT site_id, date, 'language', language, COUNT(*), COUNT(DISTINCT visitor_day_hash)
             FROM analytics_hits WHERE date = :d AND is_bot = 0 AND language <> ''
             GROUP BY site_id, date, language"
        )->execute([':d' => $date]);

        // screen resolution "WxH"
        $pdo->prepare(
            "INSERT INTO analytics_dimension_daily (site_id, date, dimension, value, pageviews, visitors)
             SELECT site_id, date, 'screen',
                    CONCAT(screen_width, 'x', screen_height),
                    COUNT(*), COUNT(DISTINCT visitor_day_hash)
             FROM analytics_hits WHERE date = :d AND is_bot = 0 AND screen_width > 0
             GROUP BY site_id, date, screen_width, screen_height"
        )->execute([':d' => $date]);
    }

    private function rebuildEvents(PDO $pdo, string $date): void
    {
        $pdo->prepare('DELETE FROM analytics_events_daily WHERE date = ?')->execute([$date]);
        $pdo->prepare(
            'INSERT INTO analytics_events_daily (site_id, date, event_name, event_count, visitors)
             SELECT site_id, date, event_name, COUNT(*), COUNT(DISTINCT visitor_day_hash)
             FROM analytics_events
             WHERE date = :d AND is_bot = 0
             GROUP BY site_id, date, event_name'
        )->execute([':d' => $date]);
    }

    /** Flip aggregated flag in bounded batches. Returns total rows flagged. */
    private function flag(PDO $pdo, string $table, string $date, int $batch): int
    {
        $batch = max(100, min(5000, $batch));
        $total = 0;
        do {
            $st = $pdo->prepare(
                "UPDATE {$table} SET aggregated = 1
                 WHERE date = :d AND aggregated = 0
                 LIMIT {$batch}"
            );
            $st->execute([':d' => $date]);
            $n = $st->rowCount();
            $total += $n;
        } while ($n === $batch);

        return $total;
    }
}
