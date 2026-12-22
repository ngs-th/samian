<?php

namespace App\Livewire\Auth;

use App\Domain\Ledger\Exceptions\LedgerRejectedException;
use App\Domain\Ledger\TenantLedger;
use App\Domain\Tenant\Contracts\TenantDatabaseProvisioner;
use App\Domain\Tenant\Contracts\TenantRegistry;
use App\Domain\Tenant\Exceptions\InvalidTenantState;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

final class Login extends Component
{
    public string $email = '';

    public string $password = '';

    public function login(TenantRegistry $registry, TenantDatabaseProvisioner $provisioner, TenantLedger $ledger): void
    {
        if (Auth::check()) {
            $this->redirectRoute('home');

            return;
        }

        $this->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ], [
            'email.required' => 'กรุณากรอกอีเมล',
            'email.email' => 'รูปแบบอีเมลไม่ถูกต้อง',
            'password.required' => 'กรุณากรอกรหัสผ่าน',
        ]);

        if (! Auth::attempt(['email' => $this->email, 'password' => $this->password])) {
            $this->addError('email', 'อีเมลหรือรหัสผ่านไม่ถูกต้อง');

            return;
        }

        $user = Auth::user();
        $ownerId = (int) $user->id;
        $last = $user->last_tenant_id;
        $tenant = is_string($last) && $last !== '' ? $registry->find($last) : null;

        if ($tenant !== null && $registry->ownerOf($tenant->id) !== $ownerId) {
            $tenant = null;
        }

        $tenant ??= $registry->forOwner($ownerId)[0] ?? null;

        try {
            if (! $tenant) {
                throw new InvalidTenantState('TENANT_NOT_FOUND');
            }

            $verified = $provisioner->resolveFor($tenant, (int) $user->id);
        } catch (InvalidTenantState) {
            Auth::logout();
            session()->invalidate();
            session()->regenerateToken();
            $this->addError('email', 'ไม่สามารถเข้าสู่ระบบได้ กรุณาลองใหม่อีกครั้ง');

            return;
        }

        session()->put('tenant_id', $verified->id);
        session()->put('tenant_owner_id', $ownerId);
        session()->put('tenant_switch_epoch', 0);

        try {
            $onboarded = $ledger->isOnboarded($verified);
        } catch (LedgerRejectedException) {
            Auth::logout();
            session()->invalidate();
            session()->regenerateToken();
            $this->addError('email', 'ไม่สามารถเข้าสู่ระบบได้ กรุณาลองใหม่อีกครั้ง');

            return;
        }

        $this->redirectRoute($onboarded ? 'tenant.overview' : 'tenant.onboarding', ['tenant' => $verified->id]);
    }

    public function render(): View
    {
        return view('livewire.auth.login')
            ->layout('layouts.auth', ['title' => 'เข้าสู่ระบบ · เสมียน']);
    }
}
