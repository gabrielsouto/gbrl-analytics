<?php
declare(strict_types=1);

namespace AnalyticsLite\Repositories;

use AnalyticsLite\Core\Database;

final class EventRepository
{
    /** @param array<string,mixed> $e */
    public static function insert(array $e): void
    {
        $sql = 'INSERT INTO analytics_events
            (site_id, occurred_at, date, event_name, event_label, event_value,
             path, visitor_day_hash, session_hash, is_bot)
            VALUES
            (:site_id, :occurred_at, :date, :event_name, :event_label, :event_value,
             :path, :visitor_day_hash, :session_hash, :is_bot)';
        Database::pdo()->prepare($sql)->execute($e);
    }
}
