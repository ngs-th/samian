<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Deletes expired session rows in small batches (E01-REQ-40). Web requests no
 * longer delete old sessions at random, so no request holds the central store
 * for a long delete. Rows older than the session lifetime are removed, at most
 * BATCH rows per delete, and the next scheduled run continues the rest.
 */
final class PruneExpiredSessions extends Command
{
    /** Rows per delete. Kept small on purpose, so one delete stays short. */
    private const BATCH = 100;

    /** Deletes per run. The next run continues, so one run stays short (at most about 20,000 rows per run). */
    private const MAX_BATCHES = 200;

    protected $signature = 'samian:session-prune-expired';

    protected $description = 'Delete expired session rows in small batches';

    public function handle(): int
    {
        $connection = DB::connection(config('session.connection'));
        $table = (string) config('session.table', 'sessions');
        $cutoff = time() - ((int) config('session.lifetime', 120) * 60);
        $total = 0;

        for ($batch = 0; $batch < self::MAX_BATCHES; $batch++) {
            $deleted = $connection->table($table)
                ->whereIn('id', fn ($query) => $query->select('id')
                    ->from($table)
                    ->where('last_activity', '<', $cutoff)
                    ->limit(self::BATCH))
                ->delete();

            $total += $deleted;

            if ($deleted < self::BATCH) {
                break;
            }

            usleep(20_000);
        }

        $this->info("removed {$total} expired session rows");

        return self::SUCCESS;
    }
}
