<?php
/** @var string $flash */
use AnalyticsLite\Core\View;
use AnalyticsLite\Security\Csrf;
?>
<div class="crumbs"><a href="/sites">Microsites</a> / <span>Importar CSV</span></div>
<h1 class="pagetitle">Importar microsites (CSV)</h1>

<?php if ($flash !== ''): ?><p class="alert ok"><?= View::e($flash) ?></p><?php endif; ?>

<section class="card form">
    <p>Envie um arquivo CSV com cabeçalho. Colunas: <code>site_key,name,allowed_hosts,active</code>.
       Em <code>allowed_hosts</code> separe vários hosts por espaço, vírgula ou ponto-e-vírgula.
       A importação faz <em>upsert</em> pela <code>site_key</code>.</p>
    <pre class="snippet">site_key,name,allowed_hosts,active
marketing-site,Marketing Site,example.com www.example.com,1
docs,Documentation,docs.example.com,1</pre>

    <form method="post" action="/sites/import" enctype="multipart/form-data">
        <?= Csrf::field() ?>
        <label>Arquivo CSV
            <input type="file" name="csv" accept=".csv,text/csv" required>
        </label>
        <div class="form-actions">
            <a class="btn" href="/sites">Cancelar</a>
            <button class="btn primary" type="submit">Importar</button>
        </div>
    </form>
    <p class="hint">Para cargas de até 1.000 microsites, prefira a ferramenta de linha de comando
       <code>php bin/import-sites.php arquivo.csv</code> (mais rápida e sem limite de upload).</p>
</section>
