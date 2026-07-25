<?php
/** @var array $sites @var string $base_url @var string $flash */
use AnalyticsLite\Core\View;
use AnalyticsLite\Security\Csrf;
?>
<div class="card-head bare">
    <h1 class="pagetitle">Microsites</h1>
    <div class="actions">
        <a class="btn" href="/sites/import">Importar CSV</a>
        <a class="btn primary" href="/sites/new">Novo microsite</a>
    </div>
</div>

<?php if ($flash !== ''): ?><p class="alert ok"><?= View::e($flash) ?></p><?php endif; ?>

<section class="card">
<table class="grid sites">
    <thead><tr>
        <th>Nome</th><th>site_key</th><th>Hosts autorizados</th>
        <th>Ativo</th><th>Última visita</th><th>Ações</th>
    </tr></thead>
    <tbody>
    <?php foreach ($sites as $s): ?>
        <?php
        $snippet = "<script defer src=\"{$base_url}/tracker.js\" data-site=\"{$s['site_key']}\"></script>";
        ?>
        <tr>
            <td><a href="/site?id=<?= (int) $s['id'] ?>"><?= View::e($s['name']) ?></a></td>
            <td><code><?= View::e($s['site_key']) ?></code></td>
            <td class="hosts"><?= nl2br(View::e($s['allowed_hosts'])) ?></td>
            <td>
                <form method="post" action="/sites/toggle" class="inline">
                    <?= Csrf::field() ?>
                    <input type="hidden" name="id" value="<?= (int) $s['id'] ?>">
                    <input type="hidden" name="active" value="<?= (int) $s['active'] === 1 ? '0' : '1' ?>">
                    <button class="pill <?= (int) $s['active'] === 1 ? 'on' : 'off' ?>" type="submit">
                        <?= (int) $s['active'] === 1 ? 'Ativo' : 'Inativo' ?>
                    </button>
                </form>
            </td>
            <td><?= View::e($s['last_hit_at'] ?? '—') ?></td>
            <td class="rowactions">
                <a class="btn small" href="/sites/new?id=<?= (int) $s['id'] ?>">Editar</a>
                <button class="btn small copy" data-snippet="<?= View::e($snippet) ?>">Copiar snippet</button>
                <button class="btn small test" data-id="<?= (int) $s['id'] ?>">Testar</button>
                <span class="test-result" data-for="<?= (int) $s['id'] ?>"></span>
            </td>
        </tr>
    <?php endforeach; ?>
    <?php if (!$sites): ?>
        <tr><td colspan="6" class="empty">Nenhum microsite cadastrado ainda.</td></tr>
    <?php endif; ?>
    </tbody>
</table>
</section>
