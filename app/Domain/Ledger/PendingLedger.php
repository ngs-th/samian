<?php

namespace App\Domain\Ledger;

use App\Domain\Ledger\Exceptions\LedgerRejectedException;
use App\Domain\Tenant\Support\TenantContext;
use App\Domain\Tenant\Tenant;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;

/**
 * Tenant-scoped pending receivables/payables and their settlement links
 * (E02-REQ-04..06, 24). All money is integer satang. Reads and writes go
 * through the tenant DB adapter seam with explicit tenant_id scoping.
 */
final class PendingLedger
{
    public function __construct(
        private readonly TenantLedger $ledger,
        private readonly LedgerDatabase $database,
    ) {}

    public function writable(): bool
    {
        $tenant = app(TenantContext::class)->current();

        return $tenant instanceof Tenant && ! $tenant->readOnly() && ! $tenant->isSuspended();
    }

    private static function items(Connection $db, string $tenantId): Builder
    {
        return $db->table('pending_items as p')->where('p.tenant_id', $tenantId)
            ->leftJoin('counterparties as c', fn ($join) => $join->on('c.id', 'p.counterparty_id')->on('c.tenant_id', 'p.tenant_id'))
            ->select('p.*', 'c.name as counterparty_name');
    }

    /** @return list<PendingItem> */
    public function all(): array
    {
        return $this->read(static fn (Connection $db, string $tenantId) => self::items($db, $tenantId)
            ->orderByRaw("CASE WHEN p.status IN ('pending','partially_settled') THEN 0 ELSE 1 END")
            ->orderBy('p.due_date')->orderBy('p.id')->get()->map(self::itemFromRow(...))->all());
    }

    public function find(int $id): ?PendingItem
    {
        $row = $this->read(static fn (Connection $db, string $tenantId) => self::items($db, $tenantId)->where('p.id', $id)->first());

        return $row ? self::itemFromRow($row) : null;
    }

    public static function requireItem(Connection $db, string $tenantId, int $id): PendingItem
    {
        $row = self::items($db, $tenantId)->where('p.id', $id)->first();
        if (! $row) {
            throw new LedgerRejectedException('PENDING_NOT_FOUND', 'ไม่พบรายการนี้ในบัญชีของคุณ');
        }

        return self::itemFromRow($row);
    }

    /** @return list<PendingSettlement> */
    public function settlementsOf(int $pendingItemId): array
    {
        return $this->read(static fn (Connection $db, string $tenantId) => $db->table('pending_settlements as s')
            ->join('ledger_transactions as l', fn ($join) => $join->on('l.id', 's.transaction_id')->on('l.tenant_id', 's.tenant_id'))
            ->where('s.tenant_id', $tenantId)->where('s.pending_item_id', $pendingItemId)
            ->select('s.*', 'l.account_name')->orderByDesc('s.effective_date')->orderByDesc('s.id')
            ->get()->map(self::hydrateSettlement(...))->all());
    }

