<?php

namespace App\Livewire\Auth;

use App\Domain\Ledger\Exceptions\LedgerRejectedException;
use App\Domain\Ledger\TenantLedger;
use App\Domain\Tenant\Support\WorkspaceEntryResolver;
use App\Domain\Tenant\Support\WorkspaceSession;
use App\Models\User;
use App\Support\ThrottleReservation;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Support\Timebox;
use Livewire\Component;

final class Login extends Component
{
    /** Same text for known and unknown emails (E01-REQ-35). */
    private const LOCKED_MESSAGE = 'ลองหลายครั้งเกินไป ลองใหม่ภายหลัง';

    private const INVALID_MESSAGE = 'อีเมลหรือรหัสผ่านไม่ถูกต้อง';

    private const CANNOT_OPEN_MESSAGE = 'บัญชีนี้เปิดไม่ได้ในขณะนี้ กรุณาลองใหม่ภายหลัง';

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

        [$emailKey, $ipKey] = $this->throttleKeys();
        $limits = config('samian.login_throttle');
        $decay = (int) $limits['decay_seconds'];

        // Count before the credential check: each attempt takes its slot on both
        // counters first, so parallel requests cannot all reach the check
        // (E01-REQ-35). Known and unknown emails get the same message.
        $emailHits = ThrottleReservation::reserve($emailKey, $decay);
        $ipHits = ThrottleReservation::reserve($ipKey, $decay);

        if ($emailHits > (int) $limits['per_email_and_ip'] || $ipHits > (int) $limits['per_ip']) {
            // Refused before any check, so this attempt is not counted. Give back
            // only the slots this request took: a reserve that could not get its
            // lock returns PHP_INT_MAX and took none.
            if ($emailHits !== PHP_INT_MAX) {
                ThrottleReservation::release($emailKey);
            }

            if ($ipHits !== PHP_INT_MAX) {
                ThrottleReservation::release($ipKey);
            }
            $this->addError('email', self::LOCKED_MESSAGE);

            return;
        }

        if (! $this->credentialsAccepted()) {
            // A failed check keeps both slots, so it counts.
            $this->addError('email', self::INVALID_MESSAGE);

            return;
        }

        // A correct password gives back only the slots this request took. The
        // email counter is shared by case variants (the key is lowercased but
        // the lookup is not), so clearing it would let one account's success
        // reset another account's failures (E01-REQ-35). Failures only count.
        ThrottleReservation::release($emailKey);
        ThrottleReservation::release($ipKey);

        // A malformed stored epoch fails closed and is never reset (E01-REQ-34).
        if (WorkspaceSession::isMalformed(request()->session())) {
            Auth::logout();
            session()->invalidate();
            session()->regenerateToken();
            $this->addError('email', 'ไม่สามารถเข้าสู่ระบบได้ กรุณาลองใหม่อีกครั้ง');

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
                // (E01-REQ-28). Never guess or bind a workspace here. The epoch
                // stays, so later bindings advance it (E01-REQ-34).
                session()->forget(['tenant_id', 'tenant_owner_id']);

                if ($resolved['stale_pointer']) {
                    session()->put('workspace_chooser_callout', 'เปิดบัญชีที่ใช้ล่าสุดไม่ได้ เลือกบัญชีเพื่อไปต่อ');
                }

                $this->redirectRoute('workspace.choose');

                return;
            }

            // Exactly one selectable workspace that cannot be opened: say so,
            // without details (E01-REQ-37). No workspace at all keeps the generic text.
            $message = $entry->selectableCount($ownerId) === 1
                ? self::CANNOT_OPEN_MESSAGE
                : 'ไม่สามารถเข้าสู่ระบบได้ กรุณาลองใหม่อีกครั้ง';

            Auth::logout();
            session()->invalidate();
            session()->regenerateToken();
            $this->addError('email', $message);

            return;
        }

        // A single owned workspace or a valid last_tenant_id enters directly.
        $epoch = WorkspaceSession::nextEpoch(request()->session());
        session()->put('tenant_id', $verified->id);
        session()->put('tenant_owner_id', $ownerId);
        session()->put('tenant_switch_epoch', $epoch);

        try {
            $onboarded = $ledger->isOnboarded($verified);
        } catch (LedgerRejectedException) {
            // Damaged workspace (E01-REQ-37): keep the login when another
            // workspace exists and let W-26 choose; bind nothing here.
            if ($entry->selectableCount($ownerId) > 1) {
                session()->forget(['tenant_id', 'tenant_owner_id']);
                session()->put('workspace_chooser_callout', 'เปิดบัญชีที่ใช้ล่าสุดไม่ได้ เลือกบัญชีเพื่อไปต่อ');

                $this->redirectRoute('workspace.choose');

                return;
            }

            Auth::logout();
            session()->invalidate();
            session()->regenerateToken();
            $this->addError('email', self::CANNOT_OPEN_MESSAGE);

            return;
        }

        $this->redirectRoute($onboarded ? 'tenant.overview' : 'tenant.onboarding', ['tenant' => $verified->id]);
    }

    public function render(): View
    {
        return view('livewire.auth.login')
            ->layout('layouts.auth', ['title' => 'เข้าสู่ระบบ · เสมียน']);
    }

    /**
     * Hashed keys: the normalized email plus IP, and the IP alone. Keys never
     * hold a plain email address.
     *
     * @return array{0: string, 1: string}
     */
    private function throttleKeys(): array
    {
        $email = Str::lower(trim($this->email));
        $ip = (string) request()->ip();

        return [
            'login:email-ip:'.hash('sha256', $email.'|'.$ip),
            'login:ip:'.hash('sha256', $ip),
        ];
    }

    /**
     * Known and unknown emails run inside the same minimum duration, and the
     * unknown branch spends one real password hash check. Otherwise the
     * response time would reveal which emails exist (E01-REQ-35, INV-5).
     */
    private function credentialsAccepted(): bool
    {
        return app(Timebox::class)->call(function (): bool {
            $exists = User::query()->where('email', $this->email)->exists();

            if (! $exists) {
                Hash::check($this->password, $this->timingHash());

                return false;
            }

            return Auth::attempt(['email' => $this->email, 'password' => $this->password]);
        }, (int) config('auth.timebox_duration', 200000));
    }

    /**
     * A hash made with the active hasher and cost, so the unknown branch costs
     * what a real check costs even when BCRYPT_ROUNDS changes. Cached once.
     */
    private function timingHash(): string
    {
        return Cache::rememberForever(
            'login:timing-hash:'.config('hashing.driver').':'.config('hashing.bcrypt.rounds'),
            fn (): string => Hash::make(Str::random(40)),
        );
    }
}
