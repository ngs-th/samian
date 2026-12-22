<?php

namespace App\Livewire\Auth;

use App\Domain\Ledger\Exceptions\LedgerRejectedException;
use App\Domain\Ledger\TenantLedger;
use App\Domain\Tenant\Support\WorkspaceEntryResolver;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

final class Login extends Component
{
    public string $email = '';

    public string $password = '';

    public function login(WorkspaceEntryResolver $entry, TenantLedger $ledger): void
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

        $resolved = $entry->resolve($ownerId, null, is_string($last) ? $last : null);
        $verified = $resolved['tenant'];

        if ($verified === null) {
            if ($resolved['ambiguous']) {
                // Two or more owned workspaces without a usable last pointer:
                // keep the fresh login and let W-26 choose explicitly
                // (E01-REQ-28). Never guess or bind a workspace here.
                session()->forget(['tenant_id', 'tenant_owner_id', 'tenant_switch_epoch']);

                if ($resolved['stale_pointer']) {
                    session()->put('workspace_chooser_callout', 'เปิดบัญชีที่ใช้ล่าสุดไม่ได้ เลือกบัญชีเพื่อไปต่อ');
                }

                $this->redirectRoute('workspace.choose');

                return;
            }

            Auth::logout();
            session()->invalidate();
            session()->regenerateToken();
            $this->addError('email', 'ไม่สามารถเข้าสู่ระบบได้ กรุณาลองใหม่อีกครั้ง');

            return;
        }

        // A single owned workspace or a valid last_tenant_id enters directly.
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
