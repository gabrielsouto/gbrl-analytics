<?php
/**
 * View helper functions (loaded globally by bootstrap). All output-producing
 * helpers escape their inputs to prevent XSS.
 */

declare(strict_types=1);

use AnalyticsLite\Core\View;

if (!function_exists('analytics_num')) {
    function analytics_num(int|float|string|null $n): string
    {
        return number_format((float) $n, 0, ',', '.');
    }
}

if (!function_exists('analytics_growth')) {
    /** Colored +/- growth badge. */
    function analytics_growth(float $pct): string
    {
        $cls = $pct > 0 ? 'up' : ($pct < 0 ? 'down' : 'flat');
        $sig = $pct > 0 ? '+' : '';
        return '<span class="growth ' . $cls . '">' . $sig . number_format($pct, 1, ',', '.') . '%</span>';
    }
}

if (!function_exists('analytics_duration')) {
    function analytics_duration(?float $seconds): string
    {
        if ($seconds === null) {
            return '—';
        }
        $s = (int) round($seconds);
        $m = intdiv($s, 60);
        $r = $s % 60;
        return $m > 0 ? "{$m}m {$r}s" : "{$r}s";
    }
}

if (!function_exists('analytics_breakdown')) {
    /**
     * Render a breakdown block with proportional bars.
     * @param array<int,array<string,mixed>> $rows each has label + a metric key
     */
    function analytics_breakdown(string $title, array $rows, string $metric = 'pageviews', string $labelHead = 'Item'): string
    {
        $max = 0;
        foreach ($rows as $r) {
            $max = max($max, (int) ($r[$metric] ?? 0));
        }
        $max = max(1, $max);

        $html = '<section class="card breakdown"><h3>' . View::e($title) . '</h3>';
        if (!$rows) {
            $html .= '<p class="empty">Sem dados no período.</p></section>';
            return $html;
        }
        $html .= '<table class="bars"><thead><tr><th>' . View::e($labelHead)
               . '</th><th class="num">Views</th><th class="num">Visitantes</th></tr></thead><tbody>';
        foreach ($rows as $r) {
            $val = (int) ($r[$metric] ?? 0);
            $pct = (int) round(($val / $max) * 100);
            $label = (string) ($r['label'] ?? '');
            if ($label === '') {
                $label = '(vazio)';
            }
            // Width is applied by dashboard.js (data-pct) so we don't need an
            // inline style attribute, keeping the CSP strict (style-src 'self').
            $html .= '<tr><td class="lbl"><span class="barfill" data-pct="' . $pct . '"></span>'
                   . '<span class="lbltext">' . View::e($label) . '</span></td>'
                   . '<td class="num">' . analytics_num($val) . '</td>'
                   . '<td class="num">' . analytics_num((int) ($r['visitors'] ?? 0)) . '</td></tr>';
        }
        $html .= '</tbody></table></section>';
        return $html;
    }
}
