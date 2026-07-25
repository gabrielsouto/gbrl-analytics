<?php
declare(strict_types=1);

namespace AnalyticsLite\Controllers;

use AnalyticsLite\Core\Config;

abstract class Controller
{
    protected function redirect(string $to): never
    {
        // Relative Location (RFC 7231 compliant) so the app works unchanged on
        // localhost and in production without depending on base_url.
        if ($to === '' || $to[0] !== '/') {
            $to = '/';
        }
        header('Location: ' . $to);
        exit;
    }

    protected function get(string $key, ?string $default = null): ?string
    {
        $v = $_GET[$key] ?? $default;
        return is_string($v) ? $v : $default;
    }

    protected function post(string $key, ?string $default = null): ?string
    {
        $v = $_POST[$key] ?? $default;
        return is_string($v) ? $v : $default;
    }

    protected function intGet(string $key, int $default = 0): int
    {
        return (int) ($_GET[$key] ?? $default);
    }

    protected function json(mixed $data, int $code = 200): never
    {
        http_response_code($code);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        exit;
    }
}
