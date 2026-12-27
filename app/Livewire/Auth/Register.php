<?php

namespace App\Livewire\Auth;

use App\Domain\Tenant\Contracts\TenantRegistry;
use App\Domain\Tenant\Support\TenantProvisioning;
use App\Domain\Tenant\Support\WorkspaceSession;
use App\Domain\Tenant\Tenant;
use App\Models\User;
use App\Support\CredentialThrottle;
use App\Support\Session\StoreOutcome;
use App\Support\Session\StoreUnavailable;
use App\Support\StoreBusy;
use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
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

    /** Same text for a taken email and for a wrong password on an unfinished account. */
    private const TAKEN_MESSAGE = 'อีเมลนี้ถูกใช้งานแล้ว';

    private const FAILED_MESSAGE = 'สร้างบัญชีไม่สำเร็จ กรุณาลองใหม่อีกครั้ง';

    /** Longer than any one registration, so a live request never loses its turn. */
    private const LOCK_SECONDS = 60;

    private const LOCK_WAIT_SECONDS = 12;

    public function register(TenantProvisioning $provisioning, TenantRegistry $registry): void
    {
        if (Auth::check()) {
            $this->redirectRoute('home');

            return;
        }

        $this->email = User::normalizeEmail($this->email);

        $this->validate([
            'tenant_name' => ['required', 'string', 'max:80'],
            'tenant_type' => ['required', Rule::in(['personal', 'company'])],
            'email' => ['required', 'email', 'max:255', function (string $attribute, mixed $value, Closure $fail) use ($registry): void {
                $user = User::query()->where('email', $value)->first();

                // A user with a Subaccount is never changed by this form (E01-REQ-49).
                if ($user !== null && $this->hasSubaccount($registry, (int) $user->id)) {
                    $fail(self::TAKEN_MESSAGE);
                }
            }],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ], [
            'tenant_name.required' => 'กรุณากรอกชื่อบัญชี',
            'tenant_name.max' => 'ชื่อบัญชีต้องไม่เกิน 80 ตัวอักษร',
            'tenant_type.required' => 'กรุณาเลือกประเภทบัญชี',
            'tenant_type.in' => 'ประเภทบัญชีไม่ถูกต้อง',
            'email.required' => 'กรุณากรอกอีเมล',
            'email.email' => 'รูปแบบอีเมลไม่ถูกต้อง',
            'password.required' => 'กรุณากรอกรหัสผ่าน',
            'password.min' => 'รหัสผ่านต้องมีอย่างน้อย 8 ตัวอักษร',
            'password.confirmed' => 'รหัสผ่านยืนยันไม่ตรงกัน',
        ]);

        // One registration per email at a time: a second request must not build a workspace for a user
        // that this one is about to remove, or a second one beside it. The file store does not use the
        // central store, so a stall cannot leave this lock held.
        $lock = Cache::store('file')->lock('register:'.hash('sha256', $this->email), self::LOCK_SECONDS);

        try {
            $lock->block(self::LOCK_WAIT_SECONDS, function () use ($provisioning, $registry): void {
                $this->registerInTurn($provisioning, $registry);
            });
        } catch (LockTimeoutException $e) {
            throw new StoreUnavailable(StoreOutcome::NotDone, $e);
        }
    }

    private function registerInTurn(TenantProvisioning $provisioning, TenantRegistry $registry): void
    {
        $name = trim($this->tenant_name);
        $existing = User::query()->where('email', $this->email)->first();

        if ($existing !== null) {
            // Checked again here: the request before this one may have just finished the workspace.
            if ($this->hasSubaccount($registry, (int) $existing->id)) {
                $this->addError('email', self::TAKEN_MESSAGE);

                return;
            }

            $this->finishRegistration($existing, $name, $provisioning, $registry);

            return;
        }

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

            $this->addError('email', self::TAKEN_MESSAGE);

            return;
        }

        try {
            $tenant = $provisioning->provisionOwner($this->tenant_type, $name, (int) $user->id);
        } catch (Throwable $e) {
            // Leave no user behind (E01-REQ-49). A user that cannot be removed is kept, and this form
            // finishes the work when it is sent again with the same email and password.
            $removed = $this->removeUserWithoutSubaccount((int) $user->id);

            if (StoreBusy::isBusy($e)) {
                throw new StoreUnavailable($removed ? StoreOutcome::NotDone : StoreOutcome::Incomplete, $e);
            }

            $this->addError('tenant_name', $removed ? self::FAILED_MESSAGE : StoreOutcome::Incomplete->message());

            return;
        }

        $this->signIn($user, $tenant);
    }

    /**
     * Finishes a registration that left a user without a usable Subaccount. The
     * password check uses the login limits, so this form is not a way around
     * them (E01-REQ-49).
     */
    private function finishRegistration(User $user, string $name, TenantProvisioning $provisioning, TenantRegistry $registry): void
    {
        $busy = false;
        $slots = CredentialThrottle::take($this->email, (string) request()->ip(), $busy);

        if ($slots === null) {
            if ($busy) {
                throw new StoreUnavailable(StoreOutcome::NotDone);
            }

            $this->addError('email', 'ลองหลายครั้งเกินไป ลองใหม่ภายหลัง');

            return;
        }

        if (! Hash::check($this->password, $user->password)) {
            // A failed check keeps both slots, so it counts.
            $this->addError('email', self::TAKEN_MESSAGE);

            return;
        }

        CredentialThrottle::giveBack($slots);

        try {
            // A row without files holds nothing. It would keep the name typed the first time, or stay
            // beside the new workspace and never open.
            foreach ($registry->forOwner((int) $user->id) as $unfinished) {
                $provisioning->discardUnfinished($unfinished, (int) $user->id);
            }

            $tenant = $provisioning->provisionOwner($this->tenant_type, $name, (int) $user->id);
        } catch (Throwable $e) {
            if (StoreBusy::isBusy($e)) {
                throw new StoreUnavailable(StoreOutcome::Incomplete, $e);
            }

            report($e);
            $this->addError('tenant_name', StoreOutcome::Incomplete->message());

            return;
        }

        $user->name = $name;
        $this->signIn($user, $tenant);
    }

    private function signIn(User $user, Tenant $tenant): void
    {
        // The account and workspace rows now exist, so a session that is not saved must not read as "nothing done".
        request()->attributes->set(StoreOutcome::ACCOUNT_CREATED, true);

        try {
            $user->forceFill(['last_tenant_id' => $tenant->id])->save();
        } catch (Throwable $e) {
            // Only a shortcut for the next login: one workspace opens without it.
            if (! StoreBusy::isBusy($e)) {
                throw $e;
            }

            report($e);
        }

        Auth::login($user);
        session()->put('tenant_id', $tenant->id);
        session()->put('tenant_owner_id', (int) $user->id);
        // The first epoch of a new session never reuses an earlier value (E01-REQ-34).
        session()->put('tenant_switch_epoch', WorkspaceSession::nextEpoch(request()->session()));

        $this->redirectRoute('tenant.onboarding', ['tenant' => $tenant->id]);
    }

    /** A provisioned workspace, even a damaged or exported one, is a Subaccount. A row without files is not. */
    private function hasSubaccount(TenantRegistry $registry, int $userId): bool
    {
        foreach ($registry->forOwner($userId) as $tenant) {
            if ($tenant->dbPath !== null) {
                return true;
            }
        }

        return false;
    }

    /**
     * Removes the just created user, with one retry on a busy store. One
     * statement, so a user who has any Subaccount row is never removed.
     */
    private function removeUserWithoutSubaccount(int $userId): bool
    {
        for ($attempt = 1; $attempt <= 2; $attempt++) {
            try {
                return User::query()
                    ->whereKey($userId)
                    ->whereNotExists(fn ($query) => $query->from('tenants')->whereColumn('tenants.owner_id', 'users.id'))
                    ->delete() === 1;
            } catch (Throwable $e) {
                if (! StoreBusy::isBusy($e)) {
                    throw $e;
                }

                usleep(200_000);
            }
        }

        return false;
    }

    public function render(): View
    {
        return view('livewire.auth.register')
            ->layout('layouts.auth', ['title' => 'สมัครใช้งาน · เสมียน']);
    }
}
