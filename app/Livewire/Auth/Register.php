<?php

namespace App\Livewire\Auth;

use App\Domain\Tenant\Support\TenantProvisioning;
use App\Domain\Tenant\Support\WorkspaceSession;
use App\Models\User;
use App\Support\Session\StoreOutcome;
use App\Support\Session\StoreUnavailable;
use App\Support\StoreBusy;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Throwable;

final class Register extends Component
{
    public string $tenant_name = '';

    public string $tenant_type = 'personal';

    public string $email = '';

    public string $password = '';

    public string $password_confirmation = '';

    public function register(TenantProvisioning $provisioning): void
    {
        if (Auth::check()) {
            $this->redirectRoute('home');

            return;
        }

        $this->validate([
            'tenant_name' => ['required', 'string', 'max:80'],
            'tenant_type' => ['required', Rule::in(['personal', 'company'])],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ], [
            'tenant_name.required' => 'กรุณากรอกชื่อบัญชี',
            'tenant_name.max' => 'ชื่อบัญชีต้องไม่เกิน 80 ตัวอักษร',
            'tenant_type.required' => 'กรุณาเลือกประเภทบัญชี',
            'tenant_type.in' => 'ประเภทบัญชีไม่ถูกต้อง',
            'email.required' => 'กรุณากรอกอีเมล',
            'email.email' => 'รูปแบบอีเมลไม่ถูกต้อง',
            'email.unique' => 'อีเมลนี้ถูกใช้งานแล้ว',
            'password.required' => 'กรุณากรอกรหัสผ่าน',
            'password.min' => 'รหัสผ่านต้องมีอย่างน้อย 8 ตัวอักษร',
            'password.confirmed' => 'รหัสผ่านยืนยันไม่ตรงกัน',
        ]);

        $name = trim($this->tenant_name);

        try {
            $user = User::create([
                'name' => $name,
                'email' => $this->email,
                'password' => $this->password,
            ]);
        } catch (Throwable $e) {
            // A busy store is not a taken email: the insert did not run, so nothing was created.
            if (StoreBusy::isBusy($e)) {
                throw new StoreUnavailable(StoreOutcome::NotDone, $e);
            }

            $this->addError('email', 'อีเมลนี้ถูกใช้งานแล้ว');

            return;
        }

        try {
            $tenant = $provisioning->provisionOwner($this->tenant_type, $name, (int) $user->id);
        } catch (Throwable $e) {
            // The account row exists, so the outcome is unknown and the row is kept for the user to check.
            if (StoreBusy::isBusy($e)) {
                throw new StoreUnavailable(StoreOutcome::Unknown, $e);
            }

            $user->delete();
            $this->addError('tenant_name', 'สร้างบัญชีไม่สำเร็จ กรุณาลองใหม่อีกครั้ง');

            return;
        }

        // The account and workspace rows now exist, so a session that is not saved must not read as "not logged in".
        request()->attributes->set(StoreOutcome::ACCOUNT_CREATED, true);

        $user->forceFill(['last_tenant_id' => $tenant->id])->save();

        Auth::login($user);
        session()->put('tenant_id', $tenant->id);
        session()->put('tenant_owner_id', (int) $user->id);
        // The first epoch of a new session never reuses an earlier value (E01-REQ-34).
        session()->put('tenant_switch_epoch', WorkspaceSession::nextEpoch(request()->session()));

        $this->redirectRoute('tenant.onboarding', ['tenant' => $tenant->id]);
    }

    public function render(): View
    {
        return view('livewire.auth.register')
            ->layout('layouts.auth', ['title' => 'สมัครใช้งาน · เสมียน']);
    }
}
