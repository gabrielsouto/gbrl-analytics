<?php
declare(strict_types=1);

namespace AnalyticsLite\Repositories;

use AnalyticsLite\Core\Database;

final class HitRepository
{
    /** @param array<string,mixed> $h */
    public static function insert(array $h): void
    {
        $sql = 'INSERT INTO analytics_hits
            (site_id, occurred_at, date, hostname, path, page_title,
             referrer_domain, referrer_path, utm_source, utm_medium,
             utm_campaign, utm_term, utm_content, visitor_day_hash, session_hash,
             device_type, browser, operating_system, language,
             screen_width, screen_height, is_bot)
            VALUES
            (:site_id, :occurred_at, :date, :hostname, :path, :page_title,
             :referrer_domain, :referrer_path, :utm_source, :utm_medium,
             :utm_campaign, :utm_term, :utm_content, :visitor_day_hash, :session_hash,
             :device_type, :browser, :operating_system, :language,
             :screen_width, :screen_height, :is_bot)';
        Database::pdo()->prepare($sql)->execute($h);
    }
}
