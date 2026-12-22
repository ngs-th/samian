<?php

namespace App\Domain\Tenant\Contracts;

use App\Domain\Tenant\Tenant;

interface TenantDatabaseProvisioner
{
    /**
     * Provision (or idempotently reuse) an isolated SQLite database and manifest for the tenant.
     */
    public function provision(Tenant $tenant): Tenant;

    /**
     * Fail-closed resolution: verify ownership, file presence, and manifest before opening the tenant database.
     */
    public function resolveFor(Tenant $tenant, int $expectedOwnerId): Tenant;

    /**
     * Remove the unfinished tenant database, manifest and directory owned by a
     * failed provisioning attempt. Never touches anything outside that tenant's
     * own directory.
     */
    public function removeUnfinished(string $tenantId): void;
}
