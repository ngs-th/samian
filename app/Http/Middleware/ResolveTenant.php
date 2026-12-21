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

        try {
            $tenant = $this->resolve($request, $isLivewire);
        } catch (InvalidTenantState) {
            $this->context->clear();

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

    private function isTenantRoute(Request $request): bool
    {
        return str_starts_with((string) $request->route()?->getName(), 'tenant.');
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
