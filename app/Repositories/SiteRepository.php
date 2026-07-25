<?php
declare(strict_types=1);

namespace AnalyticsLite\Repositories;

use AnalyticsLite\Core\Database;
use PDO;

final class SiteRepository
{
    public static function generateKey(): string
    {
        return bin2hex(random_bytes(16)); // 32 hex chars
    }

    public static function findByKey(string $key): ?array
    {
        $st = Database::pdo()->prepare(
            'SELECT * FROM analytics_sites WHERE site_key = ? LIMIT 1'
        );
        $st->execute([$key]);
        $row = $st->fetch();
        return $row ?: null;
    }

    public static function findById(int $id): ?array
    {
        $st = Database::pdo()->prepare('SELECT * FROM analytics_sites WHERE id = ? LIMIT 1');
        $st->execute([$id]);
        $row = $st->fetch();
        return $row ?: null;
    }

    /** @return array<int,array<string,mixed>> */
    public static function all(bool $activeOnly = false): array
    {
        $sql = 'SELECT * FROM analytics_sites';
        if ($activeOnly) {
            $sql .= ' WHERE active = 1';
        }
        $sql .= ' ORDER BY name ASC';
        return Database::pdo()->query($sql)->fetchAll();
    }

    public static function create(string $name, array $hosts, ?string $key = null, bool $active = true): int
    {
        $key = $key ?: self::generateKey();
        $st  = Database::pdo()->prepare(
            'INSERT INTO analytics_sites (site_key, name, allowed_hosts, active)
             VALUES (?, ?, ?, ?)'
        );
        $st->execute([$key, $name, self::packHosts($hosts), $active ? 1 : 0]);
        return (int) Database::pdo()->lastInsertId();
    }

    public static function update(int $id, string $name, array $hosts, bool $active): void
    {
        $st = Database::pdo()->prepare(
            'UPDATE analytics_sites SET name = ?, allowed_hosts = ?, active = ? WHERE id = ?'
        );
        $st->execute([$name, self::packHosts($hosts), $active ? 1 : 0, $id]);
    }

    public static function setActive(int $id, bool $active): void
    {
        $st = Database::pdo()->prepare('UPDATE analytics_sites SET active = ? WHERE id = ?');
        $st->execute([$active ? 1 : 0, $id]);
    }

    public static function touchLastHit(int $id): void
    {
        // Cheap, index-friendly update on the primary key.
        $st = Database::pdo()->prepare('UPDATE analytics_sites SET last_hit_at = NOW() WHERE id = ?');
        $st->execute([$id]);
    }

    /** Upsert used by the CSV bulk importer (keyed by site_key when present). */
    public static function upsertByKey(string $key, string $name, array $hosts, bool $active): void
    {
        $st = Database::pdo()->prepare(
            'INSERT INTO analytics_sites (site_key, name, allowed_hosts, active)
             VALUES (:k, :n, :h, :a)
             ON DUPLICATE KEY UPDATE name = VALUES(name),
                                     allowed_hosts = VALUES(allowed_hosts),
                                     active = VALUES(active)'
        );
        $st->execute([
            ':k' => $key,
            ':n' => $name,
            ':h' => self::packHosts($hosts),
            ':a' => $active ? 1 : 0,
        ]);
    }

    /** @return string[] */
    public static function hosts(array $site): array
    {
        return self::unpackHosts((string) ($site['allowed_hosts'] ?? ''));
    }

    /**
     * Is $hostname authorized for $site? Supports exact match and a leading
     * "*." wildcard (e.g. "*.example.com" matches "a.example.com").
     */
    public static function hostAllowed(array $site, string $hostname): bool
    {
        $hostname = strtolower($hostname);
        foreach (self::hosts($site) as $allowed) {
            $allowed = strtolower($allowed);
            if ($allowed === $hostname) {
                return true;
            }
            if (str_starts_with($allowed, '*.')) {
                $suffix = substr($allowed, 1); // ".example.com"
                if ($hostname === substr($suffix, 1) || str_ends_with($hostname, $suffix)) {
                    return true;
                }
            }
        }
        return false;
    }

    /** @param string[] $hosts */
    private static function packHosts(array $hosts): string
    {
        $clean = [];
        foreach ($hosts as $h) {
            $h = strtolower(trim((string) $h));
            $h = preg_replace('/[^a-z0-9.\-*]/', '', $h) ?? '';
            if ($h !== '') {
                $clean[$h] = true;
            }
        }
        return implode("\n", array_keys($clean));
    }

    /** @return string[] */
    private static function unpackHosts(string $packed): array
    {
        $parts = preg_split('/[\r\n,]+/', $packed) ?: [];
        return array_values(array_filter(array_map('trim', $parts), static fn ($s) => $s !== ''));
    }
}
