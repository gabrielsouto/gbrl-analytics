<?php
declare(strict_types=1);

namespace AnalyticsLite\Controllers;

use AnalyticsLite\Core\Config;
use AnalyticsLite\Core\View;
use AnalyticsLite\Repositories\MetricsRepository;
use AnalyticsLite\Repositories\RealtimeRepository;
use AnalyticsLite\Repositories\SiteRepository;
use AnalyticsLite\Services\DateRange;

final class DashboardController extends Controller
{
    public function globalView(): void
    {
        $range = DateRange::resolve($this->get('range'), $this->get('from'), $this->get('to'));

        $totals = MetricsRepository::globalTotals($range->from, $range->to);
        $prev   = MetricsRepository::globalTotals($range->prevFrom, $range->prevTo);
        $daily  = MetricsRepository::globalDaily($range->from, $range->to);
        $rank   = MetricsRepository::siteRanking($range->from, $range->to, 100);
        $moves  = MetricsRepository::siteMovements($range->from, $range->to, $range->prevFrom, $range->prevTo);

        View::render('global', [
            'range'   => $range,
            'totals'  => $totals,
            'prev'    => $prev,
            'growth'  => self::growthSet($totals, $prev),
            'daily'   => $daily,
            'ranking' => $rank,
            'moves'   => $moves,
        ], 'Visão global · Analytics Lite');
    }

    public function siteView(): void
    {
        $id   = $this->intGet('id');
        $site = SiteRepository::findById($id);
        if ($site === null) {
            http_response_code(404);
            echo 'Microsite não encontrado.';
            return;
        }

        $range = DateRange::resolve($this->get('range'), $this->get('from'), $this->get('to'));

        $totals = MetricsRepository::siteTotals($id, $range->from, $range->to);
        $prev   = MetricsRepository::siteTotals($id, $range->prevFrom, $range->prevTo);
        $avgSec = MetricsRepository::approxAvgSessionSeconds($id, $range->from, $range->to);

        View::render('site', [
            'site'      => $site,
            'range'     => $range,
            'totals'    => $totals,
            'prev'      => $prev,
            'growth'    => self::growthSet($totals, $prev),
            'avg_sec'   => $avgSec,
            'daily'     => MetricsRepository::siteDaily($id, $range->from, $range->to),
            'pages'     => MetricsRepository::topPages($id, $range->from, $range->to),
            'referrers' => MetricsRepository::topReferrers($id, $range->from, $range->to),
            'campaigns' => MetricsRepository::topCampaigns($id, $range->from, $range->to),
            'devices'   => MetricsRepository::devices($id, $range->from, $range->to),
            'browsers'  => MetricsRepository::dimension($id, $range->from, $range->to, 'browser'),
            'os'        => MetricsRepository::dimension($id, $range->from, $range->to, 'os'),
            'languages' => MetricsRepository::dimension($id, $range->from, $range->to, 'language'),
            'screens'   => MetricsRepository::dimension($id, $range->from, $range->to, 'screen'),
            'events'    => MetricsRepository::topEvents($id, $range->from, $range->to),
        ], $site['name'] . ' · Analytics Lite');
    }

    /**
     * Live JSON endpoint polled by the dashboard. Returns the "right now"
     * snapshot from raw hits. With ?id=N it is scoped to one microsite,
     * otherwise it returns the global snapshot.
     */
    public function realtime(): void
    {
        $window = (int) Config::get('realtime.window_minutes', 5);

        $id = $this->intGet('id');
        if ($id > 0) {
            $site = SiteRepository::findById($id);
            if ($site === null) {
                $this->json(['error' => 'not_found'], 404);
            }
            $data = RealtimeRepository::forSite(
                $id,
                $window,
                (int) Config::get('realtime.top_pages', 8)
            );
        } else {
            $data = RealtimeRepository::global(
                $window,
                (int) Config::get('realtime.top_sites', 10)
            );
        }

        $data['window_minutes'] = $window;
        $this->json($data);
    }

    /** @return array<string,float> growth percent per KPI (null-safe). */
    private static function growthSet(array $cur, array $prev): array
    {
        $keys = ['pageviews', 'unique_visitors', 'sessions', 'events'];
        $out  = [];
        foreach ($keys as $k) {
            $out[$k] = self::pct((int) ($cur[$k] ?? 0), (int) ($prev[$k] ?? 0));
        }
        return $out;
    }

    private static function pct(int $cur, int $prev): float
    {
        if ($prev <= 0) {
            return $cur > 0 ? 100.0 : 0.0;
        }
        return round((($cur - $prev) / $prev) * 100.0, 1);
    }
}
