<?php

namespace App\Console\Commands;

use App\Domain\Backup\TenantBackup;
use Illuminate\Console\Command;
use Throwable;

final class TenantRestoreCommand extends Command
{
    protected $signature = 'tenant:restore {tenant_id : Tenant UUID} {snapshot : Snapshot id} {--reconcile : Confirm cutover after reviewing post-snapshot writes}';

    protected $description = 'Verify and restore one tenant from an isolated SQLite Backup API snapshot';

    public function handle(TenantBackup $backup): int
    {
        try {
            $result = $backup->restore(
                (string) $this->argument('tenant_id'),
                (string) $this->argument('snapshot'),
                (bool) $this->option('reconcile'),
            );
        } catch (Throwable $e) {
            $this->error('restore failed: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->line(json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        if (! $result['cutover']) {
            $this->error('restore refused: '.($result['reason'] ?? 'UNKNOWN').' — '.($result['message'] ?? ''));

            return 2;
        }

        return self::SUCCESS;
    }
}
