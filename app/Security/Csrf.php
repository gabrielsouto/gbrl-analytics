<?php
declare(strict_types=1);

namespace AnalyticsLite\Security;

use AnalyticsLite\Core\Session;

/**
 * Synchronizer-token CSRF protection for all state-changing admin forms.
 */
final class Csrf
{
    public static function token(): string
    {
        $t = Session::get('_csrf');
        if (!is_string($t) || $t === '') {
            $t = bin2hex(random_bytes(32));
            Session::set('_csrf', $t);
        }
        return $t;
    }

    public static function field(): string
    {
        return '<input type="hidden" name="_csrf" value="' . htmlspecialchars(self::token(), ENT_QUOTES) . '">';
    }

    public static function check(?string $sent): bool
    {
        $t = Session::get('_csrf');
        return is_string($t) && is_string($sent) && $sent !== '' && hash_equals($t, $sent);
    }

    /** Aborts the request with 403 if the posted token is invalid. */
    public static function verifyOrFail(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            return;
        }
        if (!self::check($_POST['_csrf'] ?? null)) {
            http_response_code(403);
            echo 'Invalid CSRF token';
            exit;
        }
    }
}
