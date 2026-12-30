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
use App\Domain\Ledger\RecurringBillGenerator;
use App\Domain\Ledger\RecurringScheduleLedger;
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
use App\Http\Middleware\SamianStartSession;
use App\Support\Session\SamianSessionHandler;
use Illuminate\Auth\Middleware\RedirectIfAuthenticated;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Http\Request;
use Illuminate\Session\SessionManager;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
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
        $this->app->bind(RecurringScheduleLedger::class);
        $this->app->bind(RecurringBillGenerator::class);
        $this->app->bind(LedgerGate::class);
        $this->app->bind(LedgerReader::class);
        $this->app->bind(LedgerWriter::class);
        $this->app->bind(TenantExport::class, fn (): TenantExport => new TenantExport(TenantExport::defaultRoot()));
        $this->app->bind(TenantBackup::class, fn ($app): TenantBackup => new TenantBackup($app->make(TenantRegistry::class), $app->make(TenantDatabaseProvisioner::class), $app->make(TenantContext::class), $app->make(LedgerDatabase::class), TenantBackup::defaultRoot()));

        // Same wiring as the framework's StartSession binding, for the replacement in bootstrap/app.php.
        $this->app->singleton(SamianStartSession::class, fn ($app): SamianStartSession => new SamianStartSession(
            $app->make(SessionManager::class),
            fn () => $app->make(CacheFactory::class),
        ));
    }

    public function boot(): void
    {
        RedirectIfAuthenticated::redirectUsing(function (): string {
            return route('home');
        });

        $this->stampSnapshotEpoch();
        $this->configureRateLimits();
        $this->configureGuardedSessions();
    }

    /**
     * The database session driver writes through SamianSessionHandler, which
     * refuses a write that would overwrite a newer row (E01-REQ-48). The
     * manager wraps the handler in the same store, cookie, and encryption
     * settings as the framework's driver. Same connection and table.
     */
    private function configureGuardedSessions(): void
    {
        $this->app['session']->extend('database', fn ($app): SamianSessionHandler => new SamianSessionHandler(
            $app['db']->connection(config('session.connection')),
            config('session.table'),
            config('session.lifetime'),
            $app,
        ));
    }

    /**
     * One per-user budget shared by both workspace switch endpoints
     * (E01-REQ-35). Throttled requests return 429 before any session change.
     */
    private function configureRateLimits(): void
    {
        RateLimiter::for('workspace-switch', function (Request $request): Limit {
            $identity = $request->user()?->getAuthIdentifier();

            // perSecond($maxAttempts, $decaySeconds): 30 attempts per 60-second window.
            return Limit::perSecond(
                (int) config('samian.workspace_switch_throttle.per_user'),
                (int) config('samian.workspace_switch_throttle.decay_seconds'),
            )
                ->by('workspace-switch:'.($identity !== null ? (string) $identity : (string) $request->ip()));
        });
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

            $epoch = $request->session()->get('tenant_switch_epoch');
            $tenantId = $request->session()->get('tenant_id');

            // -1 marks a session with no valid epoch. ResolveTenant rejects it, so it never matches (E01-REQ-34).
            $context->addMemo('tenant_switch_epoch', is_int($epoch) && $epoch >= 0 ? $epoch : -1);
            $context->addMemo('tenant_id', is_string($tenantId) ? $tenantId : '');
        });
    }
}
