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
        $hasValidSession = is_string($sessionTenantId)
            && $sessionTenantId !== ''
            && $sessionOwnerId === $ownerId
            && is_int($sessionEpoch)
            && $sessionEpoch >= 0;
        $last = auth()->user()?->last_tenant_id;

        // Honor the verified active session tenant_id; never silently fall
        // back to an arbitrary workspace when last_tenant_id is unusable
        // (ADR-0002 §3, E01-REQ-27).
        $resolved = $entry->resolve(
            $ownerId,
            $hasValidSession ? $sessionTenantId : null,
            is_string($last) ? $last : null,
        );
        $verified = $resolved['tenant'];

        if ($verified === null) {
            if ($request->session()->has('tenant_id')) {
                $request->session()->forget(['tenant_id', 'tenant_owner_id', 'tenant_switch_epoch']);
            }

            if ($resolved['ambiguous']) {
                return response()->view('errors.workspace-fail-closed', [], 409);
            }

            throw new NotFoundHttpException('ไม่พบหน้านี้ในบัญชีนี้');
        }

        if (! $hasValidSession || ! hash_equals($sessionTenantId, $verified->id)) {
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
