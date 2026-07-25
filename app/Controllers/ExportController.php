<?php
declare(strict_types=1);

namespace AnalyticsLite\Controllers;

use AnalyticsLite\Repositories\MetricsRepository;
use AnalyticsLite\Repositories\SiteRepository;
use AnalyticsLite\Services\Csv;
use AnalyticsLite\Services\DateRange;

/**
 * CSV export of dashboard reports (with CSV-injection hardening).
 * GET /export?type=global&report=ranking&range=last30
 * GET /export?type=site&id=1&report=pages&range=last7
 */
final class ExportController extends Controller
{
    public function csv(): void
    {
        $type   = $this->get('type', 'global');
        $report = $this->get('report', 'ranking');
        $range  = DateRange::resolve($this->get('range'), $this->get('from'), $this->get('to'));

        $out = fopen('php://output', 'w');
        // UTF-8 BOM so Excel opens accented text correctly.
        fwrite($out, "\xEF\xBB\xBF");

        if ($type === 'site') {
            $id   = $this->intGet('id');
            $site = SiteRepository::findById($id);
            if ($site === null) {
                http_response_code(404);
                echo 'not found';
                return;
            }
            $this->exportSite($out, $id, (string) $report, $range, (string) $site['site_key']);
        } else {
            $this->exportGlobal($out, (string) $report, $range);
        }
        fclose($out);
    }

    private function exportGlobal($out, string $report, DateRange $range): void
    {
        if ($report === 'daily') {
            Csv::sendHeaders("global_daily_{$range->from}_{$range->to}.csv");
            Csv::row($out, ['date', 'pageviews', 'unique_visitors', 'sessions', 'events']);
            foreach (MetricsRepository::globalDaily($range->from, $range->to) as $r) {
                Csv::row($out, [$r['date'], $r['pageviews'], $r['unique_visitors'], $r['sessions'], $r['events']]);
            }
            return;
        }
        // default: ranking
        Csv::sendHeaders("global_ranking_{$range->from}_{$range->to}.csv");
        Csv::row($out, ['site', 'site_key', 'active', 'pageviews', 'unique_visitors', 'sessions', 'last_hit_at']);
        foreach (MetricsRepository::siteRanking($range->from, $range->to, 1000) as $r) {
            Csv::row($out, [
                $r['name'], $r['site_key'], (int) $r['active'],
                $r['pageviews'], $r['unique_visitors'], $r['sessions'], $r['last_hit_at'],
            ]);
        }
    }

    private function exportSite($out, int $id, string $report, DateRange $range, string $key): void
    {
        $tag = "{$key}_{$report}_{$range->from}_{$range->to}.csv";
        Csv::sendHeaders($tag);

        switch ($report) {
            case 'pages':
                Csv::row($out, ['path', 'title', 'pageviews', 'visitors']);
                foreach (MetricsRepository::topPages($id, $range->from, $range->to, 1000) as $r) {
                    Csv::row($out, [$r['label'], $r['title'] ?? '', $r['pageviews'], $r['visitors']]);
                }
                break;
            case 'referrers':
                Csv::row($out, ['referrer_domain', 'pageviews', 'visitors']);
                foreach (MetricsRepository::topReferrers($id, $range->from, $range->to, 1000) as $r) {
                    Csv::row($out, [$r['label'], $r['pageviews'], $r['visitors']]);
                }
                break;
            case 'campaigns':
                Csv::row($out, ['campaign', 'pageviews', 'visitors']);
                foreach (MetricsRepository::topCampaigns($id, $range->from, $range->to, 1000) as $r) {
                    Csv::row($out, [$r['label'], $r['pageviews'], $r['visitors']]);
                }
                break;
            case 'events':
                Csv::row($out, ['event_name', 'count', 'visitors']);
                foreach (MetricsRepository::topEvents($id, $range->from, $range->to, 1000) as $r) {
                    Csv::row($out, [$r['label'], $r['pageviews'], $r['visitors']]);
                }
                break;
            case 'devices':
                Csv::row($out, ['device_type', 'pageviews', 'visitors']);
                foreach (MetricsRepository::devices($id, $range->from, $range->to) as $r) {
                    Csv::row($out, [$r['label'], $r['pageviews'], $r['visitors']]);
                }
                break;
            case 'daily':
            default:
                Csv::row($out, ['date', 'pageviews', 'unique_visitors', 'sessions', 'events']);
                foreach (MetricsRepository::siteDaily($id, $range->from, $range->to) as $r) {
                    Csv::row($out, [$r['date'], $r['pageviews'], $r['unique_visitors'], $r['sessions'], $r['events']]);
                }
                break;
        }
    }
}
