<?php

namespace App\Domain\Ledger;

use App\Domain\Ledger\Exceptions\LedgerRejectedException;
use App\Domain\Tenant\Support\TenantContext;
use App\Domain\Tenant\Tenant;
use Illuminate\Database\Connection;

/**
 * Tenant-scoped CRUD and active toggle for recurring expense schedules
 * (E02-REQ-07, INV-1, INV-2). All money is integer satang and every query
 * binds the verified tenant_id of the currently opened tenant database.
 */
final class RecurringScheduleLedger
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

    /** @return list<RecurringSchedule> */
    public function all(): array
    {
        return $this->read(static fn (Connection $db, string $tenantId): array => $db->table('recurring_schedules')
            ->where('tenant_id', $tenantId)
            ->orderBy('id')
            ->get()
            ->map(self::hydrate(...))
            ->all());
    }

    public function find(int $id): ?RecurringSchedule
    {
        return $this->read(static fn (Connection $db, string $tenantId): ?RecurringSchedule => self::firstOrNull($db, $tenantId, $id));
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public function create(array $input): RecurringSchedule
    {
        $data = $this->prepare($input);

        return $this->write(static function (Connection $db, Tenant $tenant) use ($data): RecurringSchedule {
            self::assertCounterparty($db, $tenant->id, $data['counterparty_id']);
            $now = now()->toIso8601String();
            $id = $db->table('recurring_schedules')->insertGetId([
                'tenant_id' => $tenant->id,
                'name' => $data['name'],
                'name_key' => self::nameKey($data['name']),
                'amount_satang' => $data['amount_satang'],
                'is_end_of_month' => $data['is_end_of_month'],
                'day_of_month' => $data['day_of_month'],
                'counterparty_id' => $data['counterparty_id'],
                'active' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            return self::firstOrNull($db, $tenant->id, (int) $id)
                ?? throw new LedgerRejectedException('RECURRING_SAVE_FAILED', 'บันทึกบิลประจำไม่สำเร็จ');
        });
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public function update(int $id, array $input): RecurringSchedule
    {
        $data = $this->prepare($input);

        return $this->write(static function (Connection $db, Tenant $tenant) use ($id, $data): RecurringSchedule {
            $current = self::firstOrNull($db, $tenant->id, $id);
            if ($current === null) {
                throw new LedgerRejectedException('RECURRING_NOT_FOUND', 'ไม่พบบิลประจำนี้ในบัญชีของคุณ');
            }

            // Keep an archived counterparty only when it is the one already
            // linked to this schedule (same exception as LedgerWriter.php:845).
            $existingLink = $data['counterparty_id'] !== null
                && $data['counterparty_id'] === $current->counterpartyId;
            self::assertCounterparty($db, $tenant->id, $data['counterparty_id'], $existingLink);
            $db->table('recurring_schedules')->where('tenant_id', $tenant->id)->where('id', $id)->update([
                'name' => $data['name'],
                'name_key' => self::nameKey($data['name']),
                'amount_satang' => $data['amount_satang'],
                'is_end_of_month' => $data['is_end_of_month'],
                'day_of_month' => $data['day_of_month'],
                'counterparty_id' => $data['counterparty_id'],
                'updated_at' => now()->toIso8601String(),
            ]);

            return self::firstOrNull($db, $tenant->id, $id)
                ?? throw new LedgerRejectedException('RECURRING_SAVE_FAILED', 'บันทึกบิลประจำไม่สำเร็จ');
        });
    }

    public function toggle(int $id, bool $active): RecurringSchedule
    {
        return $this->write(static function (Connection $db, Tenant $tenant) use ($id, $active): RecurringSchedule {
            $current = self::firstOrNull($db, $tenant->id, $id);
            if ($current === null) {
                throw new LedgerRejectedException('RECURRING_NOT_FOUND', 'ไม่พบบิลประจำนี้ในบัญชีของคุณ');
            }
            if ($current->active !== $active) {
                $db->table('recurring_schedules')->where('tenant_id', $tenant->id)->where('id', $id)->update([
                    'active' => $active ? 1 : 0,
                    'updated_at' => now()->toIso8601String(),
                ]);
            }

            return self::firstOrNull($db, $tenant->id, $id) ?? $current;
        });
    }

    private static function assertCounterparty(Connection $db, string $tenantId, ?int $counterpartyId, bool $existingLink = false): void
    {
        if ($counterpartyId === null) {
            return;
        }
        $row = $db->table('counterparties')->where('tenant_id', $tenantId)->where('id', $counterpartyId)->first();
        if ($row === null) {
            throw new LedgerRejectedException('COUNTERPARTY_NOT_FOUND', 'ไม่พบคู่ค้านี้ในบัญชีของคุณ');
        }
        if (! $existingLink && (string) $row->status === 'archived') {
            throw new LedgerRejectedException('COUNTERPARTY_ARCHIVED', 'คู่ค้านี้เก็บถาวรแล้ว เลือกผูกกับบิลประจำใหม่ไม่ได้');
        }
    }

    private static function firstOrNull(Connection $db, string $tenantId, int $id): ?RecurringSchedule
    {
        $row = $db->table('recurring_schedules')->where('tenant_id', $tenantId)->where('id', $id)->first();

        return $row ? self::hydrate($row) : null;
    }

    private static function hydrate(object $row): RecurringSchedule
    {
        return new RecurringSchedule(
            name: (string) $row->name,
            amountSatang: (int) $row->amount_satang,
            isEndOfMonth: (int) $row->is_end_of_month === 1,
            dayOfMonth: (int) $row->day_of_month,
            counterpartyId: $row->counterparty_id !== null ? (int) $row->counterparty_id : null,
            active: (int) $row->active === 1,
            id: (int) $row->id,
        );
    }

    private static function nameKey(string $name): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $name) ?? ''));
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{name: string, amount_satang: int, is_end_of_month: int, day_of_month: int, counterparty_id: ?int}
     */
    private function prepare(array $input): array
    {
        $name = trim(preg_replace('/\s+/u', ' ', (string) ($input['name'] ?? '')) ?? '');
        if ($name === '') {
            throw new LedgerRejectedException('RECURRING_NAME_REQUIRED', 'กรุณาใส่ชื่อรายการ');
        }
        if (mb_strlen($name) > RecurringSchedule::MAX_NAME_LENGTH) {
            throw new LedgerRejectedException('RECURRING_NAME_TOO_LONG', 'ชื่อรายการต้องไม่เกิน 200 ตัวอักษร');
        }

        try {
            $amount = Satang::fromDecimalString(trim((string) ($input['amount'] ?? '')));
        } catch (\InvalidArgumentException $e) {
            throw new LedgerRejectedException('RECURRING_'.$e->getMessage(), 'ยอดเงินไม่ถูกต้อง');
        }
        if ($amount <= 0) {
            throw new LedgerRejectedException('RECURRING_AMOUNT_MUST_BE_POSITIVE', 'ยอดเงินต้องมากกว่า ฿ 0.00');
        }

        $mode = (string) ($input['repeat_mode'] ?? 'day');
        $isEndOfMonth = match ($mode) {
            'end_of_month' => 1,
            'day' => 0,
            default => throw new LedgerRejectedException('RECURRING_MODE_INVALID', 'กรุณาเลือกรอบรายเดือน'),
        };

        $day = 1;
        if ($isEndOfMonth === 0) {
            $rawDay = trim((string) ($input['day_of_month'] ?? ''));
            if (preg_match('/^\d+$/', $rawDay) !== 1) {
                throw new LedgerRejectedException('RECURRING_DAY_INVALID', 'วันที่ของเดือนต้องเป็นจำนวนเต็ม 1–31');
            }
            $day = (int) $rawDay;
            if ($day < 1 || $day > 31) {
                throw new LedgerRejectedException('RECURRING_DAY_INVALID', 'วันที่ของเดือนต้องอยู่ระหว่าง 1–31');
            }
        }

        $counterparty = filter_var($input['counterparty_id'] ?? null, FILTER_VALIDATE_INT);
        if ($counterparty === false || $counterparty <= 0) {
            $counterparty = null;
        }

        return [
            'name' => $name,
            'amount_satang' => $amount,
            'is_end_of_month' => $isEndOfMonth,
            'day_of_month' => $day,
            'counterparty_id' => $counterparty,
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

    /** @template T @param \Closure(Connection, string): T $callback @return T */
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

    /** @template T @param \Closure(Connection, Tenant): T $callback @return T */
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
