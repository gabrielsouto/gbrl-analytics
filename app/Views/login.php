<?php
/** @var string $error */
use AnalyticsLite\Core\View;
use AnalyticsLite\Security\Csrf;
?><!doctype html>
<html lang="pt-br">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title>Entrar · Analytics Lite</title>
    <link rel="stylesheet" href="/assets/dashboard.css">
</head>
<body class="login-body">
<div class="login-card">
    <h1>Analytics <span>Lite</span></h1>
    <?php if ($error !== ''): ?>
        <p class="alert error"><?= View::e($error) ?></p>
    <?php endif; ?>
    <form method="post" action="/login" autocomplete="off">
        <?= Csrf::field() ?>
        <label>E-mail
            <input type="email" name="email" required autofocus>
        </label>
        <label>Senha
            <input type="password" name="password" required>
        </label>
        <button type="submit" class="btn primary">Entrar</button>
    </form>
</div>
</body>
</html>
