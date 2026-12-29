<?php

namespace App\Livewire\Ledger;

use App\Domain\Ledger\AllocationBucket;
use App\Domain\Ledger\AllocationLedger;
use App\Domain\Ledger\CounterpartyLedger;
use App\Domain\Ledger\Exceptions\LedgerRejectedException;
use App\Domain\Ledger\FinancialAccount;
use App\Domain\Ledger\LedgerReader;
use App\Domain\Ledger\LedgerTransaction;
use App\Domain\Ledger\LedgerWriter;
use App\Domain\Ledger\PendingLedger;
use App\Domain\Ledger\Satang;
use App\Domain\Ledger\TenantLedger;
use App\Domain\Tenant\Support\TenantContext;
use App\Domain\Tenant\Tenant;
use App\Livewire\Concerns\StaleGuard;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * W-04 /t/{tenant}/transactions (list, filters, detail flyout, reversal) and
 * W-05 record form (income / expense / transfer + optional WHT/VAT with
 * user-chosen % helper). Every write goes through LedgerWriter with a
 * one-time HMAC write gate bound to the live Gate-echo payload.
 */
final class Transactions extends Component
{
    use StaleGuard;

    #[Url(except: '')]
    public string $q = '';

    #[Url(except: '')]
    public string $from = '';

    #[Url(except: '')]
    public string $to = '';

    #[Url(except: '')]
    public string $account_id = '';

    #[Url(except: '')]
    public string $type = '';

    public int $page = 1;

    public ?int $detailId = null;

    public ?int $reversingId = null;

    public string $reversal_date = '';

    // W-05 record form
    public string $entry_type = 'income';

    public string $amount = '';

    public string $form_account_id = '';

    public string $transfer_from = '';

    public string $transfer_to = '';

    public string $effective_date = '';

    public string $description = '';

    public string $bucket_id = '';

    public string $counterparty_id = '';

    public string $vat = '';

    public string $wht = '';

    public string $tax_base = '';

    public bool $vat_manual = false;

    public bool $wht_manual = false;

    public string $vat_rate = '';

    public string $wht_rate = '';

    public bool $tax_open = false;

    public string $idempotency_key = '';

    public ?string $saved_at = null;

    public bool $writable = false;

    public ?string $saved_message = null;

    public function mount(bool $open = false): void
    {
        $this->effective_date = now()->toDateString();
        $this->reversal_date = now()->toDateString();

        if ($open && app(LedgerWriter::class)->hasWritableTenant()) {
            $this->openRecord('income');
        }
    }

    public function updatedQ(): void
    {
        $this->page = 1;
    }

    public function updatedFrom(): void
    {
        $this->page = 1;
    }

    public function updatedTo(): void
    {
        $this->page = 1;
    }

    public function updatedAccountId(): void
    {
        $this->page = 1;
    }

    public function updatedType(): void
    {
        $this->page = 1;
    }

    public function clearFilters(): void
    {
        $this->q = '';
        $this->from = '';
        $this->to = '';
        $this->account_id = '';
        $this->type = '';
        $this->page = 1;
    }

    public function goToPage(int $page): void
    {
        $this->page = max(1, $page);
    }

    public function openRecord(string $entryType = 'income'): void
    {
        $this->resetErrorBag();
        $this->resetValidation();

        if ($entryType === 'replay') {
            $entryType = 'income';
        }

        $this->entry_type = in_array($entryType, ['income', 'expense', 'transfer'], true) ? $entryType : 'income';
        $this->amount = '';
        $this->description = '';
        $this->bucket_id = '';
        $this->counterparty_id = '';
        $this->vat = '';
        $this->wht = '';
        $this->tax_base = '';
        $this->vat_rate = '';
        $this->wht_rate = '';
        $this->vat_manual = false;
        $this->wht_manual = false;
        $this->tax_open = false;
        $this->saved_at = null;
        $this->saved_message = null;
        $this->transfer_from = '';
        $this->transfer_to = '';
        $this->form_account_id = '';
        $this->effective_date = now()->toDateString();
        $this->newIdempotencyKey();
        $this->dispatch('modal-show', name: 'record-entry');
    }

