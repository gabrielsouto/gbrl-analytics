<?php
/**
 * Bulk site importer (handles up to ~1.000 microsites easily).
 *
 *   php bin/import-sites.php caminho/para/sites.csv
 *   php bin/import-sites.php --generate=1000 --host-tpl="{key}.example.com"
 *
 * CSV columns (header required): site_key,name,allowed_hosts,active
 *   allowed_hosts: several hosts separated by space / comma / semicolon.
 *
 * Upserts by site_key inside a single transaction (fast, all-or-nothing).
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "CLI only\n");
    exit(1);
}

require __DIR__ . '/../app/bootstrap.php';

use AnalyticsLite\Core\Database;
use AnalyticsLite\Repositories\SiteRepository;

$opts = getopt('', ['generate::', 'host-tpl::']);

$pdo = Database::pdo();

if (isset($opts['generate'])) {
    // Synthetic generation mode - handy to stress test the ~1000-site target.
    $n   = max(1, (int) $opts['generate']);
    $tpl = (string) ($opts['host-tpl'] ?? '{key}.example.com');
    $pdo->beginTransaction();
    try {
        for ($i = 1; $i <= $n; $i++) {
            $key  = 'site-' . str_pad((string) $i, 4, '0', STR_PAD_LEFT);
            $name = 'Microsite ' . $i;
            $host = str_replace('{key}', $key, $tpl);
            SiteRepository::upsertByKey($key, $name, [$host, 'example.com'], true);
        }
        $pdo->commit();
    } catch (\Throwable $e) {
        $pdo->rollBack();
        fwrite(STDERR, 'Falha: ' . $e->getMessage() . "\n");
        exit(1);
    }
    fwrite(STDOUT, "Gerados/atualizados {$n} microsites.\n");
    exit(0);
}

$path = $argv[1] ?? null;
if (!$path || !is_file($path)) {
    fwrite(STDERR, "Uso: php bin/import-sites.php <arquivo.csv>  (ou --generate=N)\n");
    exit(1);
}

$fh = fopen($path, 'r');
if ($fh === false) {
    fwrite(STDERR, "Não foi possível abrir {$path}\n");
    exit(1);
}

$header = fgetcsv($fh);
$map = [];
if (is_array($header)) {
    foreach ($header as $i => $h) {
        $map[strtolower(trim((string) $h))] = $i;
    }
}
foreach (['site_key', 'name', 'allowed_hosts'] as $col) {
    if (!isset($map[$col])) {
        fwrite(STDERR, "CSV precisa do cabeçalho: site_key,name,allowed_hosts,active\n");
        exit(1);
    }
}

$pdo->beginTransaction();
$count = 0;
$skipped = 0;
try {
    while (($row = fgetcsv($fh)) !== false) {
        if (!is_array($row)) { continue; }
        $key  = strtolower(preg_replace('/[^a-z0-9._-]/i', '', (string) ($row[$map['site_key']] ?? '')) ?? '');
        $name = trim((string) ($row[$map['name']] ?? ''));
        if ($key === '' || $name === '') { $skipped++; continue; }
        $hosts = preg_split('/[;,\s]+/', (string) ($row[$map['allowed_hosts']] ?? '')) ?: [];
        $active = isset($map['active'])
            ? in_array(strtolower(trim((string) ($row[$map['active']] ?? '1'))), ['1', 'true', 'yes', 'sim', 'y'], true)
            : true;
        SiteRepository::upsertByKey($key, $name, $hosts, $active);
        $count++;
    }
    $pdo->commit();
} catch (\Throwable $e) {
    $pdo->rollBack();
    fclose($fh);
    fwrite(STDERR, 'Falha na importação (rollback): ' . $e->getMessage() . "\n");
    exit(1);
}
fclose($fh);

fwrite(STDOUT, "Importados/atualizados {$count} microsites (ignorados {$skipped}).\n");
exit(0);
