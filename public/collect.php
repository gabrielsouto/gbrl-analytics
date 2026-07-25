<?php
/**
 * Analytics Lite - collection endpoint.
 *
 * Accepts a small JSON payload from tracker.js, validates it hard, and stores a
 * pageview or custom event. Always answers fast with 204 (No Content).
 *
 * Security posture:
 *  - POST only; body size capped BEFORE parsing.
 *  - Content-Type application/json or text/plain (text/plain lets sendBeacon
 *    send a CORS "simple request" and avoid a preflight round-trip; the body is
 *    still parsed and validated as JSON).
 *  - Site is authorized by (site_key exists + active) AND (hostname is in the
 *    site's allowed_hosts). The Origin header is used as an ADDITIONAL check
 *    when present, never as the sole trust anchor (it can be absent/spoofed).
 *  - CORS reflects the Origin only for authorized hosts.
 *  - File-based rate limiting per anonymized IP prefix.
 *  - Known bots flagged (stored, excluded from KPIs).
 *  - Prepared statements everywhere; no internal errors leaked to the client.
 */

declare(strict_types=1);

require __DIR__ . '/../app/bootstrap.php';

use AnalyticsLite\Core\Config;
use AnalyticsLite\Core\Logger;
use AnalyticsLite\Repositories\EventRepository;
use AnalyticsLite\Repositories\HitRepository;
use AnalyticsLite\Repositories\SiteRepository;
use AnalyticsLite\Services\BotDetector;
use AnalyticsLite\Services\HashService;
use AnalyticsLite\Services\IpAnonymizer;
use AnalyticsLite\Services\RateLimiter;
use AnalyticsLite\Services\Sanitizer;
use AnalyticsLite\Services\UserAgentParser;

// ---- Baseline headers ---------------------------------------------------
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');
header('Vary: Origin');

$origin     = $_SERVER['HTTP_ORIGIN'] ?? '';
$originHost = $origin !== '' ? strtolower((string) parse_url($origin, PHP_URL_HOST)) : '';

// ---- CORS preflight -----------------------------------------------------
// Preflights carry no body, so per-site validation happens on the real POST.
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    if ($origin !== '') {
        header('Access-Control-Allow-Origin: ' . $origin);
        header('Access-Control-Allow-Methods: POST, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type');
        header('Access-Control-Max-Age: 86400');
    }
    http_response_code(204);
    exit;
}

// Helper: end the request quickly and quietly.
$done = static function (int $code = 204): never {
    http_response_code($code);
    exit;
};

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    $done(405);
}

// ---- Content-Type -------------------------------------------------------
$ctype = strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? ''));
if (!str_contains($ctype, 'application/json') && !str_contains($ctype, 'text/plain')) {
    $done(415);
}

// ---- Body size cap ------------------------------------------------------
$cfg = Config::get('collector');
$maxBody = (int) ($cfg['max_body_bytes'] ?? 8192);
$declared = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
if ($declared > $maxBody) {
    $done(413);
}
$raw = file_get_contents('php://input', false, null, 0, $maxBody + 1);
if ($raw === false || strlen($raw) === 0 || strlen($raw) > $maxBody) {
    $done(400);
}

// ---- Parse JSON ---------------------------------------------------------
try {
    $in = json_decode($raw, true, 8, JSON_THROW_ON_ERROR);
} catch (\JsonException) {
    $done(400);
}
if (!is_array($in)) {
    $done(400);
}

// ---- Rate limit (per anonymized IP prefix) ------------------------------
$ipPrefix = IpAnonymizer::prefix(IpAnonymizer::clientIp());
if (!RateLimiter::allow($ipPrefix)) {
    $done(429);
}

// ---- Resolve + authorize site ------------------------------------------
$siteKey = Sanitizer::text($in['s'] ?? '', 64);
if ($siteKey === '') {
    $done(400);
}

try {
    $site = SiteRepository::findByKey($siteKey);
} catch (\Throwable $e) {
    Logger::error('collect: site lookup failed');
    $done(204); // never leak internals; drop the hit
}
if ($site === null || (int) $site['active'] !== 1) {
    $done(403);
}
$siteId = (int) $site['id'];

$hostname = Sanitizer::hostname($in['h'] ?? '');
if ($hostname === '' || !SiteRepository::hostAllowed($site, $hostname)) {
    $done(403);
}