    /**
     * "บันทึกใหม่จากรายการนี้" — prefill the record form from a confirmed
     * (typically reversed) entry and open the form for a new key.
     */
    public function recordAgain(int $transactionId, LedgerReader $reader): void
    {
        $this->resetErrorBag();
        $this->resetValidation();

        $found = $reader->detail($transactionId);
        if ($found === null) {
            return;
        }

        $tx = $found['transaction'];
        $this->openRecord($tx->kind === LedgerTransaction::KIND_TRANSFER ? 'transfer' : ($tx->kind === LedgerTransaction::KIND_INCOME ? 'income' : 'expense'));

        $this->detailId = null;
        $this->description = $tx->description;
        $this->effective_date = now()->toDateString();
        $this->amount = Satang::toDecimalString($tx->amountSatang);

        if ($tx->kind === LedgerTransaction::KIND_TRANSFER) {
            $legs = [$tx];
            if ($found['sibling'] !== null) {
                $legs[] = $found['sibling'];
            }
            $out = null;
            $in = null;
            foreach ($legs as $leg) {
                if ($leg->signedSatang < 0) {
                    $out = $leg;
                } else {
                    $in = $leg;
                }
            }
            $this->transfer_from = (string) ($out?->accountId ?? $tx->accountId);
            $this->transfer_to = (string) ($in?->accountId ?? $out?->counterpartAccountId ?? '');
        } else {
            $this->form_account_id = (string) $tx->accountId;
        }

        if ($tx->kind === LedgerTransaction::KIND_EXPENSE && $tx->bucketId !== null) {
            $this->bucket_id = (string) $tx->bucketId;
        }

        if ($tx->counterpartyId !== null) {
            $this->counterparty_id = (string) $tx->counterpartyId;
        }

        $this->vat = $tx->vatSatang !== null ? Satang::toDecimalString($tx->vatSatang) : '';
        $this->wht = $tx->whtSatang !== null ? Satang::toDecimalString($tx->whtSatang) : '';
        $this->tax_base = '';
        $this->vat_rate = '';
        $this->wht_rate = '';
        $this->vat_manual = false;
        $this->wht_manual = false;
        $this->tax_open = $tx->vatSatang !== null || $tx->whtSatang !== null;
        $this->dispatch('modal-close', name: 'tx-detail');
        $this->dispatch('modal-show', name: 'record-entry');
    }

    public function updatedCounterpartyId(): void
    {
        $this->resetValidation('counterparty_id');
    }

    public function updatedAmount(): void
    {
        $this->autofillFromRate('vat');
        $this->autofillFromRate('wht');
    }

    public function updatedTaxBase(): void
    {
        $this->autofillFromRate('vat');
        $this->autofillFromRate('wht');
    }

    public function updatedVat(): void
    {
        $this->vat_manual = true;
    }

    public function updatedWht(): void
    {
        $this->wht_manual = true;
    }

    public function updatedVatRate(): void
    {
        $this->vat_manual = false;

        if ($this->vat_rate === '') {
            $this->vat = '';

            return;
        }

        $this->autofillFromRate('vat');
    }

    public function updatedWhtRate(): void
    {
        $this->wht_manual = false;

        if ($this->wht_rate === '') {
            $this->wht = '';

            return;
        }

        $this->autofillFromRate('wht');
    }

