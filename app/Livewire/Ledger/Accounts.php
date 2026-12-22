<?php

namespace App\Livewire\Ledger;

use App\Domain\Ledger\BalancePolicy;
use App\Domain\Ledger\Exceptions\LedgerRejectedException;
use App\Domain\Ledger\FinancialAccount;
use App\Domain\Ledger\Satang;
use App\Domain\Ledger\TenantLedger;
use App\Domain\Tenant\Support\TenantContext;
use App\Livewire\Concerns\StaleGuard;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * W-02 /t/{tenant}/accounts — real accounts (cash / bank / credit_card).
 * Create, rename and close run through Gate echo confirmation modals that
 * name the tenant before any write (DESIGN §7.1, E01-REQ-08).
 */
final class Accounts extends Component
{
    use StaleGuard;

    public string $name = '';

    public string $type = 'bank';

    public string $opening_balance = '';

    public string $opening_date = '';

    public string $credit_limit = '';

    public ?int $editingId = null;

    public string $editing_name = '';

    public ?int $closingId = null;

    public function openCreate(): void
    {
        $this->resetErrorBag();
        $this->resetValidation();
        $this->name = '';
        $this->type = 'bank';
        $this->opening_balance = '';
        $this->credit_limit = '';
        $this->opening_date = now()->toDateString();
        $this->dispatch('modal-show', name: 'account-create');
    }

    public function submitCreate(TenantLedger $ledger): void
    {
        $this->resetErrorBag();
        $this->resetValidation();

        try {
            $account = $ledger->createAccount(
                $this->name,
                $this->type,
                $this->opening_balance,
                $this->type === 'credit_card' ? $this->credit_limit : null,
                $this->opening_date !== '' ? $this->opening_date : null,
            );
        } catch (LedgerRejectedException $e) {
            $this->addError($this->createErrorField($e->reason), $e->getMessage());

            return;
        }

        $this->dispatch('modal-close', name: 'account-create');
        $this->name = '';
        $this->opening_balance = '';
        $this->credit_limit = '';
        $this->opening_date = '';
        $this->toast('เพิ่มบัญชี '.$account->name.' แล้ว', 'บันทึกเข้าบัญชี '.$ledger->tenant()->badgeLabel());
    }

    public function openEdit(int $accountId, TenantLedger $ledger): void
    {
        $this->resetErrorBag();
        $this->resetValidation();

        $account = $this->find($ledger->accounts(), $accountId);
        if (! $account || $account->isClosed()) {
            return;
        }

        $this->editingId = $accountId;
        $this->editing_name = $account->name;
        $this->dispatch('modal-show', name: 'account-rename');
    }

    public function submitRename(TenantLedger $ledger): void
    {
        $this->resetErrorBag();
        $this->resetValidation();

        if ($this->editingId === null) {
            return;
        }

        try {
            $account = $ledger->renameAccount($this->editingId, $this->editing_name);
        } catch (LedgerRejectedException $e) {
            $this->addError('editing_name', $e->getMessage());

            return;
        }

        $this->dispatch('modal-close', name: 'account-rename');
        $this->editingId = null;
        $this->editing_name = '';
        $this->toast('เปลี่ยนชื่อเป็น '.$account->name.' แล้ว', 'บันทึกเข้าบัญชี '.$ledger->tenant()->badgeLabel());
    }

    public function openClose(int $accountId): void
    {
        $this->resetErrorBag();
        $this->resetValidation();
        $this->closingId = $accountId;
        $this->dispatch('modal-show', name: 'account-close');
    }

    public function submitClose(TenantLedger $ledger): void
    {
        $this->resetErrorBag();
        $this->resetValidation();

        if ($this->closingId === null) {
            return;
        }

        try {
            $account = $ledger->closeAccount($this->closingId);
        } catch (LedgerRejectedException $e) {
            $this->addError('close', $e->getMessage());

            return;
        }

        $this->dispatch('modal-close', name: 'account-close');
        $this->closingId = null;
        $this->toast('ปิดบัญชี '.$account->name.' แล้ว', 'บันทึกเข้าบัญชี '.$ledger->tenant()->badgeLabel());
    }

    private function createErrorField(string $reason): string
    {
        return match ($reason) {
            'ACCOUNT_NAME_REQUIRED', 'ACCOUNT_NAME_TOO_LONG', 'ACCOUNT_NAME_DUPLICATE' => 'name',
            'CARD_LIMIT_INVALID', 'CARD_LIMIT_EXCEEDED' => 'credit_limit',
            'ACCOUNT_TYPE_INVALID' => 'type',
            'OPENING_DATE_INVALID' => 'opening_date',
            default => 'opening_balance',
        };
    }

    /**
     * @param  list<FinancialAccount>  $accounts
     */
    private function find(array $accounts, int $id): ?FinancialAccount
    {
        foreach ($accounts as $account) {
            if ($account->id === $id) {
                return $account;
            }
        }

        return null;
    }

    private function toast(string $text, string $heading): void
    {
        Flux::toast($text, $heading, 4000, 'success');
    }

    public function render(): View
    {
        $tenant = app(TenantContext::class)->current();
        $ledger = app(TenantLedger::class);

        $accounts = $ledger->accounts();
        $total = 0;
        foreach ($accounts as $account) {
            if (! $account->isClosed()) {
                $total += $account->balanceSatang;
            }
        }

        return view('livewire.ledger.accounts', [
            'tenant' => $tenant,
            'readOnly' => (bool) $tenant->readOnly(),
            'accounts' => $accounts,
            'totalSatang' => $total,
            'closing' => $this->closingId !== null ? $this->find($accounts, $this->closingId) : null,
            'editing' => $this->editingId !== null ? $this->find($accounts, $this->editingId) : null,
            'createEcho' => $this->createEcho($total),
        ]);
    }

    /**
     * Live Gate echo for the create modal: name, the balance that will be
     * stored (credit card debt shown negative) and total real money before → after.
     *
     * @return array{name: string, stored: string, before: string, after: string, valid: bool}
     */
    private function createEcho(int $total): array
    {
        $name = trim(preg_replace('/\s+/u', ' ', $this->name) ?? '');
        $before = Satang::hero($total);
        $stored = '—';
        $after = '—';
        $valid = false;

        try {
            $satang = Satang::fromDecimalString($this->opening_balance);
            if (in_array($this->type, BalancePolicy::TYPES, true)) {
                $balance = $this->type === 'credit_card' && $satang > 0 ? -$satang : $satang;
                $stored = Satang::hero($balance);
                $after = Satang::hero($total + $balance);
                $valid = true;
            }
        } catch (\InvalidArgumentException) {
        }

        return [
            'name' => $name !== '' ? $name : '—',
            'stored' => $stored,
            'before' => $before,
            'after' => $after,
            'valid' => $valid,
            'opening_date' => $this->opening_date !== '' ? $this->opening_date : now()->toDateString(),
        ];
    }
}
