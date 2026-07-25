<?php
/**
 * Analytics Lite - configuration.
 *
 * Copy this file to config/config.php and fill in real values.
 * config/config.php MUST live OUTSIDE the public document root (it does here:
 * the document root is /public, this folder is a sibling) and must never be
 * committed to version control.
 *
 * Prefer environment variables for secrets. getenv() falls back to the
 * literal defaults below when the variable is not set, so you can run either
 * way. On many hosts you can set env vars in the control panel. You can also
 * edit the literals in config.php directly when the file is private.
 */

declare(strict_types=1);

return [
    // -------------------------------------------------------------------
    // Database (PDO / MySQL 8)
    // -------------------------------------------------------------------
    'db' => [
        // Many hosts provide a dedicated MySQL hostname.
        'host'    => getenv('ANALYTICS_DB_HOST') ?: '127.0.0.1',
        'port'    => (int)(getenv('ANALYTICS_DB_PORT') ?: 3306),
        'name'    => getenv('ANALYTICS_DB_NAME') ?: 'analytics_lite',
        'user'    => getenv('ANALYTICS_DB_USER') ?: 'root',
        'pass'    => getenv('ANALYTICS_DB_PASS') ?: '',
        'charset' => 'utf8mb4',
    ],

    // -------------------------------------------------------------------
    // Privacy / hashing
    // -------------------------------------------------------------------
    // 32+ random bytes. Generate with:  php -r "echo bin2hex(random_bytes(32));"
    // NEVER expose this. It is the HMAC key used to derive the daily visitor
    // hash. Rotating it resets unique-visitor continuity (a new day, in effect).
    'hash_secret' => getenv('ANALYTICS_HASH_SECRET') ?: 'CHANGE_ME_generate_with_random_bytes_32',

    // Raw-data retention in days (cleanup.php deletes analytics_hits/events
    // older than this; aggregated tables are kept forever).
    'raw_retention_days' => 30,

    // Session inactivity window (minutes) used to derive session_hash.
    'session_timeout_minutes' => 30,

    // -------------------------------------------------------------------
    // Realtime / live visitors panel
    // -------------------------------------------------------------------
    // The live panel reads raw analytics_hits (not the aggregates), so it only
    // reflects data still inside raw_retention_days. window_minutes must stay
    // well below that. poll_seconds is how often the dashboard re-fetches.
    'realtime' => [
        'window_minutes' => 5,   // "active now" = a hit in the last N minutes
        'poll_seconds'   => 15,  // dashboard auto-refresh cadence
        'top_pages'      => 8,   // how many active pages to list
        'top_sites'      => 10,  // global view: how many active sites to list
    ],

    // -------------------------------------------------------------------
    // Collector
    // -------------------------------------------------------------------
    'collector' => [
        'max_body_bytes'    => 8192,   // reject bigger POST bodies
        'max_url_len'       => 1024,
        'max_title_len'     => 512,
        'max_referrer_len'  => 1024,
        'max_event_name_len'=> 64,
        'max_event_label_len'=> 191,
        'max_event_value_len'=> 191,
        // Rate limit: max hits per IP-prefix per window (file-based, no Redis).
        'rate_limit_max'    => 240,
        'rate_limit_window' => 60,     // seconds
    ],

    // -------------------------------------------------------------------
    // Admin dashboard / auth
    // -------------------------------------------------------------------
    'app' => [
        'name'          => 'Analytics Lite',
        // Full public base URL of this install (no trailing slash).
        'base_url'      => getenv('ANALYTICS_BASE_URL') ?: 'https://analytics.example.com',
        // Login brute-force lockout.
        'login_max_attempts' => 5,
        'login_lockout_sec'  => 900,   // 15 min
        // Cookies only over HTTPS in production. Set false only for local http.
        'cookie_secure' => true,
        // Timezone used for the "date" bucketing and dashboard display.
        'timezone'      => 'America/Sao_Paulo',
    ],

    // -------------------------------------------------------------------
    // Paths (absolute). Defaults resolve relative to project root.
    // -------------------------------------------------------------------
    'paths' => [
        'storage' => dirname(__DIR__) . '/storage',
        'logs'    => dirname(__DIR__) . '/storage/logs',
        'locks'   => dirname(__DIR__) . '/storage/locks',
        'cache'   => dirname(__DIR__) . '/storage/cache',
    ],
];
