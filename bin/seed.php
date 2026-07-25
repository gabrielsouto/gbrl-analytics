<?php
/**
 * Seed demo data: a few microsites + random raw hits/events over the last N
 * days, so you can see the dashboard populated. Run the aggregator afterwards.
 *
 *   php bin/seed.php --days=14
 *   php bin/aggregate.php
 *
 * Safe to re-run; sites are upserted, hits are appended (they land in the raw
 * tables flagged aggregated=0).
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "CLI only\n");
    exit(1);
}

require __DIR__ . '/../app/bootstrap.php';

use AnalyticsLite\Core\Database;
use AnalyticsLite\Repositories\EventRepository;
use AnalyticsLite\Repositories\HitRepository;
use AnalyticsLite\Repositories\SiteRepository;

$opts = getopt('', ['days::']);
$days = isset($opts['days']) ? max(1, (int) $opts['days']) : 14;

$sitesDef = [
    ['key' => 'marketing-site', 'name' => 'Marketing Site', 'host' => 'example.com'],
    ['key' => 'docs',           'name' => 'Documentation',  'host' => 'docs.example.com'],
    ['key' => 'shop',           'name' => 'Demo Shop',      'host' => 'shop.example.com'],
];

$paths      = ['/', '/features', '/pricing', '/docs', '/about'];
$referrers  = ['', '', '', 'https://www.google.com/', 'https://www.bing.com/', 'https://t.co/', 'https://instagram.com/'];
$devices    = ['desktop', 'desktop', 'mobile', 'mobile', 'mobile', 'tablet'];
$browsers   = ['Chrome', 'Chrome', 'Safari', 'Firefox', 'Edge'];
$oses       = ['Windows', 'Android', 'iOS', 'macOS', 'Linux'];
$langs      = ['pt-br', 'pt-br', 'pt-br', 'en-us', 'es'];
$screens    = [[1920, 1080], [1366, 768], [390, 844], [414, 896], [768, 1024]];
$utmSets    = [
    ['', '', '', '', ''],
    ['google', 'cpc', 'summer-promo', '', ''],
    ['social', 'social', 'launch', '', 'story-a'],
    ['newsletter', 'email', 'welcome', '', ''],
];
$eventNames = ['cta_click', 'copy_result', 'share', 'download'];

$pdo = Database::pdo();

echo "Seeding {$days} days of demo data...\n";

$siteIds = [];
foreach ($sitesDef as $s) {
    SiteRepository::upsertByKey($s['key'], $s['name'], [$s['host'], 'example.com'], true);
    $row = SiteRepository::findByKey($s['key']);
    $siteIds[$s['key']] = (int) $row['id'];
}

$rand = static fn (array $a) => $a[array_rand($a)];
$totalHits = 0;
$totalEvents = 0;

$pdo->beginTransaction();
try {
    for ($d = $days - 1; $d >= 0; $d--) {
        $day = (new DateTimeImmutable("-{$d} days"))->format('Y-m-d');
        foreach ($sitesDef as $s) {
            $siteId = $siteIds[$s['key']];
            // Vary volume by site and add a weekly-ish wave.
            $baseVisitors = random_int(15, 60);
            for ($v = 0; $v < $baseVisitors; $v++) {
                // A stable per-visitor-day hash (simulated).
                $visitor = hash('sha256', $s['key'] . '|' . $day . '|v' . $v);
                $pageviewsForVisitor = random_int(1, 4);
                for ($p = 0; $p < $pageviewsForVisitor; $p++) {
                    $hh = random_int(0, 23);
                    $mm = random_int(0, 59);
                    $occurred = $day . sprintf(' %02d:%02d:%02d', $hh, $mm, random_int(0, 59));
                    $session = hash('sha256', $visitor . '|' . intdiv($hh * 60 + $mm, 30));
                    $utm = $rand($utmSets);
                    $ref = $rand($referrers);
                    $refDomain = $ref !== '' ? (string) parse_url($ref, PHP_URL_HOST) : '';
                    $scr = $rand($screens);
                    $isBot = random_int(1, 25) === 1 ? 1 : 0;

                    HitRepository::insert([
                        ':site_id' => $siteId,
                        ':occurred_at' => $occurred,
                        ':date' => $day,
                        ':hostname' => $s['host'],
                        ':path' => $rand($paths),
                        ':page_title' => $s['name'],
                        ':referrer_domain' => $refDomain,
                        ':referrer_path' => '',
                        ':utm_source' => $utm[0],
                        ':utm_medium' => $utm[1],
                        ':utm_campaign' => $utm[2],
                        ':utm_term' => $utm[3],
                        ':utm_content' => $utm[4],
                        ':visitor_day_hash' => $visitor,
                        ':session_hash' => $session,
                        ':device_type' => $rand($devices),
                        ':browser' => $rand($browsers),
                        ':operating_system' => $rand($oses),
                        ':language' => $rand($langs),
                        ':screen_width' => $scr[0],
                        ':screen_height' => $scr[1],
                        ':is_bot' => $isBot,
                    ]);
                    $totalHits++;

                    if ($isBot === 0 && random_int(1, 5) === 1) {
                        EventRepository::insert([
                            ':site_id' => $siteId,
                            ':occurred_at' => $occurred,
                            ':date' => $day,
                            ':event_name' => $rand($eventNames),
                            ':event_label' => 'demo',
                            ':event_value' => (string) random_int(1, 999),
                            ':path' => $rand($paths),
                            ':visitor_day_hash' => $visitor,
                            ':session_hash' => $session,
                            ':is_bot' => 0,
                        ]);
                        $totalEvents++;
                    }
                }
            }
            SiteRepository::touchLastHit($siteId);
        }
    }
    $pdo->commit();
} catch (\Throwable $e) {
    $pdo->rollBack();
    fwrite(STDERR, 'Seed falhou: ' . $e->getMessage() . "\n");
    exit(1);
}

echo "Inserted {$totalHits} hits and {$totalEvents} events across " . count($sitesDef) . " sites.\n";
echo "Now run:  php bin/aggregate.php\n";
exit(0);
