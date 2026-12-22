<?php

namespace App\Livewire\Concerns;

use App\Domain\Tenant\Support\TenantContext;
use App\Domain\Tenant\Support\WorkspaceSession;
use App\Domain\Tenant\Tenant;
use Livewire\Attributes\Locked;

/**
 * Binds every mutating Livewire component instance to the (owner, tenant,
 * tenant_switch_epoch) it was mounted in. ResolveTenant already refuses a
 * stale snapshot with HTTP 409 before hydrate runs; hydrateStaleGuard()
 * double-checks the live session here as well.
 */
trait StaleGuard
{
    #[Locked]
    public string $bound_tenant_id = '';

    #[Locked]
    public int $bound_epoch = -1;

    #[Locked]
    public int $bound_owner_id = 0;

    public function mountStaleGuard(): void
    {
        $tenant = app(TenantContext::class)->current();

        $this->bound_tenant_id = $tenant instanceof Tenant ? $tenant->id : '';
        $this->bound_owner_id = (int) auth()->id();
        $this->bound_epoch = WorkspaceSession::epoch();
    }

    public function hydrateStaleGuard(): void
    {
        $tenant = app(TenantContext::class)->current();

        if (! $tenant instanceof Tenant
            || ! hash_equals($tenant->id, $this->bound_tenant_id)
            || $this->bound_owner_id !== (int) auth()->id()
            || $this->bound_epoch !== WorkspaceSession::epoch()) {
            abort(409, 'แท็บนี้ใช้บันทึกต่อไม่ได้');
        }
    }
}
