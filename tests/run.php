<?php
/**
 * Dependency-free test runner (no PHPUnit needed).
 *
 *   php tests/run.php
 *
 * Covers the pure/business logic that does NOT require a database:
 * IP anonymization, HMAC hashing & UA normalization, input sanitization,
 * bot detection, host authorization (incl. wildcards), date-range math and
 * CSV-injection hardening.
 */

declare(strict_types=1);

error_reporting(E_ALL);
ini_set('display_errors', '1');

define('ANALYTICS_ROOT', dirname(__DIR__));

// Minimal PSR-4 autoloader (no full bootstrap / no DB / no config file).
spl_autoload_register(static function (string $class): void {
    $prefix = 'AnalyticsLite\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $rel = substr($class, strlen($prefix));
    $path = ANALYTICS_ROOT . '/app/' . str_replace('\\', '/', $rel) . '.php';
    if (is_file($path)) {
        require $path;
    }
});

use AnalyticsLite\Core\Config;
use AnalyticsLite\Repositories\SiteRepository;
use AnalyticsLite\Services\BotDetector;
use AnalyticsLite\Services\Csv;
use AnalyticsLite\Services\DateRange;
use AnalyticsLite\Services\HashService;
use AnalyticsLite\Services\IpAnonymizer;
use AnalyticsLite\Services\Sanitizer;
use AnalyticsLite\Services\UserAgentParser;

// Provide a test config (hash secret + timezone).
Config::load([
    'hash_secret' => 'test-secret-key-for-unit-tests-only-000000',
    'app' => ['timezone' => 'America/Sao_Paulo'],
    'session_timeout_minutes' => 30,
    'paths' => ['logs' => sys_get_temp_dir()],
]);
date_default_timezone_set('America/Sao_Paulo');

$tests = 0;
$fails = 0;
function ok(bool $cond, string $msg): void
{
    global $tests, $fails;
    $tests++;
    if ($cond) {
        echo "  \033[32mPASS\033[0m {$msg}\n";
    } else {
        $fails++;
        echo "  \033[31mFAIL\033[0m {$msg}\n";
    }
}
function eq(mixed $a, mixed $b, string $msg): void
{
    ok($a === $b, $msg . '  (got: ' . var_export($a, true) . ')');
}

echo "== IpAnonymizer ==\n";
eq(IpAnonymizer::prefix('203.0.113.42'), '203.0.113.0', 'IPv4 drops last octet');
eq(IpAnonymizer::prefix('10.20.30.40'), '10.20.30.0', 'IPv4 prefix');
ok(!str_contains(IpAnonymizer::prefix('2001:db8:abcd:1234::1'), '1234'), 'IPv6 truncated to /48 (drops 4th hextet)');
eq(IpAnonymizer::prefix('not-an-ip'), 'invalid', 'invalid IP -> invalid');

echo "== HashService ==\n";
$h1 = HashService::visitorDayHash(1, '2026-07-22', '203.0.113.0', 'ua');
$h2 = HashService::visitorDayHash(1, '2026-07-23', '203.0.113.0', 'ua');
eq(strlen($h1), 64, 'visitor hash is 64 hex chars');
ok($h1 !== $h2, 'visitor hash changes across days (no cross-day tracking)');
ok($h1 === HashService::visitorDayHash(1, '2026-07-22', '203.0.113.0', 'ua'), 'visitor hash is deterministic same-day');
ok(HashService::visitorDayHash(2, '2026-07-22', '203.0.113.0', 'ua') !== $h1, 'different site -> different hash');
$s1 = HashService::sessionHash(1, '2026-07-22', 3600, '203.0.113.0', 'ua', 30);
$s2 = HashService::sessionHash(1, '2026-07-22', 3600 + 29 * 60, '203.0.113.0', 'ua', 30);
$s3 = HashService::sessionHash(1, '2026-07-22', 3600 + 31 * 60, '203.0.113.0', 'ua', 30);
ok($s1 === $s2, 'session hash stable within 30-min slot');
ok($s1 !== $s3, 'session hash rolls after timeout');
eq(HashService::normalizeUserAgent('Mozilla/5.0 (Windows NT 10.0)'), 'mozilla windows nt', 'UA normalize strips versions');

