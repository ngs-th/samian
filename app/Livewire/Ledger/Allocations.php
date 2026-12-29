<?php

namespace App\Livewire\Ledger;

use App\Domain\Ledger\AllocationBucket;
use App\Domain\Ledger\AllocationLedger;
use App\Domain\Ledger\Exceptions\LedgerRejectedException;
use App\Domain\Ledger\Satang;
use App\Domain\Ledger\WriteRequests;
use App\Domain\Tenant\Support\TenantContext;
use App\Livewire\Concerns\ReportsMoneyOutcome;
use App\Livewire\Concerns\StaleGuard;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * W-03 /t/{tenant}/allocations — allocation buckets on the raised surface,
 * visually separated from real cash (E01-REQ-10/11/12). Bucket balances are
 * a plan: allocated + unallocated = real total, and real balances never change.
 */
final class Allocations extends Component
{
    use ReportsMoneyOutcome, StaleGuard;

    public string $name = '';

    public string $moving_amount = '';

    public ?int $editingId = null;

    public string $editing_name = '';

    public ?int $archivingId = null;

    #[Locked]
    public string $fundingRequest = '';

    #[Locked]
    public string $moveRequest = '';

    #[Locked]
    public ?int $fundingId = null;

    public string $funding_amount = '';

    #[Locked]
    public string $funding_direction = 'allocate';

    public string $move_from = '';

    public string $move_to = '';

    public function openCreate(): void
    {
        $this->resetErrorBag();
        $this->resetValidation();
        $this->name = '';
        $this->dispatch('modal-show', name: 'bucket-create');
    }

    public function submitCreate(AllocationLedger $ledger): void
    {
        $this->resetErrorBag();
        $this->resetValidation();

        try {
            $bucket = $ledger->createBucket($this->name);
        } catch (LedgerRejectedException $e) {
            $this->addError('name', $e->getMessage());

            return;
        }

        $this->dispatch('modal-close', name: 'bucket-create');
        $this->name = '';
        $this->toast('เพิ่มกระเป๋า '.$bucket->name.' แล้ว', 'บันทึกเข้าบัญชี '.$ledger->tenant()->badgeLabel());
    }

    public function openEdit(int $bucketId, AllocationLedger $ledger): void
    {
        $this->resetErrorBag();
        $this->resetValidation();

        $bucket = $this->find($ledger->buckets(), $bucketId);
        if (! $bucket || $bucket->isArchived()) {
            return;
        }

        $this->editingId = $bucketId;
        $this->editing_name = $bucket->name;
        $this->dispatch('modal-show', name: 'bucket-rename');
    }

    public function submitRename(AllocationLedger $ledger): void
    {
        $this->resetErrorBag();
        $this->resetValidation();

        if ($this->editingId === null) {
            return;
        }

        try {
            $bucket = $ledger->renameBucket($this->editingId, $this->editing_name);
        } catch (LedgerRejectedException $e) {
            $this->addError('editing_name', $e->getMessage());

            return;
        }

        $this->dispatch('modal-close', name: 'bucket-rename');
        $this->editingId = null;
        $this->editing_name = '';
        $this->toast('เปลี่ยนชื่อเป็น '.$bucket->name.' แล้ว', 'บันทึกเข้าบัญชี '.$ledger->tenant()->badgeLabel());
    }

    public function openArchive(int $bucketId): void
    {
        $this->resetErrorBag();
        $this->resetValidation();
        $this->archivingId = $bucketId;
        $this->dispatch('modal-show', name: 'bucket-archive');
    }

    public function submitArchive(AllocationLedger $ledger): void
    {
        $this->resetErrorBag();
        $this->resetValidation();

        if ($this->archivingId === null) {
            return;
        }

        try {
            $bucket = $ledger->archiveBucket($this->archivingId);
        } catch (LedgerRejectedException $e) {
            $this->addError('archive', $e->getMessage());

            return;
        }

        $this->dispatch('modal-close', name: 'bucket-archive');
        $this->archivingId = null;
        $this->toast('เก็บถาวรกระเป๋า '.$bucket->name.' แล้ว', 'บันทึกเข้าบัญชี '.$ledger->tenant()->badgeLabel());
    }

