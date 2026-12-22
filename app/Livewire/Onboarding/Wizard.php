<?php

namespace App\Livewire\Onboarding;

use App\Domain\Ledger\Exceptions\LedgerRejectedException;
use App\Domain\Ledger\TenantLedger;
use App\Domain\Tenant\Contracts\TenantRegistry;
use App\Domain\Tenant\Support\TenantContext;
use App\Domain\Tenant\Tenant;
use App\Livewire\Concerns\ShellLayoutData;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * F1 / W-01 three-step first-run onboarding under /t/{tenant}/onboarding.
 * Step 1 shows the registered account type as locked (never changeable) and
 * lets the owner confirm the account name; step 2 creates the first real
 * account; step 3 is optional (MCP / mobile) and skippable.
 */
final class Wizard extends Component
{
    use ShellLayoutData;

    #[Locked]
    public int $step = 1;

    #[Locked]
    public string $account_type = 'personal';

    public string $tenant_name = '';

    public string $account_name = '';

    public string $account_type_choice = 'bank';

    public string $opening_balance = '';

    public string $credit_limit = '';

    public function mount(TenantLedger $ledger): void
    {
        $tenant = $ledger->tenant();

        if ($tenant->readOnly()) {
            $this->redirectRoute('tenant.overview', ['tenant' => $tenant->id]);

            return;
        }

        try {
            if ($ledger->isOnboarded()) {
                $this->redirectRoute('tenant.overview', ['tenant' => $tenant->id]);

                return;
            }
        } catch (LedgerRejectedException) {
            abort(404, 'ไม่พบหน้านี้ในบัญชีนี้');
        }

        $this->account_type = $tenant->type;
        $this->tenant_name = $tenant->name;
        $this->account_name = '';

        // A freshly provisioned workspace already knows its type and name, so
        // W-25 lands directly on step 2 of 3 (ADR-0002, ux §7).
        if ((int) request()->query('step', 1) === 2 && ! $tenant->isSuspended()) {
            $this->step = 2;
        }
    }

    public function nextFromType(TenantLedger $ledger, TenantRegistry $registry): void
    {
        $this->resetErrorBag();

        try {
            $tenant = $ledger->tenant();
        } catch (LedgerRejectedException $e) {
            $this->addError('tenant_name', $e->getMessage());

            return;
        }

        $name = trim(preg_replace('/\s+/u', ' ', $this->tenant_name) ?? '');

        if ($name === '') {
            $this->addError('tenant_name', 'กรุณากรอกชื่อบัญชี');

            return;
        }

        if (mb_strlen($name) > 80) {
            $this->addError('tenant_name', 'ชื่อบัญชีต้องไม่เกิน 80 ตัวอักษร');

            return;
        }

        if ($tenant->readOnly()) {
            $this->addError('tenant_name', 'บัญชีนี้อยู่ในโหมดอ่านอย่างเดียว แก้ไขไม่ได้');

            return;
        }

        if ($name !== $tenant->name) {
            $registry->rename($tenant->id, $name);
            $this->tenant_name = $name;
        }

        $this->step = 2;
    }

    public function backToType(): void
    {
        $this->resetErrorBag();
        $this->step = 1;
    }

    public function completeFirstAccount(TenantLedger $ledger): void
    {
        $this->resetErrorBag();

        try {
            $ledger->completeOnboarding(
                $this->account_name,
                $this->account_type_choice,
                $this->opening_balance,
                $this->account_type_choice === 'credit_card' ? $this->credit_limit : null,
            );
        } catch (LedgerRejectedException $e) {
            $this->addError($this->errorField($e->reason), $e->getMessage());

            return;
        }

        $this->step = 3;
    }

    public function finish(TenantLedger $ledger): void
    {
        $this->redirectRoute('tenant.overview', ['tenant' => $ledger->tenant()->id]);
    }

    private function errorField(string $reason): string
    {
        return match ($reason) {
            'ACCOUNT_NAME_REQUIRED', 'ACCOUNT_NAME_TOO_LONG', 'ACCOUNT_NAME_DUPLICATE' => 'account_name',
            'CARD_LIMIT_INVALID', 'CARD_LIMIT_EXCEEDED' => 'credit_limit',
            'ACCOUNT_TYPE_INVALID' => 'account_type_choice',
            default => 'opening_balance',
        };
    }

    public function render(): View
    {
        $tenant = app(TenantContext::class)->current();

        if (! $tenant instanceof Tenant) {
            abort(404, 'ไม่พบหน้านี้ในบัญชีนี้');
        }

        return view('livewire.onboarding.wizard', [
            'tenant' => $tenant,
        ])->layout('layouts.app', array_merge([
            'title' => $tenant->titlePrefix().' ตั้งต้นบัญชี · เสมียน',
            'tenant' => $tenant,
            'currentPage' => 'onboarding',
        ], $this->shellLayoutData($tenant)));
    }
}
