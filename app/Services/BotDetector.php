<?php
declare(strict_types=1);

namespace AnalyticsLite\Services;

/**
 * Heuristic bot detection based on the User-Agent. Bots are still stored
 * (is_bot=1) so they can be reported/filtered, but they are excluded from
 * visitor/session/pageview KPIs.
 */
final class BotDetector
{
    private const SIGNATURES = [
        'bot', 'crawl', 'spider', 'slurp', 'mediapartners', 'adsbot',
        'bingpreview', 'facebookexternalhit', 'facebot', 'ia_archiver',
        'semrush', 'ahrefs', 'mj12bot', 'dotbot', 'petalbot', 'yandex',
        'baiduspider', 'duckduckbot', 'applebot', 'headlesschrome',
        'phantomjs', 'python-requests', 'curl/', 'wget/', 'go-http-client',
        'httpclient', 'okhttp', 'axios', 'node-fetch', 'scrapy', 'monitor',
        'uptimerobot', 'pingdom', 'gtmetrix', 'lighthouse', 'chrome-lighthouse',
        'preview', 'whatsapp', 'telegrambot', 'discordbot', 'linkedinbot',
    ];

    public static function isBot(string $ua): bool
    {
        if ($ua === '') {
            // No UA at all is characteristic of scripts/bots.
            return true;
        }
        $l = strtolower($ua);
        foreach (self::SIGNATURES as $sig) {
            if (str_contains($l, $sig)) {
                return true;
            }
        }
        return false;
    }
}
