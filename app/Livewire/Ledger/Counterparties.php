<?php

namespace App\Livewire\Ledger;

use App\Domain\Ledger\Counterparty;
use App\Domain\Ledger\CounterpartyLedger;
use App\Domain\Ledger\Exceptions\LedgerRejectedException;
use App\Domain\Ledger\Satang;
use App\Domain\Tenant\Support\TenantContext;
use App\Domain\Tenant\Tenant;
use App\Livewire\Concerns\StaleGuard;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * W-10 /t/{tenant}/counterparties (E02-REQ-02/03): unified counterparty list
 * with tabs ทั้งหมด | ลูกหนี้ | เจ้าหนี้, search, detail flyout with linked
 * transaction timeline, create/edit/archive/restore. Flux Free only; write
 * controls are hidden and rejected on read-only/degraded/suspended tenants.
 */
final class Counterparties extends Component
{
    use StaleGuard;

    #[Url(except: '')]
    public string $q = '';

    #[Url(except: 'all')]
    public string $tab = 'all';

    public ?int $detailId = null;

    public ?int $editingId = null;

    public string $name = '';

    public string $role_hint = 'general';

    public string $tax_id = '';

    public string $email = '';

    public string $phone = '';

    public string $address = '';

    public string $notes = '';

    public ?int $archivingId = null;

    public string $archiveName = '';

    public bool $writable = false;

    public function updatedQ(): void {}

    public function clearFilters(): void
    {
        $this->q = '';
        $this->tab = 'all';
    }

    public function openCreate(): void
    {
        if (! app(CounterpartyLedger::class)->writable()) {
            return;
        }

        $this->resetErrorBag();
        $this->resetValidation();
        $this->editingId = null;
        $this->fillForm(null);
        $this->dispatch('modal-show', name: 'counterparty-form');
    }

    public function openEdit(int $id): void
    {
        $this->resetErrorBag();
        $this->resetValidation();

        $ledger = app(CounterpartyLedger::class);
        if (! $ledger->writable()) {
            return;
        }

        $item = $ledger->find($id);
        if (! $item || $item->isArchived()) {
            return;
        }

        $this->editingId = $id;
        $this->fillForm($item);
        $this->dispatch('modal-show', name: 'counterparty-form');
    }

    public function submitForm(): void
    {
        $this->resetErrorBag();
        $this->resetValidation();

        $ledger = app(CounterpartyLedger::class);
        $input = [
            'name' => $this->name,
            'role_hint' => $this->role_hint,
            'tax_id' => $this->tax_id,
            'email' => $this->email,
            'phone' => $this->phone,
            'address' => $this->address,
            'notes' => $this->notes,
        ];

        try {
            if ($this->editingId !== null) {
                $item = $ledger->update($this->editingId, $input);
            } else {
                $item = $ledger->create($input);
            }
        } catch (LedgerRejectedException $e) {
            $this->addError($this->errorField($e->reason), $e->getMessage());
            $this->writable = $ledger->writable();

            return;
        }

        $tenant = app(TenantContext::class)->current();
        $this->dispatch('modal-close', name: 'counterparty-form');
        $this->editingId = null;
        $this->fillForm(null);
        Flux::toast(
            'บันทึกคู่ค้า '.$item->name.' แล้ว',
            'บันทึกเข้าบัญชี '.($tenant instanceof Tenant ? $tenant->badgeLabel() : ''),
            4000,
            'success',
        );
    }

    public function openArchive(int $id): void
    {
        $this->resetErrorBag();
        $this->resetValidation();

        $item = app(CounterpartyLedger::class)->find($id);
        if (! $item || $item->isArchived()) {
            return;
        }

        $this->archivingId = $item->id;
        $this->archiveName = $item->name;
        $this->dispatch('modal-show', name: 'counterparty-archive');
    }

    public function submitArchive(): void
    {
        $this->resetErrorBag();
        $this->resetValidation();

        if ($this->archivingId === null) {
            return;
        }

        $ledger = app(CounterpartyLedger::class);
        try {
            $item = $ledger->archive($this->archivingId);
        } catch (LedgerRejectedException $e) {
            $this->addError('archive', $e->getMessage());

            return;
        }

        $tenant = app(TenantContext::class)->current();
        $this->dispatch('modal-close', name: 'counterparty-archive');
        $this->archivingId = null;
        Flux::toast('เก็บคู่ค้า '.$item->name.' เข้าคลังแล้ว', 'บันทึกเข้าบัญชี '.($tenant instanceof Tenant ? $tenant->badgeLabel() : ''), 4000, 'success');
    }