echo "== Sanitizer ==\n";
eq(Sanitizer::path('/foo#frag', 1024), '/foo', 'path strips fragment');
eq(Sanitizer::path('bar', 1024), '/bar', 'path gets leading slash');
eq(Sanitizer::path('', 1024), '/', 'empty path -> /');
eq(Sanitizer::hostname('Sub.Example.com/evil'), 'sub.example.com', 'hostname lowercased + cleaned');
[$rd, $rp] = Sanitizer::referrer('https://google.com/search?q=x#y', 255);
eq($rd, 'google.com', 'referrer domain parsed');
eq($rp, '/search', 'referrer path parsed (no query)');
eq(Sanitizer::language('PT-BR'), 'pt-br', 'language normalized');
eq(Sanitizer::screen('99999'), 0, 'implausible screen -> 0');
eq(Sanitizer::screen('1920'), 1920, 'valid screen kept');
eq(Sanitizer::text("a\x00b\ncd", 100), 'a b cd', 'text strips control chars');

echo "== UserAgentParser ==\n";
$ua = UserAgentParser::parse('Mozilla/5.0 (iPhone; CPU iPhone OS 16_0 like Mac OS X) AppleWebKit Version/16.0 Mobile Safari');
eq($ua['device_type'], 'mobile', 'iPhone -> mobile');
eq($ua['operating_system'], 'iOS', 'iPhone -> iOS');
$ua2 = UserAgentParser::parse('Mozilla/5.0 (Windows NT 10.0; Win64) Chrome/120 Safari/537');
eq($ua2['browser'], 'Chrome', 'Chrome detected');
eq($ua2['device_type'], 'desktop', 'Windows -> desktop');

echo "== BotDetector ==\n";
ok(BotDetector::isBot('Googlebot/2.1'), 'Googlebot flagged');
ok(BotDetector::isBot(''), 'empty UA flagged as bot');
ok(!BotDetector::isBot('Mozilla/5.0 (Windows NT 10.0) Chrome/120'), 'normal browser not a bot');

echo "== SiteRepository::hostAllowed ==\n";
$site = ['allowed_hosts' => "example.com\ncalculator.example.com"];
ok(SiteRepository::hostAllowed($site, 'example.com'), 'exact host allowed');
ok(SiteRepository::hostAllowed($site, 'calculator.example.com'), 'listed subdomain allowed');
ok(!SiteRepository::hostAllowed($site, 'evil.com'), 'unlisted host rejected');
$wild = ['allowed_hosts' => '*.example.com'];
ok(SiteRepository::hostAllowed($wild, 'a.example.com'), 'wildcard matches subdomain');
ok(SiteRepository::hostAllowed($wild, 'example.com'), 'wildcard matches apex');
ok(!SiteRepository::hostAllowed($wild, 'example.com.evil.com'), 'wildcard not fooled by suffix trick');

echo "== DateRange ==\n";
$r = DateRange::resolve('last7');
$diff = (new DateTimeImmutable($r->from))->diff(new DateTimeImmutable($r->to))->days;
eq($diff, 6, 'last7 spans 7 days');
ok($r->prevTo < $r->from, 'previous period ends before current');
$rc = DateRange::resolve('custom', '2026-07-10', '2026-07-01');
ok($rc->from <= $rc->to, 'custom range auto-orders from<=to');
ok(!DateRange::valid('2026-13-99'), 'invalid date rejected');
ok(DateRange::valid('2026-07-22'), 'valid date accepted');

echo "== Csv hardening ==\n";
$tmp = fopen('php://temp', 'r+');
Csv::row($tmp, ['=cmd()', 'normal', '+1', '-2', '@x']);
rewind($tmp);
$line = stream_get_contents($tmp);
fclose($tmp);
ok(str_contains($line, "'=cmd()"), 'formula = is neutralized');
ok(str_contains($line, "'+1"), 'formula + is neutralized');
ok(str_contains($line, "'@x"), 'formula @ is neutralized');

echo "\n";
if ($fails === 0) {
    echo "\033[32mAll {$tests} assertions passed.\033[0m\n";
    exit(0);
}
echo "\033[31m{$fails} of {$tests} assertions FAILED.\033[0m\n";
exit(1);
