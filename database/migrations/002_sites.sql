-- 002 Sites (microsites)
CREATE TABLE IF NOT EXISTS analytics_sites (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    site_key      VARCHAR(64) CHARACTER SET ascii NOT NULL,
    name          VARCHAR(191) NOT NULL,
    allowed_hosts TEXT NOT NULL,
    active        TINYINT(1) NOT NULL DEFAULT 1,
    last_hit_at   DATETIME NULL DEFAULT NULL,
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_site_key (site_key),
    KEY idx_site_active (active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
