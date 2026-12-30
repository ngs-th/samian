<?php

namespace App\Http\Controllers;

use App\Domain\Ledger\Exceptions\LedgerRejectedException;
use App\Domain\Ledger\TenantLedger;
use App\Domain\Tenant\Support\WorkspaceEntryResolver;
use App\Domain\Tenant\Support\WorkspaceSession;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class HomeController extends Controller
{
    public function __invoke(Request $request, WorkspaceEntryResolver $entry, TenantLedger $ledger): Response
    {
        if (! auth()->check()) {
            return redirect()->route('login');
        }

        $session = $request->session();
        $ownerId = (int) auth()->id();
        $sessionTenantId = $session->get('tenant_id');
        $sessionOwnerId = $session->get('tenant_owner_id');
        $sessionEpoch = $session->get('tenant_switch_epoch');
        $last = auth()->user()?->last_tenant_id;

        // A malformed stored epoch fails closed. It is never reset to 0, so an
        // old tab cannot be accepted again (E01-REQ-34).
        if (WorkspaceSession::isMalformed($session)) {
            return response()->view('errors.workspace-fail-closed', ['brokenSession' => true], 409);
        }

        // The resolver validates the active session itself (tenant, owner
        // metadata and epoch). A malformed or broken session fails closed and
        // never silently falls back to last_tenant_id (ADR-0002 §3).
        $resolved = $entry->resolve(
            $ownerId,
            is_string($sessionTenantId) ? $sessionTenantId : null,
            is_string($last) ? $last : null,
            $sessionOwnerId,
            $sessionEpoch,
        );
        $verified = $resolved['tenant'];

        if ($verified === null) {
            // Fail-closed recovery drops only the binding. The epoch stays, so
            // the next binding advances it and stale tabs remain rejected.
            $session->forget(['tenant_id', 'tenant_owner_id']);

            if (is_string($sessionTenantId) && $sessionTenantId !== '') {
                // Malformed or unreadable active session: fail closed, never
                // route on to another workspace or the chooser.
                return response()->view('errors.workspace-fail-closed', [], 409);
            }

            // The only selectable workspace cannot be opened. W-26 would offer
            // nothing usable, so keep the fail-closed page until it opens again
            // (E01-REQ-37). Two or more workspaces still go to W-26.
            if ($entry->selectableCount($ownerId) === 1) {
                return response()->view('errors.workspace-fail-closed', [], 409);
            }

            // Authenticated with no active session and no directly usable
            // workspace: W-26 chooses explicitly (E01-REQ-28), explaining when
            // the last pointer could not be opened.
            if ($resolved['stale_pointer']) {
                $session->put('workspace_chooser_callout', 'เปิดบัญชีที่ใช้ล่าสุดไม่ได้ เลือกบัญชีเพื่อไปต่อ');
            }

            return redirect()->route('workspace.choose');
        }

        $sessionValid = is_string($sessionTenantId)
            && hash_equals($sessionTenantId, $verified->id)
            && $sessionOwnerId === $ownerId
            && is_int($sessionEpoch)
            && $sessionEpoch >= 0;

        if (! $sessionValid) {
            // Advance the monotonic epoch on every new binding (E01-REQ-34).
            $epoch = WorkspaceSession::nextEpoch($session);

            $session->put('tenant_id', $verified->id);
            $session->put('tenant_owner_id', $ownerId);
            $session->put('tenant_switch_epoch', $epoch);
        }

        try {
            $onboarded = $ledger->isOnboarded($verified);
        } catch (LedgerRejectedException) {
            // Damaged workspace (E01-REQ-37): bind nothing. With another
            // workspace the user picks on W-26; with none, refuse without a 500.
            $session->forget(['tenant_id', 'tenant_owner_id']);

            if ($entry->selectableCount($ownerId) > 1) {
                $session->put('workspace_chooser_callout', 'เปิดบัญชีที่ใช้ล่าสุดไม่ได้ เลือกบัญชีเพื่อไปต่อ');

                return redirect()->route('workspace.choose');
            }

            return response()->view('errors.workspace-fail-closed', [], 409);
        }

        $params = ['tenant' => $verified->id];

        if ($session->pull('workspace_stale') === true) {
            $params['stale'] = 1;
            if ($session->pull('workspace_stale_write') === true) {
                $params['stale_write'] = 1;
            }
        }

        return redirect()->route($onboarded ? 'tenant.overview' : 'tenant.onboarding', $params);
    }
}
