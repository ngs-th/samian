<?php

namespace App\Domain\Ledger;

use App\Domain\Ledger\Exceptions\LedgerRejectedException;
use App\Domain\Tenant\Support\TenantContext;
use App\Domain\Tenant\Tenant;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;

/**
 * Allocation buckets for a tenant (E01-REQ-10/11, AD-11). Buckets live in
 * their own table and never change FinancialAccount balances or real totals:
 * allocated = sum of active bucket balances, unallocated = real total -
 * allocated. Every write runs in one IMMEDIATE transaction via LedgerDatabase.
 */
final class AllocationLedger
{
    private const ONBOARDING_KEY = 'onboarding_completed_at';

    public function __construct(
        private readonly TenantContext $context,
        private readonly LedgerDatabase $database,
    ) {}

    /**
     * @return list<AllocationBucket>
     */
    public function buckets(?Tenant $tenant = null): array
    {
        $tenant = $this->tenant($tenant);

        try {
            $connection = $this->database->connection($tenant->dbPath);

            if (! $connection->getSchemaBuilder()->hasTable('allocation_buckets')) {
                return [];
            }

            return $connection->table('allocation_buckets')
                ->where('tenant_id', $tenant->id)
                ->orderByRaw("CASE WHEN status = 'archived' THEN 1 ELSE 0 END")
                ->orderBy('id')
                ->get()
                ->map(fn (object $row): AllocationBucket => $this->hydrate($row))
                ->all();
        } finally {
            $this->database->purge();
        }
    }

    /**
     * @return list<AllocationBucket>
     */
    public function activeBuckets(): array
    {
        return array_values(array_filter($this->buckets(), fn (AllocationBucket $b): bool => ! $b->isArchived()));
    }

    /**
     * @return array{real: int, allocated: int, unallocated: int}
     */
    public function summary(?Tenant $tenant = null): array
    {
        $tenant = $this->tenant($tenant);

        try {
            $connection = $this->database->connection($tenant->dbPath);

            return $this->summaryFrom($connection, $tenant->id);
        } finally {
            $this->database->purge();
        }
    }

