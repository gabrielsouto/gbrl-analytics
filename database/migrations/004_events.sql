-- 004 Custom events
CREATE TABLE IF NOT EXISTS analytics_events (
    id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    site_id          INT UNSIGNED NOT NULL,
    occurred_at      DATETIME NOT NULL,
    date             DATE NOT NULL,
    event_name       VARCHAR(64) NOT NULL,
    event_label      VARCHAR(191) NOT NULL DEFAULT '',
    event_value      VARCHAR(191) NOT NULL DEFAULT '',
    path             VARCHAR(255) NOT NULL DEFAULT '/',
    visitor_day_hash CHAR(64) CHARACTER SET ascii NOT NULL,
    session_hash     CHAR(64) CHARACTER SET ascii NOT NULL,
    is_bot           TINYINT(1) NOT NULL DEFAULT 0,
    aggregated       TINYINT(1) NOT NULL DEFAULT 0,
    created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_ev_site_date (site_id, date),
    KEY idx_ev_site_name (site_id, event_name),
    KEY idx_ev_occurred (occurred_at),
    KEY idx_ev_agg (aggregated, date),
    CONSTRAINT fk_events_site FOREIGN KEY (site_id)
        REFERENCES analytics_sites (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
