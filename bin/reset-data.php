<?php
/**
 * Limpa TODOS os dados de analytics (microsites, hits, eventos e agregados),
 * mantendo os usuários administradores e o histórico de migrations.
 *
 * Uso:
 *   php bin/reset-data.php --yes            # apaga tudo (sites + dados)
 *   php bin/reset-data.php --data-only --yes  # mantém os sites, apaga só métricas
 *
 * Requer --yes para confirmar (evita apagar por engano).
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "CLI only\n");
    exit(1);
}

require __DIR__ . '/../app/bootstrap.php';

use AnalyticsLite\Core\Database;

$args     = $argv;
$confirm  = in_array('--yes', $args, true);
$dataOnly = in_array('--data-only', $args, true);

if (!$confirm) {
    fwrite(STDOUT, "Isto vai APAGAR os dados de analytics" .
        ($dataOnly ? " (mantendo os cadastros de microsites)" : " (incluindo os microsites)") .
        ".\nUsuários admin e migrations são preservados.\n" .
        "Repita com --yes para confirmar. Ex.:\n  php bin/reset-data.php" .
        ($dataOnly ? " --data-only" : "") . " --yes\n");
    exit(0);
}

$pdo = Database::pdo();

// Ordem respeita as FKs (mas o CASCADE já cobre; fazemos explícito por clareza).
$tables = [
    'analytics_events',
    'analytics_hits',
    'analytics_daily',
    'analytics_pages_daily',
    'analytics_referrers_daily',
    'analytics_campaigns_daily',
    'analytics_devices_daily',
    'analytics_events_daily',
    'analytics_dimension_daily',
    'analytics_login_attempts',
];
if (!$dataOnly) {
    $tables[] = 'analytics_sites';
}

$total = 0;
foreach ($tables as $t) {
    $n = $pdo->exec("DELETE FROM {$t}");
    $n = is_int($n) ? $n : 0;
    $total += $n;
    fwrite(STDOUT, "  {$t}: {$n} linha(s) removida(s)\n");
}

fwrite(STDOUT, "Concluído. Total removido: {$total} linha(s).\n");
if ($dataOnly) {
    fwrite(STDOUT, "Os microsites foram mantidos; as métricas foram zeradas.\n");
} else {
    fwrite(STDOUT, "Base limpa. Cadastre microsites reais em /sites.\n");
}
exit(0);
