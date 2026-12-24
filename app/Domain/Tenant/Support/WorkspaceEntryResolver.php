<?php

namespace App\Domain\Tenant\Support;

use App\Domain\Tenant\Contracts\TenantDatabaseProvisioner;
use App\Domain\Tenant\Contracts\TenantRegistry;
use App\Domain\Tenant\Tenant;
use Throwable;

/**
 * Fail-closed workspace entry for Login and Home (ADR-0002 §3, E01-REQ-28):
 * 1. a verified active session workspace wins;
 * 2. an invalid session workspace never silently falls back to last_tenant_id;
 * 3. otherwise a valid, owned, readable last_tenant_id wins;
 * 4. a single owned workspace is entered directly;
 * 5. with more than one workspace and no valid pointer it never guesses a
 *    workspace: ambiguous = true, no tenant activated, caller routes to W-26.
 *
 * `stale_pointer` is true whenever a non-empty last_tenant_id was present but
 * could not be verified (nonexistent, foreign, exported or unreadable) so W-26
 * can explain why the chooser was opened.
 */
final class WorkspaceEntryResolver
{
    public function __construct(
        private readonly TenantRegistry $registry,
        private readonly TenantDatabaseProvisioner $provisioner,
    ) {}

    /**
     * @return array{tenant: ?Tenant, ambiguous: bool, stale_pointer: bool}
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
                return ['tenant' => null, 'ambiguous' => true, 'stale_pointer' => false];
            }

            $verified = $this->verify($sessionTenantId, $ownerId);

            return $verified !== null
                ? ['tenant' => $verified, 'ambiguous' => false, 'stale_pointer' => false]
                : ['tenant' => null, 'ambiguous' => true, 'stale_pointer' => false];
        }

        $stalePointer = false;

        if (is_string($lastTenantId) && $lastTenantId !== '') {
            $verified = $this->verify($lastTenantId, $ownerId);
            if ($verified !== null) {
                return ['tenant' => $verified, 'ambiguous' => false, 'stale_pointer' => false];
            }

            $stalePointer = true;
        }

        $owned = $this->selectable($ownerId);

        if (count($owned) === 1) {
            return [
                'tenant' => $this->verify($owned[0]->id, $ownerId),
                'ambiguous' => false,
                'stale_pointer' => $stalePointer,
            ];
        }

        return [
            'tenant' => null,
            'ambiguous' => count($owned) > 1,
            'stale_pointer' => $stalePointer,
        ];
    }

    /**
     * Number of owned workspaces the user can pick on W-26. Exported
     * workspaces are removed first (E01-REQ-36), so they never count.
     */
    public function selectableCount(int $ownerId): int
    {
        return count($this->selectable($ownerId));
    }

    /**
     * The verified active workspace bound to this session, or null when the
     * session is missing, malformed, foreign or unreadable. Used by the
     * unified 404 recovery page to name the workspace the user is actually in
     * (E01-REQ-29) and never to fall back to last_tenant_id.
     */
    public function verifiedActiveSession(
        int $ownerId,
        mixed $sessionTenantId,
        mixed $sessionOwnerId,
        mixed $sessionEpoch,
    ): ?Tenant {
        if (! is_string($sessionTenantId) || $sessionTenantId === '') {
            return null;
        }

        return $this->resolve($ownerId, $sessionTenantId, null, $sessionOwnerId, $sessionEpoch)['tenant'];
    }

    /**
     * @return list<Tenant>
     */
    private function selectable(int $ownerId): array
    {
        return array_values(array_filter(
            $this->registry->forOwner($ownerId),
            fn (Tenant $tenant): bool => $tenant->status !== 'exported',
        ));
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
