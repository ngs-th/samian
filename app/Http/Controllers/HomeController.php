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
        $tenant = $registry->forOwner($ownerId)[0] ?? null;

        if (! $tenant) {
            throw new NotFoundHttpException('ไม่พบหน้านี้ในบัญชีนี้');
        }

        try {
            $verified = $provisioner->resolveFor($tenant, $ownerId);
        } catch (InvalidTenantState) {
            throw new NotFoundHttpException('ไม่พบหน้านี้ในบัญชีนี้');
        }

        $sessionTenantId = $request->session()->get('tenant_id');

        if ($sessionTenantId === null) {
            $request->session()->put('tenant_id', $verified->id);
            $request->session()->put('tenant_owner_id', $ownerId);
        } elseif (! hash_equals($verified->id, (string) $sessionTenantId)) {
            throw new NotFoundHttpException('ไม่พบหน้านี้ในบัญชีนี้');
        }

        try {
            $onboarded = $ledger->isOnboarded($verified);
        } catch (LedgerRejectedException) {
            throw new NotFoundHttpException('ไม่พบหน้านี้ในบัญชีนี้');
        }

        return redirect()->route($onboarded ? 'tenant.overview' : 'tenant.onboarding', ['tenant' => $verified->id]);
    }
}