    public function submitRecord(LedgerWriter $writer): void
    {
        $this->resetErrorBag();
        $this->resetValidation();

        $tenant = app(TenantContext::class)->current();
        if (! $tenant instanceof Tenant) {
            return;
        }

        $actorId = (int) auth()->id();
        $raw = $this->recordInput();
        $idempotencyKey = $this->idempotency_key;

        if ($idempotencyKey === '') {
            $this->newIdempotencyKey();
            $idempotencyKey = $this->idempotency_key;
        }

        try {
            $payload = $raw['kind'] === 'transfer'
                ? $writer->prepareTransfer($raw, $actorId)
                : $writer->prepareIncomeExpense($raw, $actorId);
            $gate = $writer->issueGate($payload, $actorId);

            $result = $raw['kind'] === 'transfer'
                ? $writer->recordTransfer($raw, $idempotencyKey, $gate['gate'], $actorId)
                : $writer->recordIncomeExpense($raw, $idempotencyKey, $gate['gate'], $actorId);
        } catch (LedgerRejectedException $e) {
            $this->writable = $writer->hasWritableTenant();
            $this->addError($this->recordErrorField($e->reason), $e->getMessage());

            return;
        }

        $tx = $result['transaction'];
        $this->dispatch('modal-close', name: 'record-entry');
        $this->saved_at = now()->format('H:i');
        $this->saved_message = ($result['replayed'] ? 'บันทึกไปแล้วเมื่อ ' : 'บันทึกเข้าบัญชี '.$tenant->badgeLabel().' แล้วเมื่อ ').$this->saved_at;

        Flux::toast(
            $result['replayed'] ? 'บันทึกไปแล้วเมื่อ '.$this->saved_at : $tx->kindLabel().' '.Satang::hero($tx->amountSatang).' เรียบร้อย',
            'บันทึกเข้าบัญชี '.$tenant->badgeLabel(),
            4000,
            'success',
        );

        $this->resetRecordForm();
        $this->page = 1;
    }

    public function openDetail(int $transactionId): void
    {
        $this->resetErrorBag();
        $this->resetValidation();
        $this->detailId = $transactionId;
        $this->dispatch('modal-show', name: 'tx-detail');
    }

    public function openReverse(int $transactionId): void
    {
        $this->resetErrorBag();
        $this->resetValidation();
        $this->reversingId = $transactionId;
        $this->reversal_date = now()->toDateString();
        $this->newIdempotencyKey();
        $this->dispatch('modal-show', name: 'tx-reverse');
    }

    public function submitReverse(LedgerWriter $writer): void
    {
        $this->resetErrorBag();
        $this->resetValidation();

        if ($this->reversingId === null) {
            return;
        }

        $tenant = app(TenantContext::class)->current();
        if (! $tenant instanceof Tenant) {
            return;
        }

        $actorId = (int) auth()->id();
        $idempotencyKey = $this->idempotency_key !== '' ? $this->idempotency_key : 'rev-'.bin2hex(random_bytes(8));

        try {
            $payload = $writer->prepareReversal($this->reversingId, $this->reversal_date, $actorId);
            $gate = $writer->issueGate($payload, $actorId);
            $result = $writer->reverseTransaction($this->reversingId, $idempotencyKey, $gate['gate'], $actorId, $this->reversal_date);
        } catch (LedgerRejectedException $e) {
            $this->addError('reversal', $e->getMessage());

            return;
        }

        $this->dispatch('modal-close', name: 'tx-reverse');
        $this->dispatch('modal-close', name: 'tx-detail');
        $this->reversingId = null;
        $this->detailId = null;

        Flux::toast('กลับรายการ '.Satang::hero($result['transaction']->amountSatang).' แล้ว', 'บันทึกเข้าบัญชี '.$tenant->badgeLabel(), 4000, 'success');
    }

    private function resetRecordForm(): void
    {
        $this->amount = '';
        $this->description = '';
        $this->bucket_id = '';
        $this->counterparty_id = '';
        $this->vat = '';
        $this->wht = '';
        $this->tax_base = '';
        $this->vat_rate = '';
        $this->wht_rate = '';
        $this->vat_manual = false;
        $this->wht_manual = false;
        $this->tax_open = false;
        $this->newIdempotencyKey();
    }

    private function newIdempotencyKey(): void
    {
        $this->idempotency_key = 'tx-'.bin2hex(random_bytes(10));
    }

