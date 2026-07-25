<?php
declare(strict_types=1);

namespace AnalyticsLite\Repositories;

use AnalyticsLite\Core\Database;

final class UserRepository
{
    public static function findByEmail(string $email): ?array
    {
        $st = Database::pdo()->prepare('SELECT * FROM analytics_users WHERE email = ? LIMIT 1');
        $st->execute([strtolower(trim($email))]);
        return $st->fetch() ?: null;
    }

    public static function create(string $email, string $passwordHash, string $name): int
    {
        $st = Database::pdo()->prepare(
            'INSERT INTO analytics_users (email, password_hash, display_name) VALUES (?, ?, ?)'
        );
        $st->execute([strtolower(trim($email)), $passwordHash, $name]);
        return (int) Database::pdo()->lastInsertId();
    }

    public static function updatePassword(int $id, string $passwordHash): void
    {
        $st = Database::pdo()->prepare('UPDATE analytics_users SET password_hash = ? WHERE id = ?');
        $st->execute([$passwordHash, $id]);
    }

    public static function touchLogin(int $id): void
    {
        $st = Database::pdo()->prepare('UPDATE analytics_users SET last_login_at = NOW() WHERE id = ?');
        $st->execute([$id]);
    }
}
