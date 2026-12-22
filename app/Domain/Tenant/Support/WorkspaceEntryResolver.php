<?php

namespace App\Domain\Tenant\Support;

use App\Domain\Tenant\Contracts\TenantDatabaseProvisioner;
use App\Domain\Tenant\Contracts\TenantRegistry;
use App\Domain\Tenant\Tenant;
use Throwable;

/**
 * Fail-closed workspace entry for Login and Home (ADR-0002 §3):
 * 1. a verified active session workspace wins;
 * 2. an invalid session workspace never silently falls back to last_tenant_id;
 * 3. otherwise a valid, owned, readable last_tenant_id wins;
 * 4. a single owned workspace is entered directly;
 * 5. with more than one workspace and no valid pointer it never guesses a
 *    workspace: ambiguous = true, no tenant activated (W-26 chooser is E01-S7).
 */
final class WorkspaceEntryResolver
{
    public function __construct(
        private readonly TenantRegistry $registry,
        private readonly TenantDatabaseProvisioner $provisioner,
    ) {}

    /**
     * @return array{tenant: ?Tenant, ambiguous: bool}
     */
    public function resolve(
        int $ownerId,
        ?string $sessionTenantId,
        ?string $lastTenantId,
        mixed $sessionOwnerId = null,
        mixed $sessionEpoch = 0,
    ): array {
        if (is_string($sessionTenantId) && $sessionTenantId !== '') {
            // Any non-empty active session workspace must be complete and
            // valid (owned, epoch set, readable). A malformed or broken
            // active session fails closed immediately and never falls back to
            // last_tenant_id or to a single owned workspace.
            if (! is_int($sessionOwnerId) || $sessionOwnerId !== $ownerId
                || ! is_int($sessionEpoch) || $sessionEpoch < 0) {
                return ['tenant' => null, 'ambiguous' => true];
            }

            $verified = $this->verify($sessionTenantId, $ownerId);

            return $verified !== null
                ? ['tenant' => $verified, 'ambiguous' => false]
                : ['tenant' => null, 'ambiguous' => true];
        }

        if (is_string($lastTenantId) && $lastTenantId !== '') {
            $verified = $this->verify($lastTenantId, $ownerId);
            if ($verified !== null) {
                return ['tenant' => $verified, 'ambiguous' => false];
            }
        }

        $owned = $this->registry->forOwner($ownerId);

        if (count($owned) === 1) {
            return ['tenant' => $this->verify($owned[0]->id, $ownerId), 'ambiguous' => false];
        }

        return ['tenant' => null, 'ambiguous' => count($owned) > 1];
    }

    private function verify(string $tenantId, int $ownerId): ?Tenant
    {
        $tenant = $this->registry->find($tenantId);

        if ($tenant === null || $this->registry->ownerOf($tenant->id) !== $ownerId) {
            return null;
        }

        try {
            $verified = $this->provisioner->resolveFor($tenant, $ownerId);
        } catch (Throwable) {
            return null;
        }

        if ($verified->status === 'exported' || ! hash_equals($verified->id, $tenant->id)) {
            return null;
        }

        return $verified;
    }
}
