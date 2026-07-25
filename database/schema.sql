-- =====================================================================
-- Analytics Lite - full schema (MySQL 8, InnoDB, utf8mb4)
--
-- This file is the concatenation of every migration in database/migrations/
-- and is safe to run on a fresh database. No triggers, procedures or events
-- are used (all periodic work happens via cron + PHP CLI).
--
-- Charset note: hash columns use CHARACTER SET ascii (fixed 64-hex chars) to
-- keep indexes compact across ~1000 microsites.
-- =====================================================================

SET NAMES utf8mb4;
SET time_zone = '+00:00';

-- ---------------------------------------------------------------------
-- Migration bookkeeping
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS analytics_migrations (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    filename    VARCHAR(191) NOT NULL,
    applied_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_migration (filename)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Admin users
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS analytics_users (
    id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
    email          VARCHAR(191) NOT NULL,
    password_hash  VARCHAR(255) NOT NULL,
    display_name   VARCHAR(120) NOT NULL DEFAULT '',
    active         TINYINT(1) NOT NULL DEFAULT 1,
    last_login_at  DATETIME NULL DEFAULT NULL,
    created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_user_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Login throttling (brute-force lockout) - DB-backed so it works across the
-- multiple FastCGI processes a shared host may spawn.
CREATE TABLE IF NOT EXISTS analytics_login_attempts (
    id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    ip_prefix    VARCHAR(64) NOT NULL,
    email        VARCHAR(191) NOT NULL DEFAULT '',
    success      TINYINT(1) NOT NULL DEFAULT 0,
    attempted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_login_ip_time (ip_prefix, attempted_at),
    KEY idx_login_time (attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Sites (microsites)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS analytics_sites (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    -- Human-friendly slug OR random token used in the tracker snippet
    -- (data-site="..."). Unique across all sites.
    site_key      VARCHAR(64) CHARACTER SET ascii NOT NULL,
    name          VARCHAR(191) NOT NULL,
    -- Newline/comma separated list of authorized hostnames (parsed in PHP).
    -- Wildcards allowed as a leading "*." (e.g. *.example.com).
    allowed_hosts TEXT NOT NULL,
    active        TINYINT(1) NOT NULL DEFAULT 1,
    last_hit_at   DATETIME NULL DEFAULT NULL,
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_site_key (site_key),
    KEY idx_site_active (active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Raw hits (pageviews). Deleted after raw_retention_days by cleanup.php.
-- `aggregated` = 0 means not yet folded into the daily tables.
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS analytics_hits (
    id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    site_id           INT UNSIGNED NOT NULL,
    occurred_at       DATETIME NOT NULL,
    date              DATE NOT NULL,
    hostname          VARCHAR(191) NOT NULL DEFAULT '',
    path              VARCHAR(255) NOT NULL DEFAULT '/',
    page_title        VARCHAR(255) NOT NULL DEFAULT '',
    referrer_domain   VARCHAR(191) NOT NULL DEFAULT '',
    referrer_path     VARCHAR(255) NOT NULL DEFAULT '',
    utm_source        VARCHAR(128) NOT NULL DEFAULT '',
    utm_medium        VARCHAR(128) NOT NULL DEFAULT '',
    utm_campaign      VARCHAR(128) NOT NULL DEFAULT '',
    utm_term          VARCHAR(128) NOT NULL DEFAULT '',
    utm_content       VARCHAR(128) NOT NULL DEFAULT '',
    visitor_day_hash  CHAR(64) CHARACTER SET ascii NOT NULL,
    session_hash      CHAR(64) CHARACTER SET ascii NOT NULL,
    device_type       VARCHAR(16) NOT NULL DEFAULT 'unknown',
    browser           VARCHAR(48) NOT NULL DEFAULT 'unknown',
    operating_system  VARCHAR(48) NOT NULL DEFAULT 'unknown',
    language          VARCHAR(16) NOT NULL DEFAULT '',
    screen_width      SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    screen_height     SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    is_bot            TINYINT(1) NOT NULL DEFAULT 0,
    aggregated        TINYINT(1) NOT NULL DEFAULT 0,
    created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_hits_site_date (site_id, date),
    KEY idx_hits_site_path (site_id, path(190)),
    KEY idx_hits_site_visitor (site_id, visitor_day_hash),
    KEY idx_hits_site_referrer (site_id, referrer_domain),
    KEY idx_hits_site_campaign (site_id, utm_campaign),
    KEY idx_hits_occurred (occurred_at),
    -- Drives aggregate.php (find pending dates) and cleanup.php (delete old,
    -- already-aggregated rows) efficiently.
    KEY idx_hits_agg (aggregated, date),
    CONSTRAINT fk_hits_site FOREIGN KEY (site_id)
        REFERENCES analytics_sites (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Custom events
-- ---------------------------------------------------------------------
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

-- ---------------------------------------------------------------------
-- Aggregated daily totals (one row per site per day). Kept forever.
-- ---------------------------------------------------------------------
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

-- ---------------------------------------------------------------------
-- Aggregated breakdowns (kept forever; recomputed idempotently per day).
-- ---------------------------------------------------------------------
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

-- Generic dimension breakdown for the remaining dashboard axes
-- (browser, operating_system, language, screen resolution). Relational
-- (dimension + value), NOT JSON. Kept forever.
CREATE TABLE IF NOT EXISTS analytics_dimension_daily (
    site_id   INT UNSIGNED NOT NULL,
    date      DATE NOT NULL,
    dimension VARCHAR(16) NOT NULL,          -- browser | os | language | screen
    value     VARCHAR(64) NOT NULL DEFAULT '',
    pageviews INT UNSIGNED NOT NULL DEFAULT 0,
    visitors  INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (site_id, date, dimension, value),
    KEY idx_dim_site_date_dim (site_id, date, dimension),
    CONSTRAINT fk_dim_site FOREIGN KEY (site_id)
        REFERENCES analytics_sites (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
