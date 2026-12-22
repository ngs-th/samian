<?php

namespace App\Http\Middleware;

use App\Domain\Tenant\Contracts\TenantDatabaseProvisioner;
use App\Domain\Tenant\Contracts\TenantRegistry;
use App\Domain\Tenant\Exceptions\InvalidTenantState;
use App\Domain\Tenant\Support\TenantContext;
use App\Domain\Tenant\Tenant;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Resolves and re-verifies the active tenant on every tenant request
 * (page loads, Livewire updates, and lazy loads). The URL tenant UUID must
 * equal the session tenant AND belong to the signed-in owner in the central
 * registry before the tenant database may be opened. Any mismatch fails
 * closed as a generic 404.
 *
 * E01-REQ-27 stale-tab lock: every Livewire update snapshot carries signed
 * memo entries (tenant_switch_epoch, tenant_id). If they no longer match the
 * live session (including after A -> B -> A, where the epoch increased) the
 * request is rejected with HTTP 409 + X-Workspace-Stale: 1 and zero component
 * code or database writes run, so the client can show the stale-tab modal
 * distinct from a generic URL 404.
 */
final class ResolveTenant
{
    public function __construct(
        private readonly TenantRegistry $registry,
        private readonly TenantDatabaseProvisioner $provisioner,
        private readonly TenantContext $context,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $this->context->clear();

        if (! auth()->check()) {
            return $next($request);
        }

        $isLivewire = $request->hasHeader('X-Livewire');

        if (! $isLivewire && ! $this->isTenantRoute($request)) {
            return $next($request);
        }

        if ($isLivewire && ! $this->epochMatchesSession($request)) {
            $this->context->clear();

            return $this->staleResponse();
        }

        try {
            $tenant = $this->resolve($request, $isLivewire);
        } catch (InvalidTenantState) {
            $this->context->clear();

            if (! $isLivewire && $request->isMethod('POST') && $this->isStaleOwnerWrite($request)) {
                $oldTenant = $this->registry->find((string) $request->route()?->originalParameter('tenant'));
                $request->session()->flash('workspace_stale', true);
                $request->session()->flash('workspace_stale_write', true);
                $request->session()->flash('workspace_stale_old_label', $oldTenant?->badgeLabel() ?? '');

                return redirect()->to(route('home'));
            }

            throw new NotFoundHttpException(message: 'ไม่พบหน้านี้ในบัญชีนี้');
        }

        $this->context->set($tenant);
        $request->attributes->set('tenant', $tenant);
        $request->attributes->set('tenant_id', $tenant->id);

        try {
            return $next($request);
        } finally {
            $this->context->clear();
        }
    }

    private function staleResponse(): Response
    {
        return response()->json([
            'stale' => true,
            'message' => 'แท็บนี้ใช้บันทึกต่อไม่ได้',
        ], 409, ['X-Workspace-Stale' => '1']);
    }

    private function epochMatchesSession(Request $request): bool
    {
        $components = $request->input('components');

        if (! is_array($components) || $components === []) {
            return true;
        }

        $sessionEpoch = $request->session()->get('tenant_switch_epoch', 0);
        $sessionEpoch = is_int($sessionEpoch) && $sessionEpoch >= 0 ? $sessionEpoch : 0;
        $sessionTenant = $request->session()->get('tenant_id');
        $sessionOwner = $request->session()->get('tenant_owner_id');
        $ownerId = (int) auth()->id();

        if (! is_string($sessionTenant) || $sessionTenant === '' || ! is_int($sessionOwner) || $sessionOwner !== $ownerId) {
            return false;
        }

        foreach ($components as $component) {
            if (! is_array($component) || ! is_string($component['snapshot'] ?? null)) {
                return false;
            }

            $snapshot = json_decode($component['snapshot'], true);
            $memo = is_array($snapshot) ? ($snapshot['memo'] ?? null) : null;

            if (! is_array($memo)) {
                return false;
            }

            $epoch = $memo['tenant_switch_epoch'] ?? null;
            $tenantId = $memo['tenant_id'] ?? null;

            if (! is_int($epoch) || $epoch !== $sessionEpoch) {
                return false;
            }

            if (! is_string($tenantId) || ! hash_equals($sessionTenant, $tenantId)) {
                return false;
            }
        }

        return true;
    }

    private function isTenantRoute(Request $request): bool
    {
        return str_starts_with((string) $request->route()?->getName(), 'tenant.');
    }

    private function isStaleOwnerWrite(Request $request): bool
    {
        $urlTenant = $request->route()?->originalParameter('tenant');
        $ownerId = $request->session()->get('tenant_owner_id');

        if (! is_string($urlTenant) || ! Str::isUuid($urlTenant) || ! is_int($ownerId) || $ownerId !== (int) auth()->id()) {
            return false;
        }

        $activeTenant = $request->session()->get('tenant_id');
        if (! is_string($activeTenant) || $activeTenant === '' || hash_equals($activeTenant, $urlTenant)) {
            return false;
        }

        return $this->registry->ownerOf($urlTenant) === $ownerId;
    }

    private function resolve(Request $request, bool $isLivewire): Tenant
    {
        $urlTenant = $request->route()?->originalParameter('tenant');

        if ($isLivewire && ! is_string($urlTenant)) {
            $urlTenant = $this->tenantIdFromSnapshot($request);
        }

        if (! is_string($urlTenant) || ! Str::isUuid($urlTenant)) {
            throw new InvalidTenantState('TENANT_ROUTE_MISSING');
        }

        $sessionTenantId = $request->session()->get('tenant_id');
        if (! is_string($sessionTenantId) || ! hash_equals($sessionTenantId, $urlTenant)) {
            throw new InvalidTenantState('TENANT_SESSION_MISMATCH');
        }

        $ownerId = $request->session()->get('tenant_owner_id');
        if (! is_int($ownerId) || $ownerId !== (int) auth()->id()) {
            throw new InvalidTenantState('TENANT_OWNER_MISMATCH');
        }

        $tenant = $this->registry->find($urlTenant);
        if (! $tenant || $this->registry->ownerOf($tenant->id) !== $ownerId) {
            throw new InvalidTenantState('TENANT_OWNER_MISMATCH');
        }

        $verified = $this->provisioner->resolveFor($tenant, $ownerId);

        if (! hash_equals($verified->id, $urlTenant)) {
            throw new InvalidTenantState('TENANT_ROUTE_MISMATCH');
        }

        return $verified;
    }

    /**
     * Livewire update calls arrive at the Livewire endpoint, so the tenant
     * UUID is taken from the remembered page path. The checksum is verified
     * later by Livewire; even a forged path can only point at the tenant
     * already bound to this session and owned by the signed-in user.
     */
    private function tenantIdFromSnapshot(Request $request): ?string
    {
        $snapshot = json_decode((string) $request->input('components.0.snapshot'), true);
        $path = is_array($snapshot) ? ($snapshot['memo']['path'] ?? null) : null;

        if (! is_string($path)) {
            return null;
        }

        $pattern = '#^/?t/([0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})/[a-z]+$#i';

        return preg_match($pattern, $path, $matches) ? $matches[1] : null;
    }
}