    public function openFunding(int $bucketId, string $direction, AllocationLedger $ledger): void
    {
        $this->resetErrorBag();
        $this->resetValidation();

        $bucket = $this->find($ledger->buckets(), $bucketId);
        if (! $bucket || $bucket->isArchived() || ! in_array($direction, ['allocate', 'withdraw'], true)) {
            return;
        }

        $this->fundingRequest = $this->issueRequest();
        $this->fundingId = $bucketId;
        $this->funding_direction = $direction;
        $this->funding_amount = '';
        $this->dispatch('modal-show', name: 'bucket-funding');
    }

    public function submitFunding(mixed $request_id = null): void
    {
        $ledger = app(AllocationLedger::class);
        $actor = (int) auth()->id();
        $bucket = (int) $this->fundingId;
        if ($this->writeMoney($request_id, $this->fundingRequest,
            fn () => $ledger->prepareChange($this->funding_direction, $bucket, null, $this->funding_amount, $actor),
            fn () => $this->funding_direction === 'withdraw'
                ? $ledger->withdraw($bucket, $this->funding_amount, $request_id, $actor)
                : $ledger->allocate($bucket, $this->funding_amount, $request_id, $actor),
            fn () => 'funding_amount')) {
            $this->dispatch('modal-close', name: 'bucket-funding');
            $this->fundingId = null;
            $this->funding_amount = '';
        }
    }

    public function openMove(): void
    {
        $this->resetErrorBag();
        $this->resetValidation();
        $this->move_from = '';
        $this->move_to = '';
        $this->moving_amount = '';
        $this->moveRequest = $this->issueRequest();
        $this->dispatch('modal-show', name: 'bucket-move');
    }

    public function submitMove(mixed $request_id = null): void
    {
        $ledger = app(AllocationLedger::class);
        $actor = (int) auth()->id();
        $from = (int) $this->move_from;
        $to = (int) $this->move_to;
        if ($this->writeMoney($request_id, $this->moveRequest,
            fn () => $ledger->prepareChange('move', $from, $to, $this->moving_amount, $actor),
            fn () => $ledger->move($from, $to, $this->moving_amount, $request_id, $actor),
            $this->moveErrorField(...))) {
            $this->dispatch('modal-close', name: 'bucket-move');
            $this->move_from = $this->move_to = $this->moving_amount = '';
        }
    }

    public function closeMoneyForm(string $id): void
    {
        if ($id !== '' && $id === $this->moveRequest) {
            $this->moveRequest = $this->move_from = $this->move_to = $this->moving_amount = '';
        } elseif ($id !== '' && $id === $this->fundingRequest) {
            $this->fundingRequest = $this->funding_amount = '';
            $this->fundingId = null;
        }
    }

    private function moveErrorField(string $reason): string
    {
        return match ($reason) {
            'BUCKET_REQUIRED' => $this->move_from === '' ? 'move_from' : 'move_to',
            'ALLOCATION_SAME_BUCKET', 'BUCKET_NOT_FOUND', 'BUCKET_ARCHIVED' => 'move_to',
            default => 'moving_amount',
        };
    }

