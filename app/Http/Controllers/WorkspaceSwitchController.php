<?php

namespace App\Http\Controllers;

use App\Domain\Ledger\TenantLedger;
use App\Domain\Tenant\Contracts\TenantDatabaseProvisioner;
use App\Domain\Tenant\Exceptions\WorkspaceSwitchFailed;
use App\Domain\Tenant\Exceptions\WorkspaceTargetNotFound;
use App\Domain\Tenant\Support\TenantContext;
use App\Domain\Tenant\Support\WorkspaceSwitchService;
use App\Domain\Tenant\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * POST /t/{tenant}/switch (ADR-0002, E01-REQ-27). Tenant in the URL is the
 * current source workspace verified by ResolveTenant; target UUID is checked
 * server-side for ownership/status/DB readiness. GET requests never reach
 * this controller (route is POST-only). Foreign or unknown target UUIDs return
 * the generic 404 without leaking existence; a broken/unready owned target
 * keeps the source session intact and redirects back with an error callout.
 */
final class WorkspaceSwitchController extends Controller
{
    public function __invoke(
        Request $request,
        WorkspaceSwitchService $switcher,
        TenantDatabaseProvisioner $provisioner,
    ): RedirectResponse {
        $source = app(TenantContext::class)->current();

        if (! $source instanceof Tenant) {
            throw new NotFoundHttpException(message: 'ไม่พบหน้านี้ในบัญชีนี้');
        }

        $ownerId = (int) auth()->id();
        // Arrays or other non-string input never reach a string cast (E01-REQ-36).
        $raw = $request->input('target');
        $targetId = is_string($raw) ? trim($raw) : '';

        try {
            $result = $switcher->switchTo($request, $ownerId, $targetId);
        } catch (WorkspaceTargetNotFound) {
            throw new NotFoundHttpException(message: 'ไม่พบหน้านี้ในบัญชีนี้');
        } catch (WorkspaceSwitchFailed) {
            $request->session()->flash('workspace_switch_error', 'สลับบัญชีไม่สำเร็จ คุณยังอยู่ใน '.$source->badgeLabel());
            $request->session()->flash('workspace_switch_retry_target', $targetId);

            return redirect()->to($this->sourceHome($source, $ownerId, $provisioner));
        }

        $target = $result['tenant'];
        $route = $result['onboarded'] ? 'tenant.overview' : 'tenant.onboarding';
        $params = ['tenant' => $target->id, 'switched' => 1];

        if (! $result['onboarded']) {
            $params['step'] = 2;
        }

        return redirect()->to(route($route, $params));
    }

    private function sourceHome(Tenant $source, int $ownerId, TenantDatabaseProvisioner $provisioner): string
    {
        $tenant = $source;
        $onboarded = true;

        try {
            $tenant = $provisioner->resolveFor($source, $ownerId);
            $onboarded = app(TenantLedger::class)->isOnboarded($tenant);
        } catch (\Throwable) {
        }

        return route($onboarded ? 'tenant.overview' : 'tenant.onboarding', ['tenant' => $tenant->id]);
    }
}
