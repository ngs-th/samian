<?php

namespace App\Domain\Tenant\Support;

use App\Domain\Tenant\Tenant;
use App\Support\Session\SamianSessionHandler;
use App\Support\Session\SessionNotSaved;
use App\Support\Session\StoreOutcome;
use App\Support\Session\StoreUnavailable;
use App\Support\StoreBusy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Atomically activates an owned, server-verified workspace: bumps the
 * session's monotonic tenant_switch_epoch, swaps tenant_id / owner and
 * persists users.last_tenant_id inside one central transaction. Any failure
 * leaves the source workspace active and unchanged. A busy central store, or a
 * session save it refuses, rolls everything back and refuses the switch with a
 * 503 that says the source workspace is still active (E01-REQ-40).
 */
final class WorkspaceActivator
{
    public function activate(Request $request, int $ownerId, Tenant $target): int
    {
        $session = $request->session();
        $central = DB::connection('central');

        $oldTenant = $session->get('tenant_id');
        $oldOwner = $session->get('tenant_owner_id');
        $oldEpoch = $session->get('tenant_switch_epoch');

        // The shared helper: advances a valid epoch, never restarts from 0.
        $epoch = WorkspaceSession::nextEpoch($session);

        // The session handler remembers the row it wrote. A rolled-back switch must put that memory back,
        // or the final save of this request would compare against a row that no longer exists.
        $handler = $session->getHandler();
        $knownBefore = $handler instanceof SamianSessionHandler ? $handler->knownState() : null;

        try {
            $central->transaction(function () use ($central, $session, $ownerId, $target, $epoch): void {
                $central->table('users')
                    ->where('id', $ownerId)
                    ->update(['last_tenant_id' => $target->id]);

                $session->put('tenant_id', $target->id);
                $session->put('tenant_owner_id', $ownerId);
                $session->put('tenant_switch_epoch', $epoch);
                $session->save();
            });
        } catch (Throwable $e) {
            if ($handler instanceof SamianSessionHandler && $knownBefore !== null) {
                $handler->restoreKnownState($knownBefore);
            }

            // Restore exactly what was there. A key that was absent is forgotten,
            // not stored as null: exists() would then read a fresh session as malformed.
            foreach (['tenant_id' => $oldTenant, 'tenant_owner_id' => $oldOwner, 'tenant_switch_epoch' => $oldEpoch] as $key => $value) {
                $value === null ? $session->forget($key) : $session->put($key, $value);
            }

            if ($e instanceof SessionNotSaved || StoreBusy::isBusy($e)) {
                throw new StoreUnavailable(StoreOutcome::SwitchFailed, $e);
            }

            throw $e;
        }

        return $epoch;
    }
}
