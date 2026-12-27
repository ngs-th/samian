<?php

namespace App\Domain\Tenant\Support;

use App\Domain\Tenant\Contracts\TenantDatabaseProvisioner;
use App\Domain\Tenant\Contracts\TenantRegistry;
use App\Domain\Tenant\Exceptions\InvalidTenantState;
use App\Domain\Tenant\Tenant;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Cache;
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
    private const LOCK_SECONDS = 15;

    private const LOCK_WAIT_SECONDS = 12;

    public function __construct(
        private readonly TenantRegistry $registry,
        private readonly TenantDatabaseProvisioner $provisioner,
    ) {}

    public function provisionOwner(string $type, string $name, int $ownerId): Tenant
    {
        if (! in_array($type, Tenant::TYPES, true)) {
            throw new InvalidTenantState('INVALID_TENANT_TYPE');
        }

        $lock = Cache::lock('tenant-provision:'.$ownerId.':'.$type, self::LOCK_SECONDS);

        try {
            return $lock->block(self::LOCK_WAIT_SECONDS, fn (): Tenant => $this->provisionLocked($type, $name, $ownerId));
        } catch (LockTimeoutException) {
            throw new InvalidTenantState('TENANT_PROVISION_BUSY');
        }
    }

    private function provisionLocked(string $type, string $name, int $ownerId): Tenant
    {
        $existing = $this->registry->findByOwnerAndType($ownerId, $type);

        if ($existing !== null) {
            return $this->recoverLocked($existing, $ownerId);
        }

        try {
            $tenant = $this->registry->create($type, $name, $ownerId);
        } catch (UniqueConstraintViolationException) {
            $winner = $this->registry->findByOwnerAndType($ownerId, $type);
            if ($winner === null) {
                throw new InvalidTenantState('TENANT_CREATE_FAILED');
            }

            return $this->recoverLocked($winner, $ownerId);
        }

        try {
            return $this->provisioner->provision($tenant);
        } catch (Throwable $e) {
            $this->cleanup($tenant);

            throw $e;
        }
    }

    /**
     * A row that was never fully provisioned (db_path null) is left over from
     * a crashed or interrupted create; finish the single workspace behind the
     * same (owner_id, type) lock. A row that was already provisioned stays
     * fail-closed when its files are missing — never recreate them.
     *
     * Every caller (provisionOwner, recover, switch) runs behind the same
     * per-(owner_id, type) cache lock and re-reads the registry row inside
     * the lock so provisioning and switching are strictly serialized.
     */
    public function recover(Tenant $existing, int $ownerId): Tenant
    {
        $lock = Cache::lock('tenant-provision:'.$ownerId.':'.$existing->type, self::LOCK_SECONDS);

        try {
            return $lock->block(self::LOCK_WAIT_SECONDS, fn (): Tenant => $this->recoverLocked($existing, $ownerId));
        } catch (LockTimeoutException) {
            throw new InvalidTenantState('TENANT_PROVISION_BUSY');
        }
    }

    /**
     * Removes a workspace row whose provisioning never finished, under the same
     * lock as provisioning. A provisioned row is left alone.
     */
    public function discardUnfinished(Tenant $unfinished, int $ownerId): void
    {
        $lock = Cache::lock('tenant-provision:'.$ownerId.':'.$unfinished->type, self::LOCK_SECONDS);

        try {
            $lock->block(self::LOCK_WAIT_SECONDS, function () use ($unfinished, $ownerId): void {
                $fresh = $this->registry->find($unfinished->id);

                if ($fresh !== null && $fresh->dbPath === null && $this->registry->ownerOf($fresh->id) === $ownerId) {
                    $this->cleanup($fresh);
                }
            });
        } catch (LockTimeoutException) {
            throw new InvalidTenantState('TENANT_PROVISION_BUSY');
        }
    }

    private function recoverLocked(Tenant $existing, int $ownerId): Tenant
    {
        $fresh = $this->registry->find($existing->id);

        if ($fresh === null) {
            throw new InvalidTenantState('TENANT_NOT_FOUND');
        }

        if ($fresh->dbPath === null) {
            try {
                return $this->provisioner->provision($fresh);
            } catch (Throwable $e) {
                $this->cleanup($fresh);

                throw $e;
            }
        }

        return $this->provisioner->resolveFor($fresh, $ownerId);
    }

    private function cleanup(Tenant $tenant): void
    {
        try {
            $this->provisioner->removeUnfinished($tenant->id);
        } finally {
            $this->registry->delete($tenant->id);
        }
    }
}