    private function autofillFromRate(string $which): void
    {
        if ($this->{$which.'_manual'}) {
            return;
        }

        $rate = $this->{$which.'_rate'};

        if ($rate === '') {
            return;
        }

        $basisPoints = self::rateToBasisPoints($rate);
        if ($basisPoints === null) {
            return;
        }

        $amount = null;
        if (trim($this->tax_base) !== '') {
            try {
                $base = Satang::fromDecimalString($this->tax_base);
                if ($base > 0) {
                    $amount = $base;
                }
            } catch (\InvalidArgumentException) {
            }
        }
        if ($amount === null) {
            try {
                $amount = Satang::fromDecimalString($this->amount);
            } catch (\InvalidArgumentException) {
                return;
            }
        }

        if ($amount <= 0) {
            return;
        }

        $this->{$which} = Satang::toDecimalString(self::percentOf($amount, $basisPoints));
    }

    public static function rateToBasisPoints(string $rate): ?int
    {
        $rate = trim($rate);

        if (preg_match('/^\d{1,2}(\.\d{1,2})?$/', $rate) !== 1) {
            return null;
        }

        $parts = explode('.', $rate);
        $bp = (int) $parts[0] * 100 + (int) substr(str_pad($parts[1] ?? '', 2, '0'), 0, 2);

        return $bp > 0 && $bp <= 10000 ? $bp : null;
    }

    public static function percentOf(int $amountSatang, int $basisPoints): int
    {
        $numerator = $amountSatang * $basisPoints;

        return intdiv($numerator + 5000, 10000);
    }

    /**
     * Raw form input handed to LedgerWriter's prepare step, which computes the
     * exact payload hashed into the write gate.
     *
     * @return array<string, mixed>
     */
    private function recordInput(): array
    {
        if ($this->entry_type === 'transfer') {
            return [
                'kind' => 'transfer',
                'from_account_id' => $this->transfer_from,
                'to_account_id' => $this->transfer_to,
                'amount' => $this->amount,
                'effective_date' => $this->effective_date,
                'description' => $this->description,
            ];
        }

        return [
            'kind' => $this->entry_type,
            'account_id' => $this->form_account_id,
            'amount' => $this->amount,
            'effective_date' => $this->effective_date,
            'description' => $this->description,
            'bucket_id' => $this->entry_type === 'expense' && $this->bucket_id !== '' ? $this->bucket_id : null,
            'counterparty_id' => $this->counterparty_id !== '' ? $this->counterparty_id : null,
            'vat' => $this->vat,
            'wht' => $this->wht,
        ];
    }

    private function recordErrorField(string $reason): string
    {
        return match ($reason) {
            'AMOUNT_INVALID', 'AMOUNT_TOO_MANY_DECIMALS', 'AMOUNT_OVERFLOW', 'AMOUNT_MUST_BE_POSITIVE',
            'NEGATIVE_NOT_ALLOWED', 'CARD_OVERPAYMENT', 'CARD_LIMIT_EXCEEDED', 'BUCKET_INSUFFICIENT_USE' => 'amount',
            'ACCOUNT_REQUIRED', 'ACCOUNT_NOT_FOUND' => 'form_account_id',
            'TRANSFER_FROM_REQUIRED' => 'transfer_from',
            'TRANSFER_TO_REQUIRED', 'TRANSFER_SAME_ACCOUNT' => 'transfer_to',
            'BUCKET_NOT_FOUND', 'BUCKET_ARCHIVED', 'BUCKET_TAG_EXPENSE_ONLY' => 'bucket_id',
            'COUNTERPARTY_NOT_FOUND', 'COUNTERPARTY_ARCHIVED' => 'counterparty_id',
            'DESCRIPTION_TOO_LONG' => 'description',
            'DATE_INVALID' => 'effective_date',
            'TENANT_READ_ONLY', 'TENANT_SUSPENDED', 'ONBOARDING_REQUIRED' => 'record',
            'ACCOUNT_CLOSED' => $this->closedAccountField(),
            default => match (true) {
                str_starts_with($reason, 'VAT_') => 'vat',
                str_starts_with($reason, 'WHT_') => 'wht',
                str_starts_with($reason, 'BUCKET_') => 'bucket_id',
                default => 'record',
            },
        };
    }

