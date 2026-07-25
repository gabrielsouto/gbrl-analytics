<?php
/**
 * Database migrator.
 *
 *   php bin/migrate.php            # create DB (if missing) + apply pending migrations
 *   php bin/migrate.php --fresh    # DROP and recreate the database, then migrate
 *
 * Idempotent: already-applied files (tracked in analytics_migrations) are skipped.
 * Safe to run repeatedly. CLI only.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "CLI only\n");
    exit(1);
}

require __DIR__ . '/../app/bootstrap.php';

use AnalyticsLite\Core\Config;

$fresh = in_array('--fresh', $argv, true);
$c     = Config::get('db');
$dbName = $c['name'];

function connect(array $c, bool $withDb): PDO
{
    $dsn = $withDb
        ? sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', $c['host'], (int) $c['port'], $c['name'], $c['charset'])
        : sprintf('mysql:host=%s;port=%d;charset=%s', $c['host'], (int) $c['port'], $c['charset']);
    return new PDO($dsn, $c['user'], $c['pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
}

echo "Connecting to {$c['host']}:{$c['port']} ...\n";
$server = connect($c, false);

$quoted = '`' . str_replace('`', '', (string) $dbName) . '`';
if ($fresh) {
    echo "Dropping database {$dbName} (--fresh) ...\n";
    $server->exec("DROP DATABASE IF EXISTS {$quoted}");
}
echo "Ensuring database {$dbName} exists ...\n";
$server->exec("CREATE DATABASE IF NOT EXISTS {$quoted} CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

$pdo = connect($c, true);

// Bookkeeping table.
$pdo->exec(
    'CREATE TABLE IF NOT EXISTS analytics_migrations (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        filename VARCHAR(191) NOT NULL,
        applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id), UNIQUE KEY uq_migration (filename)
     ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
);

$applied = [];
foreach ($pdo->query('SELECT filename FROM analytics_migrations')->fetchAll() as $r) {
    $applied[$r['filename']] = true;
}

$dir   = dirname(__DIR__) . '/database/migrations';
$files = glob($dir . '/*.sql') ?: [];
sort($files, SORT_STRING);

$count = 0;
foreach ($files as $file) {
    $name = basename($file);
    if (isset($applied[$name])) {
        echo "  skip {$name} (already applied)\n";
        continue;
    }
    echo "  apply {$name} ...\n";
    $sql = (string) file_get_contents($file);

    // NOTE: DDL (CREATE TABLE, etc.) triggers an IMPLICIT COMMIT in MySQL, so
    // wrapping migrations in a transaction is pointless and actually breaks
    // (commit() would find "no active transaction"). Statements use
    // IF NOT EXISTS, so re-running a partially-applied file is safe.
    try {
        foreach (splitSql($sql) as $stmt) {
            $pdo->exec($stmt);
        }
        $ins = $pdo->prepare('INSERT INTO analytics_migrations (filename) VALUES (?)');
        $ins->execute([$name]);
        $count++;
    } catch (\Throwable $e) {
        fwrite(STDERR, "  FAILED {$name}: " . $e->getMessage() . "\n");
        exit(1);
    }
}

echo "Done. Applied {$count} new migration(s).\n";

/** Split a .sql file into individual statements (simple ';' at line end). */
function splitSql(string $sql): array
{
    // Remove line comments starting with -- and blank lines noise.
    $lines = preg_split('/\R/', $sql) ?: [];
    $clean = [];
    foreach ($lines as $ln) {
        $t = ltrim($ln);
        if (str_starts_with($t, '--')) {
            continue;
        }
        $clean[] = $ln;
    }
    $joined = implode("\n", $clean);
    $parts  = preg_split('/;\s*(?:\n|$)/', $joined) ?: [];
    return array_values(array_filter(array_map('trim', $parts), static fn ($s) => $s !== ''));
}
