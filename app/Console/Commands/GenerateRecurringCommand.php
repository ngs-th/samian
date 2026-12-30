<?php

namespace App\Console\Commands;

use App\Domain\Ledger\RecurringBillGenerator;
use App\Domain\Tenant\Contracts\TenantDatabaseProvisioner;
use App\Domain\Tenant\Contracts\TenantRegistry;
use App\Domain\Tenant\Tenant;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Per-tenant recurring payable generation (E02-REQ-09, AD-10, AD-13).
 * Each active tenant database is opened and purged independently through the
 * SQLite/D1 adapter seam; a degraded, suspended or busy tenant is skipped
 * without aborting sibling tenants. Summary logs contain counts only.
 */
final class GenerateRecurringCommand extends Command
{
    protected $signature = 'samian:generate-recurring
        {--year= : Gregorian year (Asia/Bangkok), default current month}
        {--month= : Month 1–12 (Asia/Bangkok), default current month}
        {--tenant= : Limit to one tenant UUID}
        {--dry-run : Preview counts without writing}';

    protected $description = 'Generate monthly recurring payables independently for each active tenant';

    public function handle(
        TenantRegistry $registry,
        TenantDatabaseProvisioner $provisioner,
        RecurringBillGenerator $generator,
    ): int {
        $now = now()->timezone('Asia/Bangkok');
        $year = $this->option('year') !== null ? (int) $this->option('year') : (int) $now->format('Y');
        $month = $this->option('month') !== null ? (int) $this->option('month') : (int) $now->format('n');
        if ($year < 2000 || $year > 2100 || $month < 1 || $month > 12) {
            $this->error('invalid year or month');

            return self::FAILURE;
        }

        $only = $this->option('tenant') !== null ? (string) $this->option('tenant') : null;
        $tenants = $only !== null
            ? array_filter([$registry->find($only)])
            : $this->allTenants($registry);

        if ($only !== null && $tenants === []) {
            $this->error('tenant not found');

            return self::FAILURE;
        }

        $created = 0;
        $skipped = 0;
        $processed = 0;
        $failed = 0;

        foreach ($tenants as $tenant) {
            if ($only === null && (! $tenant->isActive() || $tenant->dbPath === null)) {
                continue;
            }

            try {
                $ownerId = $registry->ownerOf($tenant->id);
                if ($ownerId === null) {
                    $failed++;

                    continue;
                }
                $resolved = $provisioner->resolveFor($tenant, $ownerId);
                $result = $generator->generate($resolved, $year, $month, (bool) $this->option('dry-run'));
                $created += $result['created'];
                $skipped += $result['skipped'];
                $processed++;
            } catch (\Throwable) {
                // Isolate the failure to this tenant; never abort siblings.
                $failed++;
            }
        }

        $this->line(json_encode([
            'year' => $year,
            'month' => $month,
            'dry_run' => (bool) $this->option('dry-run'),
            'processed' => $processed,
            'created' => $created,
            'skipped' => $skipped,
            'failed' => $failed,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return $failed > 0 && $processed === 0 && $tenants !== [] ? self::FAILURE : self::SUCCESS;
    }

    /**
     * @return list<Tenant>
     */
    private function allTenants(TenantRegistry $registry): array
    {
        $rows = DB::connection('central')->table('tenants')
            ->orderBy('id')
            ->get();

        return $rows->map(static fn (object $row): Tenant => new Tenant(
            id: (string) $row->id,
            type: (string) $row->type,
            name: (string) $row->name,
            status: (string) $row->status,
            dbPath: $row->db_path !== null ? (string) $row->db_path : null,
            schemaVersion: $row->schema_version !== null ? (string) $row->schema_version : null,
        ))->all();
    }
}
