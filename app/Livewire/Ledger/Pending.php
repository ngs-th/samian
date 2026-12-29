<?php

namespace App\Livewire\Ledger;

use App\Domain\Ledger\CounterpartyLedger;
use App\Domain\Ledger\Exceptions\LedgerRejectedException;
use App\Domain\Ledger\LedgerWriter;
use App\Domain\Ledger\PendingItem;
use App\Domain\Ledger\PendingLedger;
use App\Domain\Ledger\Satang;
use App\Domain\Ledger\TenantLedger;
use App\Domain\Tenant\Support\TenantContext;
use App\Livewire\Concerns\StaleGuard;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * W-08 /t/{tenant}/pending: receivables and payables, Thai-date filters,
 * settlement through LedgerWriter's gated atomic transaction, and reversal
 * reconciliation (E02-REQ-04, 05, 06, 24).
 */
final class Pending extends Component
{
    use StaleGuard;

    #[Url(except: 'receivable')]
    public string $direction = 'receivable';

    #[Url(except: 'all')]
    public string $filter = 'all';

    #[Locked]
    public ?int $detailId = null;

    #[Locked]
    public ?int $editingId = null;

    #[Locked]
    public ?int $cancellingId = null;

    #[Locked]
    public ?int $settlingId = null;

    public string $form_direction = 'receivable';

    public string $form_counterparty_id = '';

    public string $form_amount = '';

    public string $form_expected_wht = '';

    public string $form_due_date = '';

    public string $form_description = '';

    public string $form_reference_code = '';

    public string $counterparty_search = '';

    public string $cash = '';

    public string $wht = '';

    public string $vat = '';

    #[Locked]
    public array $snapshot = [];

    public string $contactQuery = '';

    public bool $cash_manual = false;

    public bool $tax_open = false;

    public string $settlement_account_id = '';

    public string $settlement_date = '';

    public string $settlement_description = '';

    #[Locked]
    public string $idempotency_key = '';

    #[Locked]
    public bool $formOpen = false;

    public ?string $saved_message = null;

    public function mount(): void
    {
        $this->form_due_date = now()->toDateString();
        $this->settlement_date = now()->toDateString();
    }

    public function updatedDirection(): void
    {
        $this->detailId = null;
    }

    public function updatedFilter(): void
    {
        $this->detailId = null;
    }

    public function clearFilters(): void
    {
        $this->filter = 'all';
        $this->counterparty_search = '';
        $this->detailId = null;
    }

    public function openCreate(): void
    {
        $this->resetValidation();
        $this->editingId = null;
        $this->form_direction = $this->direction === 'payable' ? 'payable' : 'receivable';
        $this->form_counterparty_id = '';
        $this->form_amount = '';
        $this->form_expected_wht = '';
        $this->form_due_date = now()->toDateString();
        $this->form_description = '';
        $this->form_reference_code = '';
        $this->formOpen = true;
        $this->contactQuery = '';
        $this->dispatch('modal-show', name: 'pending-form');
    }

    public function openEdit(int $id): void
    {
        $this->resetValidation();
        $item = app(PendingLedger::class)->find($id);
        if ($item === null || ! $item->isOpen()) {
            return;
        }
        $this->editingId = $id;
        $this->form_direction = $item->direction;
        $this->form_counterparty_id = (string) $item->counterpartyId;
        $this->form_amount = Satang::toDecimalString($item->amountSatang);
        $this->form_expected_wht = $item->expectedWhtSatang !== null ? Satang::toDecimalString($item->expectedWhtSatang) : '';
        $this->form_due_date = $item->dueDate;
        $this->form_description = $item->description;
        $this->form_reference_code = $item->referenceCode;
        $this->formOpen = true;
        $this->contactQuery = '';
        $this->dispatch('modal-show', name: 'pending-form');
    }

