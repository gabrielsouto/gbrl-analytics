<?php
/** @var string $__content */
/** @var string $__title */
use AnalyticsLite\Core\View;
use AnalyticsLite\Security\Auth;
use AnalyticsLite\Security\Csrf;
$user = Auth::check() ? Auth::user() : null;
?><!doctype html>
<html lang="pt-br">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title><?= View::e($__title) ?></title>
    <link rel="stylesheet" href="/assets/dashboard.css">
</head>
<body>
<header class="topbar">
    <div class="brand"><a href="/">Analytics <span>Lite</span></a></div>
    <?php if ($user): ?>
    <nav class="mainnav">
        <a href="/">Visão global</a>
        <a href="/sites">Microsites</a>
    </nav>
    <form class="logout" method="post" action="/logout">
        <?= Csrf::field() ?>
        <span class="who"><?= View::e($user['email']) ?></span>
        <button type="submit">Sair</button>
    </form>
    <?php endif; ?>
</header>
<main class="wrap">
    <?= $__content ?>
</main>
<footer class="foot">
    <p>Analytics Lite · privacidade por padrão · sem cookies, sem
       identificador permanente. Visitantes únicos e sessões são
       <strong>estimativas</strong>.</p>
</footer>
<script src="/assets/dashboard.js" defer></script>
</body>
</html>