    public function createBucket(string $name): AllocationBucket
    {
        $tenant = $this->tenant();

        return $this->runInTransaction(function (Connection $connection) use ($tenant, $name): AllocationBucket {
            $this->ensureOnboarded($connection, $tenant->id);
            $clean = $this->normalizeName($name);
            $this->assertNameAvailable($connection, $tenant->id, $clean, null);

            $now = now()->toIso8601String();

            try {
                $id = $connection->table('allocation_buckets')->insertGetId([
                    'tenant_id' => $tenant->id,
                    'name' => $clean,
                    'name_key' => $this->nameKey($clean),
                    'balance_satang' => 0,
                    'status' => 'active',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            } catch (QueryException $e) {
                if ($connection->getDriverName() === 'sqlite' && str_contains($e->getMessage(), 'UNIQUE constraint failed')) {
                    throw new LedgerRejectedException('BUCKET_NAME_DUPLICATE', 'มีชื่อกระเป๋านี้อยู่แล้วในบัญชีนี้');
                }

                throw $e;
            }

            return $this->findOwned($connection, $tenant->id, (int) $id);
        });
    }

    public function renameBucket(int $bucketId, string $newName): AllocationBucket
    {
        $tenant = $this->tenant();

        return $this->runInTransaction(function (Connection $connection) use ($tenant, $bucketId, $newName): AllocationBucket {
            $bucket = $this->findOwned($connection, $tenant->id, $bucketId);
            if ($bucket->isArchived()) {
                throw new LedgerRejectedException('BUCKET_ARCHIVED', 'กระเป๋านี้เก็บถาวรแล้ว แก้ไขไม่ได้');
            }

            $clean = $this->normalizeName($newName);
            $this->assertNameAvailable($connection, $tenant->id, $clean, $bucketId);

            $connection->table('allocation_buckets')
                ->where('tenant_id', $tenant->id)
                ->where('id', $bucketId)
                ->update([
                    'name' => $clean,
                    'name_key' => $this->nameKey($clean),
                    'updated_at' => now()->toIso8601String(),
                ]);

            return $this->findOwned($connection, $tenant->id, $bucketId);
        });
    }

    public function archiveBucket(int $bucketId): AllocationBucket
    {
        $tenant = $this->tenant();

        return $this->runInTransaction(function (Connection $connection) use ($tenant, $bucketId): AllocationBucket {
            $bucket = $this->findOwned($connection, $tenant->id, $bucketId);

            if ($bucket->isArchived()) {
                throw new LedgerRejectedException('BUCKET_ALREADY_ARCHIVED', 'กระเป๋านี้เก็บถาวรแล้ว');
            }

            if ($bucket->balanceSatang !== 0) {
                throw new LedgerRejectedException('BUCKET_BALANCE_NOT_ZERO', 'เก็บถาวรได้เฉพาะกระเป๋าที่ยอดเป็น ฿ 0.00 เท่านั้น');
            }

            $now = now()->toIso8601String();
            $connection->table('allocation_buckets')
                ->where('tenant_id', $tenant->id)
                ->where('id', $bucketId)
                ->update([
                    'status' => 'archived',
                    'archived_at' => $now,
                    'updated_at' => $now,
                ]);

            return $this->findOwned($connection, $tenant->id, $bucketId);
        });
    }

    /**
     * Move money from unallocated into a bucket. Never touches real accounts.
     */
    public function allocate(int $bucketId, string $amount): AllocationBucket
    {
        $tenant = $this->tenant();

        return $this->runInTransaction(function (Connection $connection) use ($tenant, $bucketId, $amount): AllocationBucket {
            $bucket = $this->findOwned($connection, $tenant->id, $bucketId);
            if ($bucket->isArchived()) {
                throw new LedgerRejectedException('BUCKET_ARCHIVED', 'กระเป๋านี้เก็บถาวรแล้ว แก้ไขไม่ได้');
            }

            $satang = $this->parsePositiveAmount($amount);
            $summary = $this->summaryFrom($connection, $tenant->id);

            if ($satang > $summary['unallocated']) {
                throw new LedgerRejectedException('ALLOCATION_INSUFFICIENT_UNALLOCATED', 'ยอดที่ยังไม่จัดสรรไม่พอสำหรับจำนวนนี้');
            }

            $this->setBalance($connection, $tenant->id, $bucketId, $bucket->balanceSatang + $satang);

            return $this->findOwned($connection, $tenant->id, $bucketId);
        });
    }

    /**
     * Move money from a bucket back to unallocated.
     */
    public function withdraw(int $bucketId, string $amount): AllocationBucket
    {
        $tenant = $this->tenant();

        return $this->runInTransaction(function (Connection $connection) use ($tenant, $bucketId, $amount): AllocationBucket {
            $bucket = $this->findOwned($connection, $tenant->id, $bucketId);
            if ($bucket->isArchived()) {
                throw new LedgerRejectedException('BUCKET_ARCHIVED', 'กระเป๋านี้เก็บถาวรแล้ว แก้ไขไม่ได้');
            }

            $satang = $this->parsePositiveAmount($amount);

            if ($satang > $bucket->balanceSatang) {
                throw new LedgerRejectedException('ALLOCATION_INSUFFICIENT_BUCKET', 'ยอดในกระเป๋าไม่พอสำหรับการดึงคืน');
            }

            $this->setBalance($connection, $tenant->id, $bucketId, $bucket->balanceSatang - $satang);

            return $this->findOwned($connection, $tenant->id, $bucketId);
        });
    }

    /**
     * Move money between two active buckets; total allocated stays the same.
     */
    public function move(int $fromId, int $toId, string $amount): void
    {
        $tenant = $this->tenant();

        $this->runInTransaction(function (Connection $connection) use ($tenant, $fromId, $toId, $amount): void {
            if ($fromId === $toId) {
                throw new LedgerRejectedException('ALLOCATION_SAME_BUCKET', 'กรุณาเลือกกระเป๋าต้นทางและปลายทางที่ต่างกัน');
            }

            $from = $this->findOwned($connection, $tenant->id, $fromId);
            $to = $this->findOwned($connection, $tenant->id, $toId);

            if ($from->isArchived() || $to->isArchived()) {
                throw new LedgerRejectedException('BUCKET_ARCHIVED', 'กระเป๋านี้เก็บถาวรแล้ว แก้ไขไม่ได้');
            }

            $satang = $this->parsePositiveAmount($amount);

            if ($satang > $from->balanceSatang) {
                throw new LedgerRejectedException('ALLOCATION_INSUFFICIENT_BUCKET', 'ยอดในกระเป๋าต้นทางไม่พอสำหรับการย้าย');
            }

            $this->setBalance($connection, $tenant->id, $fromId, $from->balanceSatang - $satang);
            $this->setBalance($connection, $tenant->id, $toId, $to->balanceSatang + $satang);
        });
    }

    public function tenant(?Tenant $tenant = null): Tenant
    {
        $tenant ??= $this->context->current();

        if (! $tenant instanceof Tenant || $tenant->dbPath === null) {
            throw new LedgerRejectedException('TENANT_UNAVAILABLE', 'ไม่พบบัญชีนี้ในเซสชัน');
        }

        return $tenant;
    }

    /**
     * @template T
     *
     * @param  callable(Connection): T  $callback
     * @return T
     */
    private function runInTransaction(callable $callback): mixed
    {
        $tenant = $this->tenant();

        if ($tenant->isSuspended()) {
            throw new LedgerRejectedException('TENANT_SUSPENDED', 'บัญชีนี้ถูกพักการใช้งานชั่วคราว แก้ไขรายการไม่ได้');
        }

        if ($tenant->readOnly()) {
            throw new LedgerRejectedException('TENANT_READ_ONLY', 'บัญชีนี้อยู่ในโหมดอ่านอย่างเดียว แก้ไขรายการไม่ได้');
        }

        try {
            $connection = $this->database->connection($tenant->dbPath);

            return $connection->transaction(fn () => $callback($connection));
        } finally {
            $this->database->purge();
        }
    }

    /**
     * Per-bucket used amount (`ใช้แล้ว`) from confirmed expense entries tagged
     * with the bucket; reversals of those expenses add back. Keys are ids.
     *
     * @return array<int, int>
     */
    public function usage(?Tenant $tenant = null): array
    {
        $tenant = $this->tenant($tenant);

        try {
            $connection = $this->database->connection($tenant->dbPath);

            return $this->usageFrom($connection, $tenant->id);
        } finally {
            $this->database->purge();
        }
    }

    /**
     * @return array<int, int>
     */
    private function usageFrom(Connection $connection, string $tenantId): array
    {
        if (! $connection->getSchemaBuilder()->hasTable('ledger_transactions')) {
            return [];
        }

        $rows = $connection->table('ledger_transactions')
            ->where('tenant_id', $tenantId)
            ->whereNotNull('bucket_id')
            ->where(function ($w): void {
                $w->where('kind', LedgerTransaction::KIND_EXPENSE)
                    ->orWhere('kind', LedgerTransaction::KIND_REVERSAL);
            })
            ->get(['bucket_id', 'kind', 'amount_satang']);

        $used = [];
        foreach ($rows as $row) {
            $bucketId = (int) $row->bucket_id;
            $delta = (string) $row->kind === LedgerTransaction::KIND_EXPENSE
                ? (int) $row->amount_satang
                : -(int) $row->amount_satang;
            $used[$bucketId] = ($used[$bucketId] ?? 0) + $delta;
        }

        return $used;
    }

    /**
     * allocated = every active bucket's original plan (remaining + used), so
     * spending from a bucket does not silently free up plan money; unallocated
     * stays real - allocated.
     *
     * @return array{real: int, allocated: int, unallocated: int}
     */
    private function summaryFrom(Connection $connection, string $tenantId): array
    {
        $real = 0;
        if ($connection->getSchemaBuilder()->hasTable('financial_accounts')) {
            $real = (int) $connection->table('financial_accounts')
                ->where('tenant_id', $tenantId)
                ->where('status', '!=', 'closed')
                ->sum('balance_satang');
        }

        $allocated = 0;
        if ($connection->getSchemaBuilder()->hasTable('allocation_buckets')) {
            $used = $this->usageFrom($connection, $tenantId);
            foreach ($connection->table('allocation_buckets')
                ->where('tenant_id', $tenantId)
                ->where('status', '!=', 'archived')
                ->get(['id', 'balance_satang']) as $bucket) {
                $allocated += (int) $bucket->balance_satang + max(0, (int) ($used[(int) $bucket->id] ?? 0));
            }
        }

        return [
            'real' => $real,
            'allocated' => $allocated,
            'unallocated' => $real - $allocated,
        ];
    }

    private function ensureOnboarded(Connection $connection, string $tenantId): void
    {
        if (! $connection->getSchemaBuilder()->hasTable('tenant_settings')
            || ! $connection->table('tenant_settings')
                ->where('tenant_id', $tenantId)
                ->where('key', self::ONBOARDING_KEY)
                ->exists()) {
            throw new LedgerRejectedException('ONBOARDING_REQUIRED', 'กรุณาตั้งค่าเริ่มต้นบัญชีก่อน');
        }
    }

    private function parsePositiveAmount(string $amount): int
    {
        try {
            $satang = Satang::fromDecimalString($amount);
        } catch (\InvalidArgumentException $e) {
            throw new LedgerRejectedException($e->getMessage(), match ($e->getMessage()) {
                'AMOUNT_TOO_MANY_DECIMALS' => 'ยอดเงินมีทศนิยมได้ไม่เกิน 2 ตำแหน่ง',
                'AMOUNT_OVERFLOW' => 'ยอดเงินเกินจำนวนสูงสุดที่รองรับ',
                default => 'กรุณากรอกยอดเงินเป็นตัวเลข',
            });
        }

        if ($satang <= 0) {
            throw new LedgerRejectedException('AMOUNT_MUST_BE_POSITIVE', 'จำนวนเงินต้องมากกว่า ฿ 0.00');
        }

        return $satang;
    }

    private function setBalance(Connection $connection, string $tenantId, int $bucketId, int $balance): void
    {
        $connection->table('allocation_buckets')
            ->where('tenant_id', $tenantId)
            ->where('id', $bucketId)
            ->update([
                'balance_satang' => $balance,
                'updated_at' => now()->toIso8601String(),
            ]);
    }

    private function findOwned(Connection $connection, string $tenantId, int $bucketId): AllocationBucket
    {
        $row = $connection->table('allocation_buckets')
            ->where('tenant_id', $tenantId)
            ->where('id', $bucketId)
            ->first();

        if ($row === null) {
            throw new LedgerRejectedException('BUCKET_NOT_FOUND', 'ไม่พบกระเป๋านี้ในบัญชีของคุณ');
        }

        return $this->hydrate($row);
    }

    private function normalizeName(string $name): string
    {
        $clean = trim(preg_replace('/\s+/u', ' ', $name) ?? '');

        if ($clean === '') {
            throw new LedgerRejectedException('BUCKET_NAME_REQUIRED', 'กรุณากรอกชื่อกระเป๋า');
        }

        if (mb_strlen($clean) > 80) {
            throw new LedgerRejectedException('BUCKET_NAME_TOO_LONG', 'ชื่อกระเป๋าต้องไม่เกิน 80 ตัวอักษร');
        }

        return $clean;
    }

    private function nameKey(string $name): string
    {
        return mb_strtolower($name);
    }

    private function assertNameAvailable(Connection $connection, string $tenantId, string $name, ?int $exceptId): void
    {
        $query = $connection->table('allocation_buckets')
            ->where('tenant_id', $tenantId)
            ->where('name_key', $this->nameKey($name));

        if ($exceptId !== null) {
            $query->where('id', '!=', $exceptId);
        }

        if ($query->exists()) {
            throw new LedgerRejectedException('BUCKET_NAME_DUPLICATE', 'มีชื่อกระเป๋านี้อยู่แล้วในบัญชีนี้');
        }
    }

    private function hydrate(object $row): AllocationBucket
    {
        return new AllocationBucket(
            id: (int) $row->id,
            tenantId: (string) $row->tenant_id,
            name: (string) $row->name,
            balanceSatang: (int) $row->balance_satang,
            status: (string) $row->status,
        );
    }
}