    public function submitForm(PendingLedger $pending): void
    {
        $this->resetValidation();

        if (! $this->formOpen) {
            return;
        }
        $input = [
            'direction' => $this->form_direction,
            'counterparty_id' => $this->form_counterparty_id,
            'amount' => $this->form_amount,
            'expected_wht' => $this->form_expected_wht,
            'due_date' => $this->form_due_date,
            'description' => $this->form_description,
            'reference_code' => $this->form_reference_code,
        ];

        try {
            $item = $this->editingId !== null
                ? $pending->update($this->editingId, $input)
                : $pending->create($input);
        } catch (LedgerRejectedException $e) {
            $field = $this->formErrorField($e->reason);
            $this->addError($field, $e->getMessage());
            $this->dispatch('pending-invalid', field: $field);

            return;
        }

        $this->formOpen = false;
        $this->direction = $item->direction;
        $this->detailId = $item->id;
        $this->editingId = null;
        $this->dispatch('modal-close', name: 'pending-form');
        $this->dispatch('modal-show', name: 'pending-detail');
        $this->saved_message = ($item->direction === 'receivable' ? 'บันทึกรอรับ' : 'บันทึกรอจ่าย').' '.$item->counterpartyName.' แล้ว';
    }

    public function openCancel(int $id): void
    {
        $this->resetValidation();
        $item = app(PendingLedger::class)->find($id);
        if ($item === null || ! $item->isOpen()) {
            return;
        }
        $this->cancellingId = $id;
        $this->dispatch('modal-show', name: 'pending-cancel');
    }

    public function submitCancel(PendingLedger $pending): void
    {
        $this->resetValidation();
        if ($this->cancellingId === null) {
            return;
        }

        try {
            $item = $pending->cancel($this->cancellingId);
        } catch (LedgerRejectedException $e) {
            $this->addError('cancel', $e->getMessage());

            return;
        }

        $this->dispatch('modal-close', name: 'pending-cancel');
        $this->dispatch('modal-close', name: 'pending-detail');
        $this->cancellingId = null;
        $this->detailId = null;
        $this->saved_message = 'ยกเลิกรายการ '.$item->counterpartyName.' แล้ว';
    }

    public function openDetail(int $id): void
    {
        $this->resetValidation();
        $this->saved_message = null;
        $this->detailId = $id;
        $this->dispatch('modal-show', name: 'pending-detail');
    }

    public function closeDetail(): void
    {
        $this->detailId = null;
    }

    public function openSettle(int $id): void
    {
        $this->resetValidation();
        $pending = app(PendingLedger::class);
        $item = $pending->find($id);
        if ($item === null || ! $item->isOpen() || ! $pending->writable()) {
            return;
        }

        $this->settlingId = $id;
        $this->tax_open = false;
        $this->idempotency_key = 'pend-'.bin2hex(random_bytes(10));
        $this->snapshot = $item->snapshot();
        $this->detailId = $id;
        $this->saved_message = null;
        $this->cash_manual = false;
        $this->vat = '';
        $withheld = 0;
        foreach ($pending->settlementsOf($id) as $payment) {
            if (! $payment->isReversed()) {
                $withheld += $payment->whtSatang;
            }
        }
        $expected = max(0, ($item->expectedWhtSatang ?? 0) - $withheld);
        $this->wht = $item->expectedWhtSatang === null ? '' : Satang::toDecimalString($expected);
        $this->cash = Satang::toDecimalString(max(0, $item->remainingSatang() - $expected));
        $this->settlement_description = '';
        $this->settlement_date = now()->toDateString();
        $this->settlement_account_id = '';
        $this->dispatch('modal-show', name: 'pending-settle');
    }

    public function updatedWht(): void
    {
        $tax = self::preview($this->wht);
        if (! $this->cash_manual && $this->snapshot && $tax !== null && $tax >= 0) {
            $this->cash = Satang::toDecimalString(max(0, $this->snapshot['remaining'] - $tax));
        }
    }

    public function updatedCash(): void
    {
        $this->cash_manual = true;
    }

    private static function preview(string $value): ?int
    {
        try {
            return trim($value) === '' ? 0 : Satang::fromDecimalString($value);
        } catch (\InvalidArgumentException) {
            return null;
        }
    }

