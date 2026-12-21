<?php

namespace App\Console\Commands;

use App\Domain\Backup\TenantBackup;
use Illuminate\Console\Command;
use Throwable;

final class TenantBackupCommand extends Command
{
    protected $signature = 'tenant:backup {tenant_id : Tenant UUID}';

    protected $description = 'Capture an isolated SQLite Backup API snapshot of one tenant';

    public function handle(TenantBackup $backup): int
    {
        try {
            $meta = $backup->snapshot((string) $this->argument('tenant_id'));
        } catch (Throwable $e) {
            $this->error('backup failed: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->line(json_encode([
            'ok' => true,
            'snapshot_id' => $meta['snapshot_id'],
            'tenant_id' => $meta['tenant_id'],
            'schema_version' => $meta['schema_version'],
            'counts' => $meta['counts'],
            'tax_sums' => $meta['tax_sums'],
            'db_sha256' => $meta['db_sha256'],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return self::SUCCESS;
    }
}
