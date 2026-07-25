<?php
/**
 * Shared bootstrap. Included by public entrypoints and CLI tools.
 *
 * - Registers a PSR-4 autoloader (so the app works even WITHOUT running
 *   `composer install`; if vendor/autoload.php exists it is used too).
 * - Loads config/config.php.
 * - Configures timezone + a file-based error handler that never leaks details.
 */

declare(strict_types=1);

define('ANALYTICS_ROOT', dirname(__DIR__));

// ---- Autoloading --------------------------------------------------------
$vendor = ANALYTICS_ROOT . '/vendor/autoload.php';
if (is_file($vendor)) {
    require $vendor;
}
spl_autoload_register(static function (string $class): void {
    $prefix = 'AnalyticsLite\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $rel  = substr($class, strlen($prefix));
    $path = ANALYTICS_ROOT . '/app/' . str_replace('\\', '/', $rel) . '.php';
    if (is_file($path)) {
        require $path;
    }
});

// ---- Config -------------------------------------------------------------
$configFile = ANALYTICS_ROOT . '/config/config.php';
if (!is_file($configFile)) {
    http_response_code(500);
    // Do not leak paths in production; this only fires before install.
    error_log('Analytics Lite: config/config.php missing');
    exit(PHP_SAPI === 'cli' ? "Missing config/config.php (copy config.example.php)\n" : '');
}
$GLOBALS['ANALYTICS_CONFIG'] = require $configFile;

\AnalyticsLite\Core\Config::load($GLOBALS['ANALYTICS_CONFIG']);

// View helper functions.
require ANALYTICS_ROOT . '/app/helpers.php';

// ---- Runtime hardening --------------------------------------------------
date_default_timezone_set(\AnalyticsLite\Core\Config::get('app.timezone', 'UTC'));

// Never display errors to clients; always log to a private file.
ini_set('display_errors', '0');
ini_set('log_errors', '1');
$logDir = \AnalyticsLite\Core\Config::get('paths.logs', ANALYTICS_ROOT . '/storage/logs');
@ini_set('error_log', $logDir . '/php-error.log');

set_exception_handler(static function (\Throwable $e): void {
    \AnalyticsLite\Core\Logger::error('Uncaught: ' . $e->getMessage(), [
        'file' => $e->getFile(),
        'line' => $e->getLine(),
    ]);
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, 'Error: ' . $e->getMessage() . "\n");
        exit(1);
    }
    if (!headers_sent()) {
        http_response_code(500);
    }
    // No internal detail to the client.
    echo 'Internal error';
});
