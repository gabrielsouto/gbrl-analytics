<?php
/**
 * @var array $site @var \AnalyticsLite\Services\DateRange $range
 * @var array $totals @var array $prev @var array $growth @var ?float $avg_sec
 * @var array $daily @var array $pages @var array $referrers @var array $campaigns
 * @var array $devices @var array $browsers @var array $os @var array $languages
 * @var array $screens @var array $events
 */
use AnalyticsLite\Core\Config;
use AnalyticsLite\Core\View;

$sid = (int) $site['id'];
$chart = array_map(static fn ($r) => [
    'date' => $r['date'],
    'pageviews' => (int) $r['pageviews'],
    'visitors' => (int) $r['unique_visitors'],
], $daily);
$exp = static fn (string $rep): string =>
    '/export?type=site&id=' . $sid . '&report=' . $rep .
    '&range=' . rawurlencode($range->preset) . '&from=' . $range->from . '&to=' . $range->to;
?>
<div class="crumbs"><a href="/">Visão global</a> / <span><?= View::e($site['name']) ?></span></div>
<h1 class="pagetitle"><?= View::e($site['name']) ?>
    <?php if ((int) $site['active'] !== 1): ?><span class="tag off">inativo</span><?php endif; ?>
</h1>
<p class="subtle">site_key: <code><?= View::e($site['site_key']) ?></code></p>

<?php View::renderBare('partials/filters', ['range' => $range, 'q' => ['id' => (string) $sid], 'action' => '/site']); ?>

<div class="kpis">
    <div class="card kpi"><span class="k">Pageviews</span><span class="v"><?= analytics_num($totals['pageviews']) ?></span><?= analytics_growth($growth['pageviews']) ?></div>
    <div class="card kpi"><span class="k">Visitantes <em>(aprox.)</em></span><span class="v"><?= analytics_num($totals['unique_visitors']) ?></span><?= analytics_growth($growth['unique_visitors']) ?></div>
    <div class="card kpi"><span class="k">Sessões <em>(aprox.)</em></span><span class="v"><?= analytics_num($totals['sessions']) ?></span><?= analytics_growth($growth['sessions']) ?></div>
    <div class="card kpi"><span class="k">Eventos</span><span class="v"><?= analytics_num($totals['events']) ?></span><?= analytics_growth($growth['events']) ?></div>
    <div class="card kpi muted"><span class="k">Duração média sessão <em>(aprox.)</em></span><span class="v"><?= analytics_duration($avg_sec) ?></span><em>janela de retenção</em></div>
</div>

<section class="card live" id="live-panel"
         data-scope="site"
         data-id="<?= $sid ?>"
         data-poll="<?= (int) Config::get('realtime.poll_seconds', 15) ?>">
    <div class="card-head">
        <h3><span class="live-dot" aria-hidden="true"></span> Ao vivo agora</h3>
        <span class="subtle live-win">últimos <?= (int) Config::get('realtime.window_minutes', 5) ?> min</span>
    </div>
    <div class="live-kpis">
        <div class="live-kpi"><span class="v" id="live-visitors">–</span><span class="k">visitantes ativos</span></div>
        <div class="live-kpi"><span class="v" id="live-pageviews">–</span><span class="k">pageviews</span></div>
    </div>
    <h4 class="live-sub">Páginas ativas</h4>
    <ul class="live-list" id="live-pages"><li class="empty">Carregando…</li></ul>
</section>

<section class="card">
    <div class="card-head">
        <h3>Evolução diária</h3>
        <a class="btn small" href="<?= View::e($exp('daily')) ?>">Exportar CSV</a>
    </div>
    <canvas id="chart" height="240" aria-label="Gráfico de evolução diária"></canvas>
    <script type="application/json" id="chart-data"><?= json_encode($chart, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
</section>

<div class="cols2">
    <div>
        <div class="card-head bare"><span></span><a class="btn small" href="<?= View::e($exp('pages')) ?>">CSV</a></div>
        <?= analytics_breakdown('Páginas mais acessadas', $pages, 'pageviews', 'Página') ?>
    </div>
    <div>
        <div class="card-head bare"><span></span><a class="btn small" href="<?= View::e($exp('referrers')) ?>">CSV</a></div>
        <?= analytics_breakdown('Referrers / domínios de origem', $referrers, 'pageviews', 'Domínio') ?>
    </div>
</div>

<div class="cols2">
    <div>
        <div class="card-head bare"><span></span><a class="btn small" href="<?= View::e($exp('campaigns')) ?>">CSV</a></div>
        <?= analytics_breakdown('Campanhas UTM', $campaigns, 'pageviews', 'Campanha') ?>
    </div>
    <div>
        <div class="card-head bare"><span></span><a class="btn small" href="<?= View::e($exp('events')) ?>">CSV</a></div>
        <?= analytics_breakdown('Eventos personalizados', $events, 'pageviews', 'Evento') ?>
    </div>
</div>

<div class="cols2">
    <?= analytics_breakdown('Dispositivos', $devices, 'pageviews', 'Tipo') ?>
    <?= analytics_breakdown('Navegadores', $browsers, 'pageviews', 'Navegador') ?>
</div>
<div class="cols2">
    <?= analytics_breakdown('Sistemas operacionais', $os, 'pageviews', 'SO') ?>
    <?= analytics_breakdown('Idiomas', $languages, 'pageviews', 'Idioma') ?>
</div>
<div class="cols2">
    <?= analytics_breakdown('Resolução de tela', $screens, 'pageviews', 'Resolução') ?>
    <section class="card">
        <h3>Instalação do tracker</h3>
        <p>Verifique se o snippet está ativo neste microsite.</p>
        <button class="btn" id="test-tracker" data-id="<?= $sid ?>">Testar instalação</button>
        <p id="test-result" class="test-result"></p>
    </section>
</div>
