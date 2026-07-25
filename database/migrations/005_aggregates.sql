-- 005 Aggregated tables (kept forever, recomputed idempotently per day)
CREATE TABLE IF NOT EXISTS analytics_daily (
    site_id         INT UNSIGNED NOT NULL,
    date            DATE NOT NULL,
    pageviews       INT UNSIGNED NOT NULL DEFAULT 0,
    unique_visitors INT UNSIGNED NOT NULL DEFAULT 0,
    sessions        INT UNSIGNED NOT NULL DEFAULT 0,
    events          INT UNSIGNED NOT NULL DEFAULT 0,
    bot_hits        INT UNSIGNED NOT NULL DEFAULT 0,
    created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (site_id, date),
    KEY idx_daily_date (date),
    CONSTRAINT fk_daily_site FOREIGN KEY (site_id)
        REFERENCES analytics_sites (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS analytics_pages_daily (
    site_id    INT UNSIGNED NOT NULL,
    date       DATE NOT NULL,
    path       VARCHAR(255) NOT NULL,
    page_title VARCHAR(255) NOT NULL DEFAULT '',
    pageviews  INT UNSIGNED NOT NULL DEFAULT 0,
    visitors   INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (site_id, date, path(190)),
    KEY idx_pages_site_date (site_id, date),
    CONSTRAINT fk_pages_site FOREIGN KEY (site_id)
        REFERENCES analytics_sites (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS analytics_referrers_daily (
    site_id         INT UNSIGNED NOT NULL,
    date            DATE NOT NULL,
    referrer_domain VARCHAR(191) NOT NULL,
    pageviews       INT UNSIGNED NOT NULL DEFAULT 0,
    visitors        INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (site_id, date, referrer_domain),
    KEY idx_ref_site_date (site_id, date),
    CONSTRAINT fk_ref_site FOREIGN KEY (site_id)
        REFERENCES analytics_sites (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS analytics_campaigns_daily (
    site_id      INT UNSIGNED NOT NULL,
    date         DATE NOT NULL,
    utm_source   VARCHAR(128) NOT NULL DEFAULT '',
    utm_medium   VARCHAR(128) NOT NULL DEFAULT '',
    utm_campaign VARCHAR(128) NOT NULL DEFAULT '',
    pageviews    INT UNSIGNED NOT NULL DEFAULT 0,
    visitors     INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (site_id, date, utm_source(48), utm_medium(48), utm_campaign(64)),
    KEY idx_camp_site_date (site_id, date),
    CONSTRAINT fk_camp_site FOREIGN KEY (site_id)
        REFERENCES analytics_sites (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS analytics_devices_daily (
    site_id     INT UNSIGNED NOT NULL,
    date        DATE NOT NULL,
    device_type VARCHAR(16) NOT NULL DEFAULT 'unknown',
    pageviews   INT UNSIGNED NOT NULL DEFAULT 0,
    visitors    INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (site_id, date, device_type),
    KEY idx_dev_site_date (site_id, date),
    CONSTRAINT fk_dev_site FOREIGN KEY (site_id)
        REFERENCES analytics_sites (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS analytics_events_daily (
    site_id     INT UNSIGNED NOT NULL,
    date        DATE NOT NULL,
    event_name  VARCHAR(64) NOT NULL,
    event_count INT UNSIGNED NOT NULL DEFAULT 0,
    visitors    INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (site_id, date, event_name),
    KEY idx_evd_site_date (site_id, date),
    CONSTRAINT fk_evd_site FOREIGN KEY (site_id)
        REFERENCES analytics_sites (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS analytics_dimension_daily (
    site_id   INT UNSIGNED NOT NULL,
    date      DATE NOT NULL,
    dimension VARCHAR(16) NOT NULL,
    value     VARCHAR(64) NOT NULL DEFAULT '',
    pageviews INT UNSIGNED NOT NULL DEFAULT 0,
    visitors  INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (site_id, date, dimension, value),
    KEY idx_dim_site_date_dim (site_id, date, dimension),
    CONSTRAINT fk_dim_site FOREIGN KEY (site_id)
        REFERENCES analytics_sites (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
