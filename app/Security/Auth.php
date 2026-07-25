<?php
declare(strict_types=1);

namespace AnalyticsLite\Security;

use AnalyticsLite\Core\Config;
use AnalyticsLite\Core\Database;
use AnalyticsLite\Core\Session;
use AnalyticsLite\Repositories\UserRepository;
use AnalyticsLite\Services\IpAnonymizer;

/**
 * Admin authentication: password_hash/verify, DB-backed brute-force lockout,
 * session fixation defence (ID regenerated on login).
 */
final class Auth
{
    public static function check(): bool
    {
        return (int) Session::get('uid', 0) > 0;
    }

    public static function user(): array
    {
        return [
            'id'    => (int) Session::get('uid', 0),
            'email' => (string) Session::get('uemail', ''),
            'name'  => (string) Session::get('uname', ''),
        ];
    }

    public static function requireLogin(): void
    {
        if (!self::check()) {
            header('Location: /login');
            exit;
        }
    }

    /** True if this IP prefix is currently locked out. */
    public static function isLockedOut(string $ipPrefix): bool
    {
        $max    = (int) Config::get('app.login_max_attempts', 5);
        $window = (int) Config::get('app.login_lockout_sec', 900);

        // $window is an int from config; inline it (MySQL INTERVAL expects a
        // literal expression, and this avoids driver quirks with a bound param).
        $window = (int) $window;
        $st = Database::pdo()->prepare(
            "SELECT COUNT(*) FROM analytics_login_attempts
             WHERE ip_prefix = ? AND success = 0
               AND attempted_at > (NOW() - INTERVAL {$window} SECOND)"
        );
        $st->execute([$ipPrefix]);
        return (int) $st->fetchColumn() >= $max;
    }

    /**
     * Attempt login. Returns true on success. Always records the attempt.
     * Uses a constant-ish path (dummy verify) to reduce user-enumeration.
     */
    public static function attempt(string $email, string $password): bool
    {
        $ipPrefix = IpAnonymizer::prefix(IpAnonymizer::clientIp());

        if (self::isLockedOut($ipPrefix)) {
            return false;
        }

        $user = UserRepository::findByEmail($email);
        $ok   = false;

        if ($user && (int) $user['active'] === 1) {
            $ok = password_verify($password, (string) $user['password_hash']);
        } else {
            // Waste time on a dummy hash so timing doesn't leak account existence.
            password_verify($password, '$2y$10$usesomesillystringforsalt1234567890abcdefghi');
        }

        self::record($ipPrefix, $email, $ok);

        if ($ok && $user) {
            // Rehash if the cost/algorithm has since changed.
            if (password_needs_rehash((string) $user['password_hash'], PASSWORD_DEFAULT)) {
                UserRepository::updatePassword((int) $user['id'], password_hash($password, PASSWORD_DEFAULT));
            }
            Session::regenerate();
            Session::set('uid', (int) $user['id']);
            Session::set('uemail', (string) $user['email']);
            Session::set('uname', (string) $user['display_name']);
            UserRepository::touchLogin((int) $user['id']);
            return true;
        }

        return false;
    }

    public static function logout(): void
    {
        Session::destroy();
    }

    private static function record(string $ipPrefix, string $email, bool $success): void
    {
        $st = Database::pdo()->prepare(
            'INSERT INTO analytics_login_attempts (ip_prefix, email, success) VALUES (?, ?, ?)'
        );
        // Store only the anonymized prefix + email attempted (needed to throttle).
        $st->execute([$ipPrefix, substr($email, 0, 191), $success ? 1 : 0]);
    }
}