    private function closedAccountField(): string
    {
        if ($this->entry_type !== 'transfer') {
            return 'form_account_id';
        }

        try {
            foreach (app(TenantLedger::class)->accounts() as $account) {
                if (! $account->isClosed()) {
                    continue;
                }
                if ((string) $account->id === (string) $this->transfer_from) {
                    return 'transfer_from';
                }
                if ((string) $account->id === (string) $this->transfer_to) {
                    return 'transfer_to';
                }
            }
        } catch (\Throwable) {
        }

        return 'transfer_to';
    }

    public function render(): View
    {
        $tenant = app(TenantContext::class)->current();
        $reader = app(LedgerReader::class);
        $writer = app(LedgerWriter::class);
        $accounts = app(TenantLedger::class)->accounts();
        $buckets = app(AllocationLedger::class)->activeBuckets();
        $allCounterparties = app(CounterpartyLedger::class)->all();
        $formCounterparties = app(CounterpartyLedger::class)->active();
        foreach ($allCounterparties as $cp) {
            if ($cp->isArchived() && (string) $cp->id === $this->counterparty_id) {
                $formCounterparties[] = $cp;
            }
        }

        $readError = null;
        $result = ['items' => [], 'total' => 0, 'page' => 1, 'perPage' => 25, 'lastPage' => 1, 'applied' => ['q' => $this->q, 'from' => $this->from, 'to' => $this->to, 'account_id' => $this->account_id !== '' ? (int) $this->account_id : null, 'type' => $this->type]];

        try {
            $result = $reader->search([
                'q' => $this->q,
                'from' => $this->from,
                'to' => $this->to,
                'account_id' => $this->account_id !== '' ? (int) $this->account_id : null,
                'type' => $this->type,
            ], $this->page, 25);
        } catch (\Throwable) {
            $readError = 'โหลดรายการไม่สำเร็จ ข้อมูลของคุณไม่ได้รับผลกระทบ';
        }

        $detail = null;
        if ($this->detailId !== null && $readError === null) {
            try {
                $detail = $reader->detail($this->detailId);
            } catch (\Throwable) {
                $readError = 'โหลดรายการไม่สำเร็จ ข้อมูลของคุณไม่ได้รับผลกระทบ';
            }
        }

        $pendingPreview = $reversing = null;
        if ($this->reversingId !== null && $readError === null) {
            try {
                $reversing = $reader->find($this->reversingId);
                if ($reversing?->source === 'pending_settlement') {
                    $pendingPreview = app(PendingLedger::class)->reversalPreview($reversing->id);
                }
            } catch (\Throwable) {
                $reversing = null;
            }
        }

        $echo = $this->gateEcho($accounts, $buckets);

        $activeAccounts = array_values(array_filter($accounts, fn (FinancialAccount $a): bool => ! $a->isClosed()));
        $selectedIds = array_map('intval', array_filter([$this->form_account_id, $this->transfer_from, $this->transfer_to], fn ($v): bool => $v !== ''));
        $formAccounts = $activeAccounts;
        foreach ($accounts as $acc) {
            if ($acc->isClosed() && in_array($acc->id, $selectedIds, true)) {
                $formAccounts[] = $acc;
            }
        }

        $this->writable = $writer->hasWritableTenant();

        return view('livewire.ledger.transactions', [
            'tenant' => $tenant,
            'readOnly' => (bool) $tenant->readOnly(),
            'writable' => $this->writable,
            'result' => $result,
            'readError' => $readError,
            'accounts' => $formAccounts,
            'allAccounts' => $accounts,
            'buckets' => $buckets,
            'counterparties' => $formCounterparties,
            'detail' => $detail,
            'reversing' => $reversing,
            'pendingPreview' => $pendingPreview,
            'echo' => $echo,
            'filtersActive' => trim($this->q) !== '' || $this->from !== '' || $this->to !== '' || $this->account_id !== '' || $this->type !== '',
        ]);
    }

