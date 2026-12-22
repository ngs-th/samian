<?php

namespace App\Providers;

use App\Domain\Backup\TenantBackup;
use App\Domain\Export\TenantExport;
use App\Domain\Ledger\AllocationLedger;
use App\Domain\Ledger\CounterpartyLedger;
use App\Domain\Ledger\LedgerDatabase;
use App\Domain\Ledger\LedgerGate;
use App\Domain\Ledger\LedgerReader;
use App\Domain\Ledger\LedgerWriter;
use App\Domain\Ledger\TenantLedger;
use App\Domain\Tenant\Contracts\TenantDatabaseProvisioner;
use App\Domain\Tenant\Contracts\TenantRegistry;
use App\Domain\Tenant\Support\ElixirTenantRegistry;
use App\Domain\Tenant\Support\ManifestTenantDatabaseProvisioner;
use App\Domain\Tenant\Support\TenantContext;
use App\Domain\Tenant\Support\TenantProvisioning;
use App\Domain\Tenant\Support\WorkspaceActivator;
use App\Domain\Tenant\Support\WorkspaceEntryResolver;
use App\Domain\Tenant\Support\WorkspaceMenu;
use App\Domain\Tenant\Support\WorkspaceSwitchService;
use Illuminate\Auth\Middleware\RedirectIfAuthenticated;
use Illuminate\Http\Request;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(TenantContext::class);
        $this->app->bind(TenantRegistry::class, ElixirTenantRegistry::class);
        $this->app->bind(TenantDatabaseProvisioner::class, ManifestTenantDatabaseProvisioner::class);
        $this->app->bind(TenantProvisioning::class);
        $this->app->bind(WorkspaceActivator::class);
        $this->app->bind(WorkspaceEntryResolver::class);
        $this->app->bind(WorkspaceMenu::class);
        $this->app->bind(WorkspaceSwitchService::class);
        $this->app->bind(LedgerDatabase::class);
        $this->app->bind(TenantLedger::class);
        $this->app->bind(AllocationLedger::class);
        $this->app->bind(CounterpartyLedger::class);
        $this->app->bind(LedgerGate::class);
        $this->app->bind(LedgerReader::class);
        $this->app->bind(LedgerWriter::class);
        $this->app->bind(TenantExport::class, fn (): TenantExport => new TenantExport(TenantExport::defaultRoot()));
        $this->app->bind(TenantBackup::class, fn ($app): TenantBackup => new TenantBackup($app->make(TenantRegistry::class), $app->make(TenantDatabaseProvisioner::class), $app->make(TenantContext::class), $app->make(LedgerDatabase::class), TenantBackup::defaultRoot()));
    }

    public function boot(): void
    {
        RedirectIfAuthenticated::redirectUsing(function (): string {
            $sessionTenant = session('tenant_id');
            $ownerId = (int) auth()->id();

            return is_string($sessionTenant) && Str::isUuid($sessionTenant) && $ownerId > 0
                ? route('tenant.overview', ['tenant' => $sessionTenant])
                : route('login');
        });

        $this->stampSnapshotEpoch();
    }

    /**
     * Bind every Livewire snapshot to the session's (owner, tenant,
     * tenant_switch_epoch) in signed memo data so a stale tab can never
     * pass the checksum-protected epoch check on a later request.
     */
    private function stampSnapshotEpoch(): void
    {
        Livewire::listen('dehydrate', function ($component, $context): void {
            if (! app()->bound('request')) {
                return;
            }

            $request = request();

            if (! $request instanceof Request || ! $request->hasSession()) {
                return;
            }

            $epoch = $request->session()->get('tenant_switch_epoch', 0);
            $tenantId = $request->session()->get('tenant_id');

            $context->addMemo('tenant_switch_epoch', is_int($epoch) && $epoch >= 0 ? $epoch : 0);
            $context->addMemo('tenant_id', is_string($tenantId) ? $tenantId : '');
        });
    }
}