    public function submitSettle(LedgerWriter $writer): void
    {
        $this->resetValidation();
        if ($this->settlingId === null) {
            return;
        }

        $actorId = (int) auth()->id();
        $raw = [
            'pending_item_id' => $this->settlingId,
            'snapshot' => $this->snapshot,
            'account_id' => $this->settlement_account_id,
            'cash' => $this->cash,
            'wht' => $this->wht,
            'vat' => $this->vat,
            'effective_date' => $this->settlement_date,
            'description' => $this->settlement_description,
        ];

        try {
            $payload = $writer->preparePendingSettlement($raw, $actorId);
            $gate = $writer->issueGate($payload, $actorId);
            $result = $writer->recordPendingSettlement($raw, $this->idempotency_key, $gate['gate'], $actorId);
        } catch (LedgerRejectedException $e) {
            $field = $this->settleErrorField($e->reason);
            if ($field === 'vat') {
                $this->tax_open = true;
            }
            if ($e->reason === 'PENDING_CHANGED') {
                $current = app(PendingLedger::class)->find($this->settlingId);
                if ($current?->isOpen() && $current->direction === $this->snapshot['direction'] && $current->counterpartyId === $this->snapshot['counterparty']) {
                    $this->snapshot = $current->snapshot();
                }
            }
            $this->addError($field, match ($e->reason) {
                'ACCOUNT_CLOSED' => 'บัญชีนี้ปิดแล้ว เลือกบัญชีอื่น',
                'AMOUNT_MUST_BE_POSITIVE', 'AMOUNT_INVALID' => ($this->snapshot['direction'] === 'payable' ? 'ใส่เงินที่จ่ายจริง' : 'ใส่เงินที่รับจริง').'มากกว่า 0',
                default => $e->getMessage(),
            });
            $this->dispatch('pending-invalid', field: $field);

            return;
        }

        $this->dispatch('modal-close', name: 'pending-settle');
        $this->settlingId = null;
        $this->detailId = $result['item']->id;
        $this->saved_message = $result['transaction']->isReversed() ? 'รายการนี้ถูกกลับรายการแล้ว'
            : ($result['replayed'] ? 'บันทึกไปแล้ว' : 'บันทึกแล้ว').' คงค้าง '.Satang::hero($result['item']->remainingSatang());
        $this->idempotency_key = '';
        $this->snapshot = [];
        $this->dispatch('pending-saved');
    }

    private function formErrorField(string $reason): string
    {
        return match (true) {
            str_starts_with($reason, 'PENDING_DIRECTION') => 'form_direction',
            str_starts_with($reason, 'PENDING_COUNTERPARTY'), str_starts_with($reason, 'COUNTERPARTY_') => 'form_counterparty_id',
            str_starts_with($reason, 'PENDING_AMOUNT') || str_starts_with($reason, 'AMOUNT_') => 'form_amount',
            str_starts_with($reason, 'PENDING_EXPECTED_WHT') || str_starts_with($reason, 'WHT_') => 'form_expected_wht',
            str_starts_with($reason, 'DATE_') => 'form_due_date',
            str_starts_with($reason, 'DESCRIPTION_') => 'form_description',
            str_starts_with($reason, 'PENDING_REFERENCE') => 'form_reference_code',
            default => 'form',
        };
    }

    private function settleErrorField(string $reason): string
    {
        return match (true) {
            str_starts_with($reason, 'DESCRIPTION_') => 'settlement_description',
            str_starts_with($reason, 'VAT_') => 'vat',
            str_starts_with($reason, 'WHT_') => 'wht',
            str_starts_with($reason, 'ACCOUNT_') => 'settlement_account_id',
            str_starts_with($reason, 'DATE_') => 'settlement_date',
            default => 'cash',
        };
    }

