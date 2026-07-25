<?php
/** @var ?array $site @var string $base_url */
use AnalyticsLite\Core\View;
use AnalyticsLite\Security\Csrf;

$isEdit = $site !== null;
$key    = $isEdit ? (string) $site['site_key'] : '';
$name   = $isEdit ? (string) $site['name'] : '';
$hosts  = $isEdit ? (string) $site['allowed_hosts'] : '';
$active = $isEdit ? (int) $site['active'] === 1 : true;
?>
<div class="crumbs"><a href="/sites">Microsites</a> / <span><?= $isEdit ? 'Editar' : 'Novo' ?></span></div>
<h1 class="pagetitle"><?= $isEdit ? 'Editar microsite' : 'Novo microsite' ?></h1>

<section class="card form">
<form method="post" action="/sites/save" autocomplete="off">
    <?= Csrf::field() ?>
    <?php if ($isEdit): ?><input type="hidden" name="id" value="<?= (int) $site['id'] ?>"><?php endif; ?>

    <label>Nome
        <input type="text" name="name" required maxlength="191" value="<?= View::e($name) ?>">
    </label>

    <label>site_key (usado no snippet, <code>data-site</code>)
        <input type="text" name="site_key" maxlength="64"
               value="<?= View::e($key) ?>" <?= $isEdit ? 'readonly' : '' ?>
               placeholder="ex.: marketing-site (deixe vazio para gerar)">
        <?php if ($isEdit): ?><small>A chave não pode ser alterada após a criação.</small><?php endif; ?>
    </label>

    <label>Hostnames autorizados (um por linha; aceita <code>*.example.com</code>)
        <textarea name="allowed_hosts" rows="4" placeholder="example.com&#10;calculator.example.com"><?= View::e($hosts) ?></textarea>
    </label>

    <label class="check">
        <input type="checkbox" name="active" value="1" <?= $active ? 'checked' : '' ?>> Ativo
    </label>

    <div class="form-actions">
        <a class="btn" href="/sites">Cancelar</a>
        <button class="btn primary" type="submit">Salvar</button>
    </div>
</form>
</section>

<?php if ($isEdit): ?>
<section class="card">
    <h3>Snippet de instalação</h3>
    <pre class="snippet">&lt;script defer src="<?= View::e($base_url) ?>/tracker.js" data-site="<?= View::e($key) ?>"&gt;&lt;/script&gt;</pre>
</section>
<?php endif; ?>
