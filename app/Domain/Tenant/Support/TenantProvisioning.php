<?php

namespace App\Domain\Tenant\Support;

use App\Domain\Tenant\Contracts\TenantDatabaseProvisioner;
use App\Domain\Tenant\Contracts\TenantRegistry;
use App\Domain\Tenant\Exceptions\InvalidTenantState;
use App\Domain\Tenant\Tenant;
use Illuminate\Database\UniqueConstraintViolationException;
use Throwable;

/**
 * One owner may hold at most one personal and one company workspace
 * (ADR-0002, E01-REQ-25). Lookup and creation are keyed by (owner_id, type):
 * re-running for the same owner+type verifies and returns the single existing
 * workspace, never overwrites it, and concurrent creation resolves to the
 * same row instead of duplicating.
 */
final class TenantProvisioning
{
    public function __construct(
        private readonly TenantRegistry $registry,
        private readonly TenantDatabaseProvisioner $provisioner,
    ) {}

    public function provisionOwner(string $type, string $name, int $ownerId): Tenant
    {
        if (! in_array($type, Tenant::TYPES, true)) {
            throw new InvalidTenantState('INVALID_TENANT_TYPE');
        }

        $existing = $this->registry->findByOwnerAndType($ownerId, $type);
        if ($existing !== null) {
            return $this->provisioner->resolveFor($existing, $ownerId);
        }

        try {
            $tenant = $this->registry->create($type, $name, $ownerId);
        } catch (UniqueConstraintViolationException) {
            $winner = $this->registry->findByOwnerAndType($ownerId, $type);
            if ($winner === null) {
                throw new InvalidTenantState('TENANT_CREATE_FAILED');
            }

            return $this->provisioner->resolveFor($winner, $ownerId);
        }

        try {
            return $this->provisioner->provision($tenant);
        } catch (Throwable $e) {
            $this->registry->delete($tenant->id);

            throw $e;
        }
    }
}
