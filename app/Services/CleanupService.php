<?php
declare(strict_types=1);

namespace AnalyticsLite\Services;

use AnalyticsLite\Core\Database;

/**
 * Deletes raw hits/events older than the retention window. Aggregated tables
 * are never touched. Uses small batched DELETEs (never one giant DELETE) so it
 * stays friendly on shared hosting and keeps the undo log small.
 *
 * Safety rule: only rows already flagged aggregated = 1 are removed, so no data
 * is lost if aggregation happens to be behind.
 */
final class CleanupService
{
    /**
     * @param callable(string):void $log
     * @return array{hits:int,events:int,logins:int}
     */
    public function run(int $retentionDays, int $batch, $log): array
    {
        $retentionDays = max(1, $retentionDays);
        $batch = max(100, min(10000, $batch));
        $cutoff = (new \DateTimeImmutable("-{$retentionDays} days"))->format('Y-m-d');

        $log("Retention: {$retentionDays} days (deleting raw rows before {$cutoff}, already aggregated).");

        $hits   = $this->purge('analytics_hits', $cutoff, $batch, $log);
        $events = $this->purge('analytics_events', $cutoff, $batch, $log);
        $logins = $this->purgeLoginAttempts();

        $log("Removed hits={$hits}, events={$events}, login_attempts={$logins}.");
        return ['hits' => $hits, 'events' => $events, 'logins' => $logins];
    }

    /** @param callable(string):void $log */
    private function purge(string $table, string $cutoff, int $batch, $log): int
    {
        $pdo   = Database::pdo();
        $total = 0;
        do {
            $st = $pdo->prepare(
                "DELETE FROM {$table}
                 WHERE date < :cutoff AND aggregated = 1
                 LIMIT {$batch}"
            );
            $st->execute([':cutoff' => $cutoff]);
            $n = $st->rowCount();
            $total += $n;
            if ($n > 0) {
                $log("  {$table}: deleted {$n} (running total {$total})");
                // Brief pause keeps replication/IO gentle on shared hosting.
                usleep(50000);
            }
        } while ($n === $batch);

        return $total;
    }

    private function purgeLoginAttempts(): int
    {
        $st = Database::pdo()->prepare(
            'DELETE FROM analytics_login_attempts WHERE attempted_at < (NOW() - INTERVAL 1 DAY)'
        );
        $st->execute();
        return $st->rowCount();
    }
}