    public function reversalPreview(int $transactionId): ?array
    {
        return $this->read(static function (Connection $db, string $tenantId) use ($transactionId) {
            $link = $db->table('pending_settlements')->where('tenant_id', $tenantId)
                ->where('transaction_id', $transactionId)->where('status', 'confirmed')->first();
            if (! $link) {
                return null;
            }
            $item = self::requireItem($db, $tenantId, $link->pending_item_id);

            return ['item' => $item, 'remaining' => $item->remainingSatang() + $link->cash_satang + $link->wht_satang];
        });
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public function create(array $input): PendingItem
    {
        $data = $this->prepareInput($input);

        return $this->write(function (Connection $c, Tenant $t) use ($data): PendingItem {
            $this->assertCounterparty($c, $t->id, (int) $data['counterparty_id']);
            $now = now()->toIso8601String();
            $id = $c->table('pending_items')->insertGetId([
                'tenant_id' => $t->id,
                'direction' => $data['direction'],
                'counterparty_id' => $data['counterparty_id'],
                'amount_satang' => $data['amount_satang'],
                'settled_satang' => 0,
                'expected_wht_satang' => $data['expected_wht_satang'],
                'due_date' => $data['due_date'],
                'status' => PendingItem::STATUS_PENDING,
                'description' => $data['description'],
                'reference_code' => $data['reference_code'],
                'source' => PendingItem::SOURCE_MANUAL,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            return self::requireItem($c, $t->id, (int) $id);
        });
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public function update(int $id, array $input): PendingItem
    {
        $data = $this->prepareInput($input);

        return $this->write(function (Connection $c, Tenant $t) use ($id, $data): PendingItem {
            $current = self::requireItem($c, $t->id, $id);

            if (! $current->isOpen()) {
                throw new LedgerRejectedException('PENDING_NOT_EDITABLE', 'รายการนี้ชำระหรือยกเลิกแล้ว แก้ไขไม่ได้');
            }

            if ($data['amount_satang'] < $current->settledSatang) {
                throw new LedgerRejectedException(
                    'PENDING_AMOUNT_BELOW_SETTLED',
                    'ยอดเต็มต้องไม่ต่ำกว่า '.Satang::hero($current->settledSatang).' ที่ชำระแล้ว',
                );
            }

            if ($current->settledSatang > 0) {
                if ($data['direction'] !== $current->direction) {
                    throw new LedgerRejectedException('PENDING_DIRECTION_LOCKED', 'ชำระบางส่วนแล้ว เปลี่ยนรอรับ/รอจ่ายไม่ได้');
                }
                if ($data['counterparty_id'] !== $current->counterpartyId) {
                    throw new LedgerRejectedException('PENDING_COUNTERPARTY_LOCKED', 'ชำระบางส่วนแล้ว เปลี่ยนคู่ค้าไม่ได้');
                }
            } else {
                $this->assertCounterparty($c, $t->id, (int) $data['counterparty_id']);
            }

            $c->table('pending_items')->where('tenant_id', $t->id)->where('id', $id)->update([
                'direction' => $data['direction'],
                'counterparty_id' => $data['counterparty_id'],
                'amount_satang' => $data['amount_satang'],
                'expected_wht_satang' => $data['expected_wht_satang'],
                'due_date' => $data['due_date'],
                'description' => $data['description'],
                'reference_code' => $data['reference_code'],
                'status' => $data['amount_satang'] === $current->settledSatang ? 'settled' : $current->status,
                'updated_at' => now()->toIso8601String(),
            ]);

            return self::requireItem($c, $t->id, $id);
        });
    }

    public function cancel(int $id): PendingItem
    {
        return $this->write(function (Connection $c, Tenant $t) use ($id): PendingItem {
            $current = self::requireItem($c, $t->id, $id);

            if ($current->status === PendingItem::STATUS_CANCELLED) {
                return $current;
            }
            if ($current->status === PendingItem::STATUS_SETTLED) {
                throw new LedgerRejectedException('PENDING_SETTLED_CANNOT_CANCEL', 'รายการชำระครบแล้ว ยกเลิกไม่ได้');
            }

            $c->table('pending_items')->where('tenant_id', $t->id)->where('id', $id)->update([
                'status' => PendingItem::STATUS_CANCELLED,
                'updated_at' => now()->toIso8601String(),
            ]);

            return self::requireItem($c, $t->id, $id);
        });
    }

    private function parseTax(mixed $raw, string $label): ?int
    {
        if ($raw === null) {
            return null;
        }
        $text = trim((string) $raw);
        if ($text === '') {
            return null;
        }

        try {
            $satang = Satang::fromDecimalString($text);
        } catch (\InvalidArgumentException $e) {
            throw new LedgerRejectedException($label.'_'.$e->getMessage(), 'ยอด '.$label.' ไม่ถูกต้อง');
        }
        if ($satang < 0) {
            throw new LedgerRejectedException($label.'_NEGATIVE', 'ยอด '.$label.' ต้องไม่ติดลบ');
        }

        return $satang;
    }

    private function normalizeDate(string $date): string
    {
        $date = trim($date);
        if ($date === '') {
            throw new LedgerRejectedException('DATE_REQUIRED', 'กรุณาเลือกวันครบกำหนด');
        }
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if (! $parsed || $parsed->format('Y-m-d') !== $date) {
            throw new LedgerRejectedException('DATE_INVALID', 'วันที่ไม่ถูกต้อง');
        }

        return $date;
    }

    private function normalizeDescription(string $description): string
    {
        $clean = trim(preg_replace('/\s+/u', ' ', $description) ?? '');
        if (mb_strlen($clean) > 200) {
            throw new LedgerRejectedException('DESCRIPTION_TOO_LONG', 'หมายเหตุต้องไม่เกิน 200 ตัวอักษร');
        }

        return $clean;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function prepareInput(array $input): array
    {
        foreach (['amount', 'expected_wht'] as $field) {
            if (! is_string($input[$field] ?? '') && ! is_int($input[$field])) {
                throw new LedgerRejectedException('PENDING_AMOUNT_INVALID', 'ยอดเงินไม่ถูกต้อง');
            }
        }
        $direction = $input['direction'] ?? '';
        foreach (['due_date', 'description', 'reference_code'] as $name) {
            if (! is_string($input[$name] ?? '')) {
                throw new LedgerRejectedException('PENDING_INVALID', 'ข้อมูลรายการค้างไม่ถูกต้อง');
            }
        }
        if (! in_array($direction, PendingItem::DIRECTIONS, true)) {
            throw new LedgerRejectedException('PENDING_DIRECTION_INVALID', 'กรุณาเลือกรอรับหรือรอจ่าย');
        }

        $counterpartyId = filter_var($input['counterparty_id'] ?? null, FILTER_VALIDATE_INT);
        if ($counterpartyId <= 0 || (! is_int($input['counterparty_id']) && ! is_string($input['counterparty_id']))) {
            throw new LedgerRejectedException('PENDING_COUNTERPARTY_REQUIRED', 'กรุณาเลือกคู่ค้า');
        }

        try {
            $amount = Satang::fromDecimalString(trim((string) ($input['amount'] ?? '')));
        } catch (\InvalidArgumentException $e) {
            throw new LedgerRejectedException('PENDING_'.$e->getMessage(), 'ยอดเงินไม่ถูกต้อง');
        }
        if ($amount <= 0) {
            throw new LedgerRejectedException('PENDING_AMOUNT_MUST_BE_POSITIVE', 'ยอดเงินต้องมากกว่า ฿ 0.00');
        }

        $expectedWht = $this->parseTax($input['expected_wht'] ?? null, 'WHT');
        if ($expectedWht !== null && $expectedWht >= $amount) {
            throw new LedgerRejectedException('PENDING_EXPECTED_WHT_TOO_LARGE', 'ภาษีต้องน้อยกว่ายอดเต็ม');
        }

        $dueDate = $this->normalizeDate((string) ($input['due_date'] ?? ''));
        $description = $this->normalizeDescription((string) ($input['description'] ?? ''));
        $referenceCode = $this->normalizeDescription((string) ($input['reference_code'] ?? ''));
        if (mb_strlen($referenceCode) > 40) {
            throw new LedgerRejectedException('PENDING_REFERENCE_TOO_LONG', 'อ้างอิงต้องไม่เกิน 40 ตัวอักษร');
        }

        return [
            'direction' => $direction,
            'counterparty_id' => $counterpartyId,
            'amount_satang' => $amount,
            'expected_wht_satang' => $expectedWht,
            'due_date' => $dueDate,
            'description' => $description,
            'reference_code' => $referenceCode,
        ];
    }

    private function assertWritable(): void
    {
        if (! $this->writable()) {
            $tenant = app(TenantContext::class)->current();
            if ($tenant instanceof Tenant && $tenant->isSuspended()) {
                throw new LedgerRejectedException('TENANT_SUSPENDED', 'บัญชีนี้ถูกพักการใช้งานชั่วคราว แก้ไขรายการไม่ได้');
            }
            throw new LedgerRejectedException('TENANT_READ_ONLY', 'บัญชีนี้อยู่ในโหมดอ่านอย่างเดียว แก้ไขรายการไม่ได้');
        }
    }

    private function assertCounterparty(Connection $connection, string $tenantId, int $counterpartyId): void
    {
        $row = $connection->table('counterparties')
            ->where('tenant_id', $tenantId)
            ->where('id', $counterpartyId)
            ->first();

        if ($row === null) {
            throw new LedgerRejectedException('COUNTERPARTY_NOT_FOUND', 'ไม่พบคู่ค้านี้ในบัญชีของคุณ');
        }
        if ((string) $row->status === 'archived') {
            throw new LedgerRejectedException('COUNTERPARTY_ARCHIVED', 'คู่ค้านี้เก็บถาวรแล้ว เลือกผูกกับรายการใหม่ไม่ได้');
        }
    }

    private static function itemFromRow(object $row): PendingItem
    {
        return new PendingItem(
            id: (int) $row->id,
            tenantId: (string) $row->tenant_id,
            direction: (string) $row->direction,
            counterpartyId: $row->counterparty_id,
            counterpartyName: (string) ($row->counterparty_name ?? ''),
            amountSatang: (int) $row->amount_satang,
            settledSatang: (int) $row->settled_satang,
            expectedWhtSatang: $row->expected_wht_satang,
            dueDate: (string) $row->due_date,
            status: (string) $row->status,
            description: (string) $row->description,
            referenceCode: (string) $row->reference_code,
            source: $row->source !== null ? (string) $row->source : PendingItem::SOURCE_MANUAL,
            recurringBillId: $row->recurring_bill_id !== null ? (int) $row->recurring_bill_id : null,
            periodYear: $row->period_year !== null ? (int) $row->period_year : null,
            periodMonth: $row->period_month !== null ? (int) $row->period_month : null,
            createdAt: $row->created_at !== null ? (string) $row->created_at : null,
            updatedAt: $row->updated_at !== null ? (string) $row->updated_at : null,
        );
    }

    private static function hydrateSettlement(object $row): PendingSettlement
    {
        return new PendingSettlement(
            id: (int) $row->id,
            tenantId: (string) $row->tenant_id,
            pendingItemId: (int) $row->pending_item_id,
            transactionId: (int) $row->transaction_id,
            cashSatang: (int) $row->cash_satang,
            whtSatang: (int) $row->wht_satang,
            vatSatang: $row->vat_satang !== null ? (int) $row->vat_satang : null,
            effectiveDate: (string) $row->effective_date,
            status: (string) $row->status,
            accountName: $row->account_name,
            createdAt: $row->created_at !== null ? (string) $row->created_at : null,
        );
    }

    /**
     * @template T
     *
     * @param  \Closure(Connection, string): T  $callback
     * @return T
     */
    private function read(\Closure $callback): mixed
    {
        $tenant = $this->ledger->tenant();
        $connection = $this->database->connection((string) $tenant->dbPath);

        try {
            return $callback($connection, $tenant->id);
        } finally {
            $this->database->purge();
        }
    }

    /**
     * @template T
     *
     * @param  \Closure(Connection, Tenant): T  $callback
     * @return T
     */
    private function write(\Closure $callback): mixed
    {
        $this->assertWritable();
        $tenant = $this->ledger->tenant();
        $connection = $this->database->connection((string) $tenant->dbPath);

        try {
            return $connection->transaction(fn () => $callback($connection, $tenant));
        } finally {
            $this->database->purge();
        }
    }
}