    /**
     * Live Gate echo for the record form: tenant badge + the account(s) before
     * → after and the separate tax lines. Recomputed on every keystroke.
     *
     * @param  list<FinancialAccount>  $accounts
     * @param  list<AllocationBucket>  $buckets
     * @return array<string, mixed>
     */
    private function gateEcho(array $accounts, array $buckets): array
    {
        $tenant = app(TenantContext::class)->current();

        $echo = [
            'tenant' => $tenant instanceof Tenant ? $tenant->badgeLabel() : '',
            'valid' => false,
            'lines' => [],
            'tax' => [],
            'bucket' => null,
            'amount' => '—',
        ];

        $amount = null;
        try {
            $parsed = Satang::fromDecimalString($this->amount);
            if ($parsed > 0) {
                $amount = $parsed;
                $echo['amount'] = Satang::hero($parsed);
            }
        } catch (\InvalidArgumentException) {
        }

        if ($amount === null) {
            return $echo;
        }

        if ($this->entry_type === 'transfer') {
            $from = $this->findAccount($accounts, (int) $this->transfer_from);
            $to = $this->findAccount($accounts, (int) $this->transfer_to);

            if ($from !== null) {
                $echo['lines'][] = ['label' => $from->name, 'before' => Satang::hero($from->balanceSatang), 'after' => Satang::hero($from->balanceSatang - $amount)];
            }
            if ($to !== null) {
                $echo['lines'][] = ['label' => $to->name, 'before' => Satang::hero($to->balanceSatang), 'after' => Satang::hero($to->balanceSatang + $amount)];
            }
            if ($from !== null && $to !== null) {
                $echo['valid'] = $from->id !== $to->id;
                $echo['total_before'] = Satang::hero($this->sumAccounts($accounts));
                $echo['total_after'] = Satang::hero($this->sumAccounts($accounts));
            }

            return $echo;
        }

        $account = $this->findAccount($accounts, (int) $this->form_account_id);
        $delta = $this->entry_type === 'income' ? $amount : -$amount;

        if ($account !== null) {
            $echo['lines'][] = ['label' => $account->name, 'before' => Satang::hero($account->balanceSatang), 'after' => Satang::hero($account->balanceSatang + $delta)];
            $echo['valid'] = true;
        }

        $echo['tax'][] = ['label' => 'VAT', 'value' => $this->taxDisplay($this->vat)];
        $echo['tax'][] = ['label' => 'WHT', 'value' => $this->taxDisplay($this->wht)];

        if ($this->entry_type === 'expense' && $this->bucket_id !== '') {
            foreach ($buckets as $bucket) {
                if ($bucket->id === (int) $this->bucket_id) {
                    $echo['bucket'] = ['name' => $bucket->name, 'before' => Satang::hero($bucket->balanceSatang), 'after' => Satang::hero($bucket->balanceSatang - $amount)];
                    break;
                }
            }
        }

        return $echo;
    }

    private function taxDisplay(string $raw): string
    {
        $raw = trim($raw);

        if ($raw === '') {
            return '—';
        }

        try {
            return Satang::hero(Satang::fromDecimalString($raw));
        } catch (\InvalidArgumentException) {
            return $raw;
        }
    }

    /**
     * @param  list<FinancialAccount>  $accounts
     */
    private function findAccount(array $accounts, int $id): ?FinancialAccount
    {
        foreach ($accounts as $account) {
            if ($account->id === $id) {
                return $account;
            }
        }

        return null;
    }

    /**
     * @param  list<FinancialAccount>  $accounts
     */
    private function sumAccounts(array $accounts): int
    {
        $sum = 0;
        foreach ($accounts as $account) {
            if (! $account->isClosed()) {
                $sum += $account->balanceSatang;
            }
        }

        return $sum;
    }
}
