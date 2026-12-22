<?php

namespace App\Http\Controllers;

use App\Domain\Ledger\Exceptions\LedgerRejectedException;
use App\Domain\Ledger\TenantLedger;
use App\Domain\Tenant\Contracts\TenantDatabaseProvisioner;
use App\Domain\Tenant\Contracts\TenantRegistry;
use App\Domain\Tenant\Exceptions\InvalidTenantState;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class HomeController extends Controller
{
    public function __invoke(Request $request, TenantRegistry $registry, TenantDatabaseProvisioner $provisioner, TenantLedger $ledger): RedirectResponse
    {
        if (! auth()->check()) {
            return redirect()->route('login');
        }

        $ownerId = (int) auth()->id();
        $sessionTenantId = $request->session()->get('tenant_id');
        $tenant = null;

        // Honor the verified active session tenant_id instead of blindly
        // picking the owner's first tenant row (ADR-0002, E01-REQ-27).
        if (is_string($sessionTenantId) && $sessionTenantId !== '') {
            $tenant = $registry->find($sessionTenantId);

            if ($tenant === null || $registry->ownerOf($tenant->id) !== $ownerId) {
                throw new NotFoundHttpException('ไม่พบหน้านี้ในบัญชีนี้');
            }
        } else {
            $last = auth()->user()?->last_tenant_id;
            $tenant = is_string($last) && $last !== '' ? $registry->find($last) : null;

            if ($tenant !== null && $registry->ownerOf($tenant->id) !== $ownerId) {
                $tenant = null;
            }

            $tenant ??= $registry->forOwner($ownerId)[0] ?? null;

            if (! $tenant) {
                throw new NotFoundHttpException('ไม่พบหน้านี้ในบัญชีนี้');
            }

            $request->session()->put('tenant_id', $tenant->id);
            $request->session()->put('tenant_owner_id', $ownerId);
            $request->session()->put('tenant_switch_epoch', 0);
        }

        try {
            $verified = $provisioner->resolveFor($tenant, $ownerId);
        } catch (InvalidTenantState) {
            throw new NotFoundHttpException('ไม่พบหน้านี้ในบัญชีนี้');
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
