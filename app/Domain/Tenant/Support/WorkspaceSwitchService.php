<?php

namespace App\Domain\Tenant\Support;

use App\Domain\Ledger\Exceptions\LedgerRejectedException;
use App\Domain\Ledger\TenantLedger;
use App\Domain\Tenant\Contracts\TenantDatabaseProvisioner;
use App\Domain\Tenant\Contracts\TenantRegistry;
use App\Domain\Tenant\Exceptions\WorkspaceSwitchFailed;
use App\Domain\Tenant\Exceptions\WorkspaceTargetNotFound;
use App\Domain\Tenant\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Throwable;

/**
 * Server-side switch validation for POST /t/{tenant}/switch and switch-into
 * after W-25 provisioning. Target UUID must exist, belong to the signed-in
 * owner, be viewable (active / read_only / suspended) and have a ready DB;
 * any failure throws WorkspaceSwitchFailed and never touches the session.
 */
final class WorkspaceSwitchService
{
    public function __construct(
        private readonly TenantRegistry $registry,
        private readonly TenantDatabaseProvisioner $provisioner,
        private readonly TenantLedger $ledger,
        private readonly WorkspaceActivator $activator,
        private readonly TenantProvisioning $provisioning,
    ) {}

    /**
     * @return array{tenant: Tenant, onboarded: bool}
     */
    public function switchTo(Request $request, int $ownerId, string $targetId): array
    {
        // Only a UUID string can name a workspace (E01-REQ-36). Anything else
        // is treated as unknown, so no malformed input reaches the registry.
        if (! Str::isUuid($targetId)) {
            throw new WorkspaceTargetNotFound;
        }

        // A malformed stored epoch fails closed; it must never be reset.
        if (WorkspaceSession::isMalformed($request->session())) {
            throw new WorkspaceSwitchFailed;
        }

        $target = $this->registry->find($targetId);

        if ($target === null || $this->registry->ownerOf($target->id) !== $ownerId) {
            throw new WorkspaceTargetNotFound;
        }

        try {
            // A registry row still being provisioned (db_path null) waits on
            // the per-(owner,type) lock instead of failing with
            // TENANT_DATABASE_MISSING; an already-provisioned workspace whose
            // files vanished stays fail-closed inside resolveFor().
            $verified = $target->dbPath === null && $target->status !== 'exported'
                ? $this->provisioning->recover($target, $ownerId)
                : $this->provisioner->resolveFor($target, $ownerId);
        } catch (Throwable) {
            throw new WorkspaceSwitchFailed;
        }

        if ($verified->status === 'exported' || ! hash_equals($verified->id, $target->id)) {
            throw new WorkspaceSwitchFailed;
        }

        try {
            $onboarded = $this->ledger->isOnboarded($verified);
        } catch (LedgerRejectedException) {
            throw new WorkspaceSwitchFailed;
        }

        $this->activator->activate($request, $ownerId, $verified);

        return ['tenant' => $verified, 'onboarded' => $onboarded];
    }
}