    public function restore(int $id): void
    {
        $this->resetErrorBag();
        $this->resetValidation();

        $ledger = app(CounterpartyLedger::class);
        try {
            $item = $ledger->restore($id);
        } catch (LedgerRejectedException $e) {
            $this->addError('restore', $e->getMessage());
            $this->writable = $ledger->writable();

            return;
        }

        $tenant = app(TenantContext::class)->current();
        Flux::toast('คืนสถานะคู่ค้า '.$item->name.' แล้ว', 'บันทึกเข้าบัญชี '.($tenant instanceof Tenant ? $tenant->badgeLabel() : ''), 4000, 'success');
    }

    public function openDetail(int $id): void
    {
        $this->resetErrorBag();
        $this->resetValidation();
        $this->detailId = $id;
        $this->dispatch('modal-show', name: 'counterparty-detail');
    }

    public function closeDetail(): void
    {
        $this->detailId = null;
    }

    private function fillForm(?Counterparty $item): void
    {
        $this->name = $item?->name ?? '';
        $this->role_hint = $item?->roleHint ?? 'general';
        $this->tax_id = $item?->taxId ?? '';
        $this->email = $item?->email ?? '';
        $this->phone = $item?->phone ?? '';
        $this->address = $item?->address ?? '';
        $this->notes = $item?->notes ?? '';
    }

    private function errorField(string $reason): string
    {
        return match ($reason) {
            'COUNTERPARTY_NAME_REQUIRED', 'COUNTERPARTY_NAME_TOO_LONG', 'COUNTERPARTY_NAME_DUPLICATE', 'COUNTERPARTY_NAME_DUPLICATE_ARCHIVED' => 'name',
            'COUNTERPARTY_ROLE_INVALID' => 'role_hint',
            'COUNTERPARTY_TAX_ID_TOO_LONG' => 'tax_id',
            'COUNTERPARTY_EMAIL_INVALID', 'COUNTERPARTY_EMAIL_TOO_LONG' => 'email',
            'COUNTERPARTY_PHONE_TOO_LONG' => 'phone',
            'COUNTERPARTY_ADDRESS_TOO_LONG' => 'address',
            'COUNTERPARTY_NOTES_TOO_LONG' => 'notes',
            'TENANT_READ_ONLY', 'TENANT_SUSPENDED' => 'form',
            default => 'name',
        };
    }

    public function render(): View
    {
        $tenant = app(TenantContext::class)->current();
        $ledger = app(CounterpartyLedger::class);
        $readError = null;
        $all = [];
        $balances = [];
        $writable = false;

        try {
            $writable = $ledger->writable();
            $all = $ledger->all();
            $balances = $ledger->pendingBalances();
        } catch (\Throwable) {
            $readError = 'โหลดรายการไม่สำเร็จ ข้อมูลของคุณไม่ได้รับผลกระทบ';
        }

        $this->writable = $writable;

        $q = mb_strtolower(trim(preg_replace('/\s+/u', ' ', $this->q) ?? ''));
        $tab = in_array($this->tab, ['all', 'debtor', 'creditor'], true) ? $this->tab : 'all';
        $filtersActive = $q !== '' || $tab !== 'all';

        $items = array_values(array_filter($all, function (Counterparty $c) use ($q, $tab, $balances): bool {
            $owedToUs = (int) ($balances[$c->id]['receivable'] ?? 0);
            $owedByUs = (int) ($balances[$c->id]['payable'] ?? 0);
            if ($tab === 'debtor' && $owedToUs <= 0) {
                return false;
            }
            if ($tab === 'creditor' && $owedByUs <= 0) {
                return false;
            }
            if ($q === '') {
                return true;
            }

            $haystack = mb_strtolower(implode(' ', array_filter([$c->name, $c->taxId, $c->email, $c->phone])));

            return str_contains($haystack, $q);
        }));

        $detail = null;
        $timeline = [];
        $editing = null;
        if ($this->detailId !== null && $readError === null) {
            try {
                $detail = $ledger->find($this->detailId);
                $timeline = $detail ? $ledger->timeline($detail->id) : [];
            } catch (\Throwable) {
                $readError = 'โหลดรายการไม่สำเร็จ ข้อมูลของคุณไม่ได้รับผลกระทบ';
            }
        }
        if ($this->editingId !== null) {
            foreach ($all as $c) {
                if ($c->id === $this->editingId) {
                    $editing = $c;
                    break;
                }
            }
        }

        return view('livewire.ledger.counterparties', [
            'tenant' => $tenant,
            'readOnly' => $tenant instanceof Tenant && $tenant->readOnly(),
            'writable' => $writable,
            'readError' => $readError,
            'all' => $all,
            'items' => $items,
            'tab' => $tab,
            'filtersActive' => $filtersActive,
            'total' => count($all),
            'detail' => $detail,
            'timeline' => $timeline,
            'balances' => $balances,
            'satang' => Satang::class,
            'editing' => $editing,
            'formRole' => in_array($this->role_hint, Counterparty::ROLES, true) ? $this->role_hint : 'general',
        ]);
    }
}
