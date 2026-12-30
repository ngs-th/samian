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

    public function prepareChange(string $operation, int $bucketId, ?int $toId, string $amount, int $actorId): array
    {
        if (! in_array($operation, ['allocate', 'withdraw', 'move'], true) || $actorId <= 0) {
            throw new LedgerRejectedException('OPERATION_INVALID', 'คำสั่งจัดสรรไม่ถูกต้อง');
        }
        if ($bucketId <= 0 || ($operation === 'move' && ! $toId)) {
            throw new LedgerRejectedException('BUCKET_REQUIRED', 'กรุณาเลือกกระเป๋า');
        }
        if ($operation === 'move' && $bucketId === $toId) {
            throw new LedgerRejectedException('ALLOCATION_SAME_BUCKET', 'กรุณาเลือกกระเป๋าต้นทางและปลายทางที่ต่างกัน');
        }

        return ['operation' => $operation, 'bucket_id' => $bucketId, 'to_id' => $operation === 'move' ? $toId : null,
            'amount_satang' => $this->parsePositiveAmount($amount), 'actor_id' => $actorId];
    }

    public function allocate(int $bucketId, string $amount, string $requestId, int $actorId): AllocationBucket
    {
        return $this->change('allocate', $bucketId, null, $amount, $requestId, $actorId);
    }

    public function withdraw(int $bucketId, string $amount, string $requestId, int $actorId): AllocationBucket
    {
        return $this->change('withdraw', $bucketId, null, $amount, $requestId, $actorId);
    }

    public function move(int $fromId, int $toId, string $amount, string $requestId, int $actorId): void
    {
        $this->change('move', $fromId, $toId, $amount, $requestId, $actorId);
    }

    private function change(string $operation, int $bucketId, ?int $toId, string $amount, string $requestId, int $actorId): AllocationBucket
    {
        WriteRequests::validate($requestId);
        $tenantId = $this->tenant()->id;
        $payload = $this->prepareChange($operation, $bucketId, $toId, $amount, $actorId);
        $hash = LedgerWriter::payloadHash($payload);

        return $this->runInTransaction(function (Connection $db) use ($operation, $tenantId, $bucketId, $toId, $payload, $requestId, $hash) {
            if (WriteRequests::replay($db, $tenantId, $requestId, $hash)) {
                return $this->findOwned($db, $tenantId, $bucketId);
            }
            $from = $this->findOwned($db, $tenantId, $bucketId);
            $to = $toId !== null ? $this->findOwned($db, $tenantId, $toId) : null;
            if ($from->isArchived() || $to?->isArchived()) {
                throw new LedgerRejectedException('BUCKET_ARCHIVED', 'กระเป๋านี้เก็บถาวรแล้ว แก้ไขไม่ได้');
            }
            $satang = $payload['amount_satang'];
            if ($operation === 'allocate' && $satang > $this->summaryFrom($db, $tenantId)['unallocated']) {
                throw new LedgerRejectedException('ALLOCATION_INSUFFICIENT_UNALLOCATED', 'ยอดที่ยังไม่จัดสรรไม่พอสำหรับจำนวนนี้');
            }
            if ($operation !== 'allocate' && $satang > $from->balanceSatang) {
                throw new LedgerRejectedException('ALLOCATION_INSUFFICIENT_BUCKET', 'ยอดในกระเป๋าไม่พอสำหรับจำนวนนี้');
            }
            $this->setBalance($db, $tenantId, $bucketId, $from->balanceSatang + ($operation === 'allocate' ? $satang : -$satang));
            if ($to) {
                $this->setBalance($db, $tenantId, $toId, $to->balanceSatang + $satang);
            }
            $db->table('ledger_idempotency')->insert([
                'tenant_id' => $tenantId, 'idempotency_key' => $requestId, 'payload_hash' => $hash,
                'transaction_id' => 0, 'created_at' => now()->toIso8601String(),
                'result_json' => json_encode($payload + ['bucket' => $from->name, 'to' => $to?->name], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            ]);

            return $this->findOwned($db, $tenantId, $bucketId);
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
     * allocated = sum of active bucket remaining balances only; spending from
     * a bucket already lowers both the real account and the bucket, so adding
     * `used` back would double-count it (B3). unallocated = real - allocated.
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
            $allocated = (int) $connection->table('allocation_buckets')
                ->where('tenant_id', $tenantId)
                ->where('status', '!=', 'archived')
                ->sum('balance_satang');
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
                'AMOUNT_OVERFLOW' => 'จำนวนเงินต้องไม่เกิน 9,999,999,999,999.99 บาท',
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
        BalancePolicy::assertStorable($balance);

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