    /**
     * @param  list<AllocationBucket>  $buckets
     */
    private function find(array $buckets, int $id): ?AllocationBucket
    {
        foreach ($buckets as $bucket) {
            if ($bucket->id === $id) {
                return $bucket;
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
        $ledger = app(AllocationLedger::class);
        $buckets = $ledger->buckets();
        $summary = $ledger->summary();
        $active = array_values(array_filter($buckets, fn (AllocationBucket $b): bool => ! $b->isArchived()));

        $usage = [];
        try {
            $usage = $ledger->usage();
        } catch (\Throwable) {
            $usage = [];
        }

        $used = [];
        $remaining = [];
        $allocatedTotal = [];
        foreach ($buckets as $bucket) {
            $spent = max(0, (int) ($usage[$bucket->id] ?? 0));
            $used[$bucket->id] = $spent;
            $remaining[$bucket->id] = $bucket->balanceSatang;
            $allocatedTotal[$bucket->id] = $bucket->balanceSatang + $spent;
        }

        $overAllocated = $summary['allocated'] > $summary['real'] ? $summary['allocated'] - $summary['real'] : 0;

        $fundingBucket = $this->fundingId !== null ? $this->find($buckets, $this->fundingId) : null;
        $echo = $this->fundingEcho($fundingBucket, $summary);
        $moveEcho = $this->moveEcho($buckets, $summary);

        $progress = [];
        foreach ($buckets as $bucket) {
            $total = $allocatedTotal[$bucket->id];
            $progress[$bucket->id] = $total > 0
                ? max(0, min(100, (int) round($bucket->balanceSatang / $total * 100)))
                : 0;
        }

        try {
            $history = app(WriteRequests::class)->recent($tenant, true)['changes'];
        } catch (\Throwable) {
            $history = null;
        }

        return view('livewire.ledger.allocations', [
            'history' => $history,
            'tenant' => $tenant,
            'readOnly' => (bool) $tenant->readOnly(),
            'buckets' => $buckets,
            'activeBuckets' => $active,
            'summary' => $summary,
            'progress' => $progress,
            'used' => $used,
            'remaining' => $remaining,
            'allocatedTotal' => $allocatedTotal,
            'overAllocated' => $overAllocated,
            'allocatedPercent' => $summary['real'] > 0 ? min(100, (int) round($summary['allocated'] / $summary['real'] * 100)) : 0,
            'editing' => $this->editingId !== null ? $this->find($buckets, $this->editingId) : null,
            'archiving' => $this->archivingId !== null ? $this->find($buckets, $this->archivingId) : null,
            'fundingBucket' => $fundingBucket,
            'fundingEcho' => $echo,
            'moveEcho' => $moveEcho,
        ]);
    }

    /**
     * Live Gate echo for allocate/withdraw: bucket and unallocated before → after.
     *
     * @param  array{real: int, allocated: int, unallocated: int}  $summary
     * @return array{bucket: string, bucketBefore: string, bucketAfter: string, unallocatedBefore: string, unallocatedAfter: string, valid: bool}
     */
    private function fundingEcho(?AllocationBucket $bucket, array $summary): array
    {
        $result = [
            'bucket' => $bucket?->name ?? '—',
            'bucketBefore' => '—',
            'bucketAfter' => '—',
            'unallocatedBefore' => '—',
            'unallocatedAfter' => '—',
            'valid' => false,
        ];

        if ($bucket === null) {
            return $result;
        }

        $before = $bucket->balanceSatang;
        $unallocatedBefore = $summary['unallocated'];
        $result['bucketBefore'] = Satang::hero($before);
        $result['unallocatedBefore'] = Satang::hero($unallocatedBefore);

        try {
            $amount = Satang::fromDecimalString($this->funding_amount);
        } catch (\InvalidArgumentException) {
            return $result;
        }

        if ($amount <= 0) {
            return $result;
        }

        $delta = $this->funding_direction === 'withdraw' ? -$amount : $amount;
        $result['bucketAfter'] = Satang::hero($before + $delta);
        $result['unallocatedAfter'] = Satang::hero($unallocatedBefore - $delta);
        $result['valid'] = true;

        return $result;
    }

    /**
     * Live Gate echo for moving between buckets: both before → after and total allocated unchanged.
     *
     * @param  list<AllocationBucket>  $buckets
     * @param  array{real: int, allocated: int, unallocated: int}  $summary
     * @return array{from: string, to: string, fromBefore: string, fromAfter: string, toBefore: string, toAfter: string, allocated: string, valid: bool}
     */
    private function moveEcho(array $buckets, array $summary): array
    {
        $result = [
            'from' => '—',
            'to' => '—',
            'fromBefore' => '—',
            'fromAfter' => '—',
            'toBefore' => '—',
            'toAfter' => '—',
            'allocated' => Satang::hero($summary['allocated']),
            'valid' => false,
        ];

        $from = $this->move_from !== '' ? $this->find($buckets, (int) $this->move_from) : null;
        $to = $this->move_to !== '' ? $this->find($buckets, (int) $this->move_to) : null;

        if ($from !== null) {
            $result['from'] = $from->name;
            $result['fromBefore'] = Satang::hero($from->balanceSatang);
        }

        if ($to !== null) {
            $result['to'] = $to->name;
            $result['toBefore'] = Satang::hero($to->balanceSatang);
        }

        try {
            $amount = Satang::fromDecimalString($this->moving_amount);
        } catch (\InvalidArgumentException) {
            return $result;
        }

        if ($amount <= 0 || $from === null || $to === null || $from->id === $to->id) {
            return $result;
        }

        $result['fromAfter'] = Satang::hero($from->balanceSatang - $amount);
        $result['toAfter'] = Satang::hero($to->balanceSatang + $amount);
        $result['valid'] = true;

        return $result;
    }
}
