<?php

namespace App\Http\Controllers;

use App\Domain\Ledger\Exceptions\LedgerRejectedException;
use App\Domain\Ledger\TenantLedger;
use App\Domain\Tenant\Support\WorkspaceEntryResolver;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class HomeController extends Controller
{
    public function __invoke(Request $request, WorkspaceEntryResolver $entry, TenantLedger $ledger): Response
    {
        if (! auth()->check()) {
            return redirect()->route('login');
        }

        $ownerId = (int) auth()->id();
        $sessionTenantId = $request->session()->get('tenant_id');
        $sessionOwnerId = $request->session()->get('tenant_owner_id');
        $sessionEpoch = $request->session()->get('tenant_switch_epoch');
        $last = auth()->user()?->last_tenant_id;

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
            $hadSession = $request->session()->has('tenant_id')
                || $request->session()->has('tenant_owner_id')
                || $request->session()->has('tenant_switch_epoch');

            if ($hadSession) {
                $request->session()->forget(['tenant_id', 'tenant_owner_id', 'tenant_switch_epoch']);
            }

            if (is_string($sessionTenantId) && $sessionTenantId !== '') {
                // Malformed or unreadable active session: fail closed, never
                // route on to another workspace or the chooser.
                return response()->view('errors.workspace-fail-closed', [], 409);
            }

            // Authenticated with no active session and no directly usable
            // workspace: W-26 chooses explicitly (E01-REQ-28), explaining when
            // the last pointer could not be opened.
            if ($resolved['stale_pointer']) {
                $request->session()->put('workspace_chooser_callout', 'เปิดบัญชีที่ใช้ล่าสุดไม่ได้ เลือกบัญชีเพื่อไปต่อ');
            }

            return redirect()->route('workspace.choose');
        }

        $sessionValid = is_string($sessionTenantId)
            && hash_equals($sessionTenantId, $verified->id)
            && $sessionOwnerId === $ownerId
            && is_int($sessionEpoch)
            && $sessionEpoch >= 0;

        if (! $sessionValid) {
            $request->session()->put('tenant_id', $verified->id);
            $request->session()->put('tenant_owner_id', $ownerId);
            $request->session()->put('tenant_switch_epoch', 0);
        }

        try {
            $onboarded = $ledger->isOnboarded($verified);
        } catch (LedgerRejectedException) {
            throw new NotFoundHttpException('ไม่พบหน้านี้ในบัญชีนี้');
        }

        $params = ['tenant' => $verified->id];

        if ($request->session()->pull('workspace_stale') === true) {
            $params['stale'] = 1;
            if ($request->session()->pull('workspace_stale_write') === true) {
                $params['stale_write'] = 1;
            }
        }

        return redirect()->route($onboarded ? 'tenant.overview' : 'tenant.onboarding', $params);
    }
}
