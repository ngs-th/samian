<?php

namespace App\Domain\Tenant\Support;

use App\Domain\Tenant\Contracts\TenantDatabaseProvisioner;
use App\Domain\Tenant\Contracts\TenantRegistry;
use App\Domain\Tenant\Tenant;
use Throwable;

/**
 * One owner has exactly one tenant workspace. Re-running this operation for
 * the same owner verifies and returns that workspace without creating a new
 * owner or tenant, and never overwrites a broken one.
 */
final class TenantProvisioning
{
    public function __construct(
        private readonly TenantRegistry $registry,
        private readonly TenantDatabaseProvisioner $provisioner,
    ) {}

    public function provisionOwner(string $type, string $name, int $ownerId): Tenant
    {
        $existing = $this->registry->forOwner($ownerId);

        if ($existing !== []) {
            return $this->provisioner->resolveFor($existing[0], $ownerId);
        }

        $tenant = $this->registry->create($type, $name, $ownerId);

        try {
            return $this->provisioner->provision($tenant);
        } catch (Throwable $e) {
            $this->registry->delete($tenant->id);

            throw $e;
        }
    }
}