// Extra defense: if an Origin was sent, its host must also be authorized.
if ($originHost !== '' && !SiteRepository::hostAllowed($site, $originHost)) {
    $done(403);
}

// Reflect CORS only for authorized origins.
if ($origin !== '' && $originHost !== '' && SiteRepository::hostAllowed($site, $originHost)) {
    header('Access-Control-Allow-Origin: ' . $origin);
}

// ---- Bot + UA classification -------------------------------------------
$ua     = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
$isBot  = BotDetector::isBot($ua) ? 1 : 0;
$uaBits = UserAgentParser::parse($ua);
$uaNorm = HashService::normalizeUserAgent($ua);

// ---- Time + privacy hashes ---------------------------------------------
$now  = new \DateTimeImmutable('now');
$date = $now->format('Y-m-d');
$visitorHash = HashService::visitorDayHash($siteId, $date, $ipPrefix, $uaNorm);
$sessionHash = HashService::sessionHash(
    $siteId,
    $date,
    $now->getTimestamp(),
    $ipPrefix,
    $uaNorm,
    (int) Config::get('session_timeout_minutes', 30)
);

$type = ($in['t'] ?? 'pageview') === 'event' ? 'event' : 'pageview';
$path = Sanitizer::path($in['u'] ?? '/', (int) $cfg['max_url_len']);

try {
    if ($type === 'event') {
        $eventName = Sanitizer::text($in['en'] ?? '', (int) $cfg['max_event_name_len']);
        if ($eventName === '') {
            $done(400);
        }
        EventRepository::insert([
            ':site_id'          => $siteId,
            ':occurred_at'      => $now->format('Y-m-d H:i:s'),
            ':date'             => $date,
            ':event_name'       => $eventName,
            ':event_label'      => Sanitizer::text($in['el'] ?? '', (int) $cfg['max_event_label_len']),
            ':event_value'      => Sanitizer::text($in['ev'] ?? '', (int) $cfg['max_event_value_len']),
            ':path'             => $path,
            ':visitor_day_hash' => $visitorHash,
            ':session_hash'     => $sessionHash,
            ':is_bot'           => $isBot,
        ]);
    } else {
        [$refDomain, $refPath] = Sanitizer::referrer($in['rf'] ?? '', (int) $cfg['max_referrer_len']);
        // Don't record self-referrals as a referrer.
        if ($refDomain !== '' && $refDomain === $hostname) {
            $refDomain = '';
            $refPath   = '';
        }
        $utm = is_array($in['utm'] ?? null) ? $in['utm'] : [];

        HitRepository::insert([
            ':site_id'          => $siteId,
            ':occurred_at'      => $now->format('Y-m-d H:i:s'),
            ':date'             => $date,
            ':hostname'         => $hostname,
            ':path'             => $path,
            ':page_title'       => Sanitizer::text($in['ti'] ?? '', (int) $cfg['max_title_len']),
            ':referrer_domain'  => $refDomain,
            ':referrer_path'    => $refPath,
            ':utm_source'       => Sanitizer::utm($utm['source'] ?? ''),
            ':utm_medium'       => Sanitizer::utm($utm['medium'] ?? ''),
            ':utm_campaign'     => Sanitizer::utm($utm['campaign'] ?? ''),
            ':utm_term'         => Sanitizer::utm($utm['term'] ?? ''),
            ':utm_content'      => Sanitizer::utm($utm['content'] ?? ''),
            ':visitor_day_hash' => $visitorHash,
            ':session_hash'     => $sessionHash,
            ':device_type'      => $uaBits['device_type'],
            ':browser'          => $uaBits['browser'],
            ':operating_system' => $uaBits['operating_system'],
            ':language'         => Sanitizer::language($in['la'] ?? ''),
            ':screen_width'     => Sanitizer::screen($in['sw'] ?? 0),
            ':screen_height'    => Sanitizer::screen($in['sh'] ?? 0),
            ':is_bot'           => $isBot,
        ]);
    }

    // Throttled "last seen" update (avoid a write on every single hit).
    $last = $site['last_hit_at'] ?? null;
    if ($last === null || (time() - strtotime((string) $last)) > 60) {
        SiteRepository::touchLastHit($siteId);
    }
} catch (\Throwable $e) {
    Logger::error('collect: insert failed');
    $done(204); // swallow; never surface DB errors to the page
}

$done(204);
