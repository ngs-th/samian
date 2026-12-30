<?php

namespace App\Http\Middleware;

use App\Domain\Tenant\Contracts\TenantDatabaseProvisioner;
use App\Domain\Tenant\Contracts\TenantRegistry;
use App\Domain\Tenant\Exceptions\InvalidTenantState;
use App\Domain\Tenant\Support\TenantContext;
use App\Domain\Tenant\Support\WorkspaceSession;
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

            return $this->staleResponse($request);
        }

        try {
            $tenant = $this->resolve($request, $isLivewire);
        } catch (InvalidTenantState $e) {
            $this->context->clear();

            // Switch clicked from a stale tab: the tab's URL names an old
            // workspace, but the session has already moved to another owned
            // workspace. Run the switch against the active session workspace
            // so the user lands on the destination without a stale-tab modal.
            if (! $isLivewire && $request->isMethod('POST') && $this->isSwitchRoute($request) && $this->isStaleOwnerWrite($request)) {
                $activeTenant = $this->registry->find((string) $request->session()->get('tenant_id'));

                if ($activeTenant !== null) {
                    try {
                        $tenant = $this->provisioner->resolveFor($activeTenant, (int) auth()->id());
                    } catch (InvalidTenantState) {
                        throw new NotFoundHttpException('ไม่พบหน้านี้ในบัญชีนี้');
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
            }

            // A read/prepare round-trip (search, filter, open modal) from an
            // authenticated owner's stale tab is not a failed write: reject it
            // as a stale-tab conflict without the "not saved yet" sentence,
            // and never record a stale write.
            if ($isLivewire && ! $this->isWriteRequest($request) && $this->isStaleOwnerContext($request)) {
                return $this->staleResponse($request);
            }

            throw new NotFoundHttpException('ไม่พบหน้านี้ในบัญชีนี้');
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

    private function staleResponse(Request $request): Response
    {
        $isWrite = $this->isWriteRequest($request);

        return response()->json([
            'stale' => true,
            'write' => $isWrite,
            'message' => 'แท็บนี้ใช้บันทึกต่อไม่ได้',
        ], 409, ['X-Workspace-Stale' => '1']);
    }

    private function epochMatchesSession(Request $request): bool
    {
        $components = $request->input('components');

        if (! is_array($components) || $components === []) {
            return true;
        }

        // No valid epoch fails closed. It is never read as 0, so a stored memo
        // cannot match a damaged session (E01-REQ-34).
        $sessionEpoch = $request->session()->get('tenant_switch_epoch');

        if (! is_int($sessionEpoch) || $sessionEpoch < 0) {
            return false;
        }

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

    private function isSwitchRoute(Request $request): bool
    {
        return $request->route()?->getName() === 'tenant.switch';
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

    /**
     * True when the request comes from a tab whose signed snapshot still
     * targets a workspace owned by the signed-in owner while the live session
     * has moved to another workspace.
     */
    private function isStaleOwnerContext(Request $request): bool
    {
        $ownerId = $request->session()->get('tenant_owner_id');
        $activeTenant = $request->session()->get('tenant_id');

        if (! is_int($ownerId) || $ownerId !== (int) auth()->id()
            || ! is_string($activeTenant) || $activeTenant === '') {
            return false;
        }

        $snapshotTenant = $this->tenantIdFromSnapshot($request);
        if (! is_string($snapshotTenant) || ! Str::isUuid($snapshotTenant)) {
            return false;
        }

        return $this->registry->ownerOf($snapshotTenant) === $ownerId;
    }

    private function isWriteRequest(Request $request): bool
    {
        $components = $request->input('components');

        if (! is_array($components)) {
            return false;
        }

        foreach ($components as $component) {
            $calls = is_array($component) ? ($component['calls'] ?? []) : [];
            if (! is_array($calls)) {
                continue;
            }

            foreach ($calls as $call) {
                $method = is_array($call) ? (string) ($call['method'] ?? '') : '';
                if (in_array($method, ['$set', '$commit', '$refresh', '$toggle', '$dispatch'], true)) {
                    continue;
                }

                if ($this->isReadAction($method)) {
                    continue;
                }

                return true;
            }
        }

        return false;
    }

    private function isReadAction(string $method): bool
    {
        if (preg_match('/^(updated|clearFilters|goToPage|closeDetail|clear|open[A-Z])/', $method) === 1) {
            return true;
        }

        // __lazyLoad only fills in content already on the page (E01-S9 TEA P2).
        // Keep in step with the read list in resources/js/app.js.
        return in_array($method, ['recordAgain', 'closeMoneyForm', 'updatedQ', 'updatedFrom', 'updatedTo', 'updatedAccountId', 'updatedType', '__lazyLoad'], true);
    }

    private function resolve(Request $request, bool $isLivewire): Tenant
    {
        // A malformed stored epoch must not be read as 0 (E01-REQ-34).
        if (WorkspaceSession::isMalformed($request->session())) {
            throw new InvalidTenantState('TENANT_EPOCH_INVALID');
        }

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
