<?php
/**
 * Analytics Lite - dashboard front controller / router.
 * The subdomain document root points here (public/). Static files
 * (tracker.js, collect.php, assets/*) are served directly by Apache; every
 * other path lands here.
 */

declare(strict_types=1);

require __DIR__ . '/../app/bootstrap.php';

use AnalyticsLite\Controllers\AuthController;
use AnalyticsLite\Controllers\DashboardController;
use AnalyticsLite\Controllers\ExportController;
use AnalyticsLite\Controllers\SiteController;
use AnalyticsLite\Core\Session;
use AnalyticsLite\Security\Auth;
use AnalyticsLite\Security\Csrf;

// ---- Security headers for all dashboard responses -----------------------
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Cross-Origin-Opener-Policy: same-origin');
header(
    "Content-Security-Policy: default-src 'self'; base-uri 'self'; " .
    "form-action 'self'; frame-ancestors 'none'; object-src 'none'; " .
    "img-src 'self' data:; style-src 'self'; script-src 'self'"
);

Session::start();

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$path   = rtrim(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/', '/');
if ($path === '') {
    $path = '/';
}

// CSRF check on every POST (state-changing) request.
if ($method === 'POST') {
    Csrf::verifyOrFail();
}

try {
    switch (true) {
        // ---- Auth -------------------------------------------------------
        case $path === '/login' && $method === 'GET':
            (new AuthController())->showLogin();
            break;
        case $path === '/login' && $method === 'POST':
            (new AuthController())->login();
            break;
        case $path === '/logout' && $method === 'POST':
            (new AuthController())->logout();
            break;

        // ---- Dashboard --------------------------------------------------
        case $path === '/' && $method === 'GET':
            Auth::requireLogin();
            (new DashboardController())->globalView();
            break;
        case $path === '/site' && $method === 'GET':
            Auth::requireLogin();
            (new DashboardController())->siteView();
            break;
        case $path === '/realtime' && $method === 'GET':
            Auth::requireLogin();
            (new DashboardController())->realtime();
            break;

        // ---- Export -----------------------------------------------------
        case $path === '/export' && $method === 'GET':
            Auth::requireLogin();
            (new ExportController())->csv();
            break;

        // ---- Site administration ---------------------------------------
        case $path === '/sites' && $method === 'GET':
            Auth::requireLogin();
            (new SiteController())->index();
            break;
        case $path === '/sites/new' && $method === 'GET':
            Auth::requireLogin();
            (new SiteController())->form();
            break;
        case $path === '/sites/save' && $method === 'POST':
            Auth::requireLogin();
            (new SiteController())->save();
            break;
        case $path === '/sites/toggle' && $method === 'POST':
            Auth::requireLogin();
            (new SiteController())->toggle();
            break;
        case $path === '/sites/import' && $method === 'GET':
            Auth::requireLogin();
            (new SiteController())->importForm();
            break;
        case $path === '/sites/import' && $method === 'POST':
            Auth::requireLogin();
            (new SiteController())->import();
            break;
        case $path === '/sites/test' && $method === 'GET':
            Auth::requireLogin();
            (new SiteController())->test();
            break;

        default:
            http_response_code(404);
            echo '<!doctype html><meta charset="utf-8"><title>404</title>' .
                 '<p style="font-family:sans-serif">Página não encontrada. ' .
                 '<a href="/">Voltar</a></p>';
    }
} catch (\Throwable $e) {
    \AnalyticsLite\Core\Logger::error('dashboard: ' . $e->getMessage(), [
        'file' => $e->getFile(), 'line' => $e->getLine(),
    ]);
    http_response_code(500);
    echo '<!doctype html><meta charset="utf-8"><title>Erro</title>' .
         '<p style="font-family:sans-serif">Ocorreu um erro interno.</p>';
}
