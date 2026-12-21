<?php

namespace App\Http\Middleware;

use App\Domain\Tenant\Support\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Authenticated routes may only continue when a verified TenantContext bound
 * to the current session exists. Never falls back to a shared database.
 */
final class EnsureTenantBound
{
    public function __construct(private readonly TenantContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! auth()->check()) {
            return $next($request);
        }

        $route = $request->route();
        $isTenantRoute = $route !== null && str_starts_with((string) $route->getName(), 'tenant.');

        if (! $isTenantRoute) {
            return $next($request);
        }

        $tenant = $this->context->current();

        if (! $tenant || $tenant->id === '') {
            throw new NotFoundHttpException(message: 'ไม่พบหน้านี้ในบัญชีนี้');
        }

        if (! hash_equals((string) $request->session()->get('tenant_id'), $tenant->id)) {
            throw new NotFoundHttpException(message: 'ไม่พบหน้านี้ในบัญชีนี้');
        }

        return $next($request);
    }
}
