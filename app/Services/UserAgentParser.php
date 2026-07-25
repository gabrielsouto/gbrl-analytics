<?php
declare(strict_types=1);

namespace AnalyticsLite\Services;

/**
 * Very small, dependency-free UA classifier. Returns coarse buckets only
 * (device type / browser family / OS family) - we deliberately avoid a
 * fine-grained fingerprint.
 */
final class UserAgentParser
{
    /** @return array{device_type:string,browser:string,operating_system:string} */
    public static function parse(string $ua): array
    {
        $l = strtolower($ua);

        return [
            'device_type'      => self::device($l),
            'browser'          => self::browser($l),
            'operating_system' => self::os($l),
        ];
    }

    private static function device(string $l): string
    {
        if ($l === '') {
            return 'unknown';
        }
        if (str_contains($l, 'ipad') || (str_contains($l, 'tablet') && !str_contains($l, 'mobile'))) {
            return 'tablet';
        }
        if (str_contains($l, 'mobi') || str_contains($l, 'iphone') || str_contains($l, 'android') && str_contains($l, 'mobile')) {
            return 'mobile';
        }
        if (str_contains($l, 'android')) {
            return 'mobile';
        }
        if (str_contains($l, 'windows') || str_contains($l, 'macintosh') || str_contains($l, 'x11') || str_contains($l, 'linux')) {
            return 'desktop';
        }
        return 'unknown';
    }

    private static function browser(string $l): string
    {
        // Order matters (Edge/Opera/Brave masquerade as Chrome).
        return match (true) {
            str_contains($l, 'edg/') || str_contains($l, 'edga') || str_contains($l, 'edgios') => 'Edge',
            str_contains($l, 'opr/') || str_contains($l, 'opera')                              => 'Opera',
            str_contains($l, 'samsungbrowser')                                                 => 'Samsung Internet',
            str_contains($l, 'firefox') || str_contains($l, 'fxios')                           => 'Firefox',
            str_contains($l, 'chrome') || str_contains($l, 'crios')                            => 'Chrome',
            str_contains($l, 'safari')                                                         => 'Safari',
            str_contains($l, 'msie') || str_contains($l, 'trident')                            => 'Internet Explorer',
            $l === ''                                                                          => 'unknown',
            default                                                                            => 'Other',
        };
    }

    private static function os(string $l): string
    {
        return match (true) {
            str_contains($l, 'windows nt') || str_contains($l, 'windows')      => 'Windows',
            str_contains($l, 'iphone') || str_contains($l, 'ipad') || str_contains($l, 'ios') => 'iOS',
            str_contains($l, 'mac os x') || str_contains($l, 'macintosh')      => 'macOS',
            str_contains($l, 'android')                                        => 'Android',
            str_contains($l, 'cros')                                           => 'ChromeOS',
            str_contains($l, 'linux') || str_contains($l, 'x11')               => 'Linux',
            $l === ''                                                          => 'unknown',
            default                                                           => 'Other',
        };
    }
}
