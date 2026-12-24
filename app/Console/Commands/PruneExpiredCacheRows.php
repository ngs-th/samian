<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;

/**
 * Deletes expired rows from the database cache table (E01-REQ-39). Login and
 * switch counters leave a row per key and window, and nothing else removes a
 * row that is never read again. Rows go in small batches, so no single delete
 * holds the store long enough to stall a counter lock (E01-REQ-38). Only rows
 * whose expiration has passed are selected and deleted, so open counters and
 * other live rows are never touched.
 *
 * The framework has no such command for the database store (its prune command
 * only covers the Redis tag store), so this one does the job.
 */
final class PruneExpiredCacheRows extends Command
{
    /** Rows per batch. Kept small on purpose, so one delete stays short. */
    private const BATCH = 500;

    protected $signature = 'samian:cache-prune-expired';

    protected $description = 'Delete expired rows from the database cache tables in small batches';

    public function handle(): int
    {
        $total = 0;

        foreach (array_unique(array_filter([config('cache.default'), config('cache.limiter')])) as $name) {
            $store = config("cache.stores.{$name}");

            if (($store['driver'] ?? null) !== 'database') {
                continue;
            }

            $total += $this->prune(DB::connection($store['connection'] ?? null), $store['table'] ?? 'cache');
        }

        $this->info("removed {$total} expired cache rows");

        return self::SUCCESS;
    }

    private function prune(ConnectionInterface $connection, string $table): int
    {
        $removed = 0;

        do {
            $now = time();

            // Laravel treats a row as gone once expiration <= now, so the same rule decides here.
            $keys = $connection->table($table)
                ->where('expiration', '<=', $now)
                ->orderBy('expiration')
                ->limit(self::BATCH)
                ->pluck('key')
                ->all();

            if ($keys === []) {
                break;
            }

            // The expiration check is repeated in the delete: a key rewritten after the select is kept.
            $removed += $connection->table($table)
                ->whereIn('key', $keys)
                ->where('expiration', '<=', $now)
                ->delete();

            // A short pause between batches lets waiting writers take the store.
            usleep(10_000);
        } while (count($keys) === self::BATCH);

        return $removed;
    }
}
