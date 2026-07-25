<?php
/**
 * @var \AnalyticsLite\Services\DateRange $range
 * @var array $totals @var array $prev @var array $growth
 * @var array $daily @var array $ranking @var array $moves
 */
use AnalyticsLite\Core\Config;
use AnalyticsLite\Core\View;

$chart = array_map(static fn ($r) => [
    'date' => $r['date'],
    'pageviews' => (int) $r['pageviews'],
    'visitors' => (int) $r['unique_visitors'],
], $daily);
?>
<h1 class="pagetitle">Visão global</h1>

<?php View::renderBare('partials/filters', ['range' => $range, 'q' => [], 'action' => '/']); ?>

<div class="kpis">
    <div class="card kpi">
        <span class="k">Pageviews</span>
        <span class="v"><?= analytics_num($totals['pageviews']) ?></span>
        <?= analytics_growth($growth['pageviews']) ?>
    </div>
    <div class="card kpi">
        <span class="k">Visitantes únicos <em>(aprox.)</em></span>
        <span class="v"><?= analytics_num($totals['unique_visitors']) ?></span>
        <?= analytics_growth($growth['unique_visitors']) ?>
    </div>
    <div class="card kpi">
        <span class="k">Sessões <em>(aprox.)</em></span>
        <span class="v"><?= analytics_num($totals['sessions']) ?></span>
        <?= analytics_growth($growth['sessions']) ?>
    </div>
    <div class="card kpi">
        <span class="k">Eventos</span>
        <span class="v"><?= analytics_num($totals['events']) ?></span>
        <?= analytics_growth($growth['events']) ?>
    </div>
    <div class="card kpi muted">
        <span class="k">Tráfego de bots</span>
        <span class="v"><?= analytics_num($totals['bot_hits']) ?></span>
        <em>excluído dos KPIs</em>
    </div>
</div>

<section class="card live" id="live-panel"
         data-scope="global"
         data-poll="<?= (int) Config::get('realtime.poll_seconds', 15) ?>">
    <div class="card-head">
        <h3><span class="live-dot" aria-hidden="true"></span> Ao vivo agora</h3>
        <span class="subtle live-win">últimos <?= (int) Config::get('realtime.window_minutes', 5) ?> min</span>
    </div>
    <div class="live-kpis">
        <div class="live-kpi"><span class="v" id="live-visitors">–</span><span class="k">visitantes ativos</span></div>
        <div class="live-kpi"><span class="v" id="live-pageviews">–</span><span class="k">pageviews</span></div>
    </div>
    <h4 class="live-sub">Microsites ativos</h4>
    <ul class="live-list" id="live-sites"><li class="empty">Carregando…</li></ul>
</section>

<section class="card">
    <div class="card-head">
        <h3>Evolução diária</h3>
        <a class="btn small" href="/export?type=global&report=daily&range=<?= View::e($range->preset) ?>&from=<?= View::e($range->from) ?>&to=<?= View::e($range->to) ?>">Exportar CSV</a>
    </div>
    <canvas id="chart" height="240" aria-label="Gráfico de evolução diária"></canvas>
    <script type="application/json" id="chart-data"><?= json_encode($chart, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
</section>

<section class="card">
    <div class="card-head">
        <h3>Ranking de microsites</h3>
        <a class="btn small" href="/export?type=global&report=ranking&range=<?= View::e($range->preset) ?>&from=<?= View::e($range->from) ?>&to=<?= View::e($range->to) ?>">Exportar CSV</a>
    </div>
    <table class="grid">
        <thead><tr><th>Microsite</th><th class="num">Pageviews</th><th class="num">Visitantes</th><th class="num">Sessões</th><th>Última visita</th></tr></thead>
        <tbody>
        <?php foreach ($ranking as $s): ?>
            <tr>
                <td><a href="/site?id=<?= (int) $s['id'] ?>&range=<?= View::e($range->preset) ?>"><?= View::e($s['name']) ?></a>
                    <?php if ((int) $s['active'] !== 1): ?><span class="tag off">inativo</span><?php endif; ?></td>
                <td class="num"><?= analytics_num($s['pageviews']) ?></td>
                <td class="num"><?= analytics_num($s['unique_visitors']) ?></td>
                <td class="num"><?= analytics_num($s['sessions']) ?></td>
                <td><?= View::e($s['last_hit_at'] ?? '—') ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</section>

<div class="cols3">
    <section class="card">
        <h3>Maiores crescimentos</h3>
        <?php if (!$moves['growth']): ?><p class="empty">Sem dados.</p><?php else: ?>
        <ul class="movelist">
            <?php foreach ($moves['growth'] as $m): ?>
                <li><a href="/site?id=<?= (int) $m['id'] ?>"><?= View::e($m['name']) ?></a>
                    <?= analytics_growth((float) $m['delta_pct']) ?>
                    <small><?= analytics_num($m['previous']) ?> → <?= analytics_num($m['current']) ?></small></li>
            <?php endforeach; ?>
        </ul>
        <?php endif; ?>
    </section>
    <section class="card">
        <h3>Quedas anormais <em>(≥40%)</em></h3>
        <?php if (!$moves['drops']): ?><p class="empty">Nenhuma queda anormal.</p><?php else: ?>
        <ul class="movelist">
            <?php foreach ($moves['drops'] as $m): ?>
                <li><a href="/site?id=<?= (int) $m['id'] ?>"><?= View::e($m['name']) ?></a>
                    <?= analytics_growth((float) $m['delta_pct']) ?>
                    <small><?= analytics_num($m['previous']) ?> → <?= analytics_num($m['current']) ?></small></li>
            <?php endforeach; ?>
        </ul>
        <?php endif; ?>
    </section>
    <section class="card">
        <h3>Sem tráfego no período</h3>
        <?php if (!$moves['no_traffic']): ?><p class="empty">Todos tiveram tráfego.</p><?php else: ?>
        <ul class="movelist plain">
            <?php foreach (array_slice($moves['no_traffic'], 0, 50) as $m): ?>
                <li><a href="/site?id=<?= (int) $m['id'] ?>"><?= View::e($m['name']) ?></a>
                    <small><?= $m['last_hit_at'] ? 'última: ' . View::e($m['last_hit_at']) : 'nunca recebeu' ?></small></li>
            <?php endforeach; ?>
        </ul>
        <p class="hint"><?= analytics_num(count($moves['no_traffic'])) ?> microsite(s) sem tráfego.</p>
        <?php endif; ?>
    </section>
</div>
