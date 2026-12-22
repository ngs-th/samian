<?php

use App\Http\Controllers\Auth\LogoutController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\TenantExportDownloadController;
use App\Http\Controllers\WorkspaceSwitchController;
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

Route::middleware('auth')->prefix('t/{tenant}')->group(function (): void {
    Route::post('switch', WorkspaceSwitchController::class)->name('tenant.switch');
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