    public function render(): View
    {
        $tenant = app(TenantContext::class)->current();
        $pending = app(PendingLedger::class);
        $readError = null;
        $all = [];
        $writable = false;

        try {
            $writable = $pending->writable();
            $all = $pending->all();
        } catch (\Throwable) {
            $readError = 'โหลดรายการไม่สำเร็จ ข้อมูลของคุณไม่ได้รับผลกระทบ';
        }

        $direction = in_array($this->direction, PendingItem::DIRECTIONS, true) ? $this->direction : 'receivable';
        $filter = in_array($this->filter, ['all', 'overdue', 'next7', 'part'], true) ? $this->filter : 'all';
        $today = now()->timezone('Asia/Bangkok')->toDateString();
        $q = mb_strtolower(trim($this->counterparty_search));

        $rows = array_values(array_filter($all, static function (PendingItem $i) use ($direction, $filter, $today, $q): bool {
            if ($i->direction !== $direction) {
                return false;
            }
            if ($q !== '' && ! str_contains(mb_strtolower($i->counterpartyName.' '.$i->referenceCode.' '.$i->description), $q)) {
                return false;
            }

            return match ($filter) {
                'overdue' => $i->isOverdue($today),
                'next7' => $i->isDueWithin7Days($today),
                'part' => $i->isPartiallySettled(),
                default => true,
            };
        }));

        $byId = array_column($all, null, 'id');
        $detail = $byId[$this->detailId] ?? null;
        $settling = $byId[$this->settlingId] ?? null;
        $cancelling = $byId[$this->cancellingId] ?? null;
        $accounts = $counterparties = $settlements = [];
        $paidTax = $contactCount = 0;
        try {
            if ($detail) {
                $settlements = $pending->settlementsOf($detail->id);
                foreach ($settlements as $payment) {
                    if (! $payment->isReversed()) {
                        $paidTax += $payment->whtSatang;
                    }
                }
            }
            if ($writable && ! $readError && $settling) {
                $accounts = app(TenantLedger::class)->activeAccounts();
            }
            if ($writable && ! $readError && $this->formOpen) {
                $counterparties = app(CounterpartyLedger::class)->active();
                $contactCount = count($counterparties);
                if ($contactCount > 20 && trim($this->contactQuery) !== '') {
                    $counterparties = array_filter($counterparties, fn ($c) => (string) $c->id === $this->form_counterparty_id
                        || str_contains(mb_strtolower($c->name), mb_strtolower(trim($this->contactQuery))));
                }
            }
        } catch (\Throwable) {
            $readError = 'โหลดรายการไม่สำเร็จ ข้อมูลของคุณไม่ได้รับผลกระทบ';
        }
        $writable = $writable && ! $readError;
        $cash = self::preview($this->cash);
        $tax = self::preview($this->wht);
        $vat = self::preview($this->vat);
        $full = self::preview($this->form_amount);
        $expected = self::preview($this->form_expected_wht);
        $account = array_column($accounts, null, 'id')[$this->settlement_account_id] ?? null;
        $counted = $cash > 0 && $tax !== null && $tax >= 0 ? $cash + $tax : null;
        $left = $settling && $counted !== null ? $settling->remainingSatang() - $counted : null;

        return view('livewire.ledger.pending', [
            'tenant' => $tenant,
            'today' => $today,
            'writable' => $writable,
            'readError' => $readError,
            'direction' => $direction,
            'filter' => $filter,
            'filtersActive' => $filter !== 'all' || $q !== '',
            'receivableOpen' => count(array_filter($all, static fn (PendingItem $i): bool => $i->isOpen() && $i->direction === 'receivable')),
            'payableOpen' => count(array_filter($all, static fn (PendingItem $i): bool => $i->isOpen() && $i->direction === 'payable')),
            'rows' => $rows,
            'detail' => $detail,
            'settlements' => $settlements,
            'paidTax' => $paidTax,
            'contactCount' => $contactCount,
            'settling' => $settling,
            'cancelling' => $cancelling,
            'editing' => $byId[$this->editingId] ?? null,
            'accounts' => $accounts,
            'counterparties' => $counterparties,
            'satang' => Satang::class,
            'cashAmount' => $cash,
            ...compact('tax', 'full', 'expected', 'account', 'counted', 'left'),
            'vatAmount' => $vat,
        ]);
    }
}
