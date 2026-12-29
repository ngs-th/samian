<?php

use App\Http\Controllers\Auth\LogoutController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\TenantExportDownloadController;
use App\Http\Controllers\WorkspaceChooserController;
use App\Http\Controllers\WorkspaceSwitchController;
use App\Http\Controllers\WriteRequestController;
use App\Livewire\Auth\Login;
use App\Livewire\Auth\Register;
use App\Livewire\Onboarding\Wizard;
use App\Livewire\Shell\TenantPage;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');

Route::middleware('guest')->group(function (): void {
    Route::livewire('/login', Login::class)->name('login');
    Route::livewire('/register', Register::class)->name('register');
});

Route::post('/logout', LogoutController::class)
    ->middleware('auth')
    ->name('logout');

Route::middleware('auth')->group(function (): void {
    Route::post('/write-requests/check', WriteRequestController::class)->name('write-requests.check');
    Route::post('/write-requests/close', WriteRequestController::class)->name('write-requests.close');
    Route::get('/t/{tenant}/recent-writes', [WriteRequestController::class, 'recent'])->name('tenant.recent-writes');
    Route::get('/choose-workspace', [WorkspaceChooserController::class, 'show'])->name('workspace.choose');
    Route::post('/choose-workspace', [WorkspaceChooserController::class, 'select'])
        ->middleware('reserve.throttle:workspace-switch')
        ->name('workspace.choose.select');
});

Route::middleware('auth')->prefix('t/{tenant}')->group(function (): void {
    Route::post('switch', WorkspaceSwitchController::class)
        ->middleware('reserve.throttle:workspace-switch')
        ->name('tenant.switch');
    Route::livewire('onboarding', Wizard::class)->name('tenant.onboarding');
    Route::livewire('overview', TenantPage::class)->defaults('page', 'overview')->name('tenant.overview');
    Route::livewire('inbox', TenantPage::class)->defaults('page', 'inbox')->name('tenant.inbox');
    Route::livewire('accounts', TenantPage::class)->defaults('page', 'accounts')->name('tenant.accounts');
    Route::livewire('allocations', TenantPage::class)->defaults('page', 'allocations')->name('tenant.allocations');
    Route::livewire('transactions', TenantPage::class)->defaults('page', 'transactions')->name('tenant.transactions');
    Route::livewire('cashflow', TenantPage::class)->defaults('page', 'cashflow')->name('tenant.cashflow');
    Route::livewire('pending', TenantPage::class)->defaults('page', 'pending')->name('tenant.pending');
    Route::livewire('recurring', TenantPage::class)->defaults('page', 'recurring')->name('tenant.recurring');
    Route::livewire('counterparties', TenantPage::class)->defaults('page', 'counterparties')->name('tenant.counterparties');
    Route::livewire('tax', TenantPage::class)->defaults('page', 'tax')->name('tenant.tax');
    Route::livewire('documents', TenantPage::class)->defaults('page', 'documents')->name('tenant.documents');
    Route::livewire('settings', TenantPage::class)->defaults('page', 'settings')->name('tenant.settings');
    Route::get('exports/{reference}/download', TenantExportDownloadController::class)
        ->whereUuid('reference')
        ->name('tenant.exports.download');
});

// Unified anti-enumeration 404 for unknown paths inside the web session
// (E01-REQ-29): rendered with the same view as tenant mismatches so wording
// stays byte-identical and can name the verified active workspace.
Route::fallback(function () {
    return response()->view('errors.404', [], 404);
});
