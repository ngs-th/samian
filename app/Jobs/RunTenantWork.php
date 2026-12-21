<?php

namespace App\Jobs;

use App\Domain\Ledger\LedgerDatabase;
use App\Domain\Tenant\Contracts\TenantDatabaseProvisioner;
use App\Domain\Tenant\Contracts\TenantRegistry;
use App\Domain\Tenant\Exceptions\InvalidTenantState;
use App\Domain\Tenant\Support\TenantContext;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Queue-side tenant work (AD-10): the tenant and owner are re-verified against
 * the registry and manifest before the tenant database is opened through an
 * on-demand LedgerDatabase connection, and that connection is always purged
 * when the job ends.
 */
final class RunTenantWork implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(
        public readonly string $tenantId,
        public readonly int $ownerId,
    ) {}

    public function handle(
        TenantRegistry $registry,
        TenantDatabaseProvisioner $provisioner,
        TenantContext $context,
        LedgerDatabase $ledger,
    ): void {
        try {
            $tenant = $registry->find($this->tenantId);
            if (! $tenant || $registry->ownerOf($tenant->id) !== $this->ownerId) {
                throw new InvalidTenantState('TENANT_OWNER_MISMATCH');
            }

            $verified = $provisioner->resolveFor($tenant, $this->ownerId);
            $context->set($verified);

            if ($verified->dbPath === null) {
                throw new InvalidTenantState('TENANT_DATABASE_MISSING');
            }

            $metaTenantId = $ledger->connection($verified->dbPath)
                ->table('tenant_meta')
                ->where('id', 1)
                ->value('tenant_id');

            if ($metaTenantId !== $verified->id) {
                throw new InvalidTenantState('TENANT_METADATA_MISMATCH');
            }
        } finally {
            $ledger->purge();
            $context->clear();
        }
    }
}
