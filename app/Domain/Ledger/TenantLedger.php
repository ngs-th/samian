<?php

namespace App\Domain\Ledger;

use App\Domain\Ledger\Exceptions\LedgerRejectedException;
use App\Domain\Tenant\Support\TenantContext;
use App\Domain\Tenant\Tenant;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;

/**
 * Tenant-scoped ledger work. Every method resolves the verified tenant from
 * TenantContext, opens an on-demand connection via LedgerDatabase, scopes every
 * query by tenant_id, refuses writes for read-only/degraded/suspended tenants,
 * runs writes in one IMMEDIATE transaction, and purges the connection when done.
 */
final class TenantLedger
{
    public const TYPE_CASH = 'cash';

    public const TYPE_BANK = 'bank';

    public const TYPE_CREDIT_CARD = 'credit_card';

    private const ONBOARDING_KEY = 'onboarding_completed_at';

    public function __construct(
        private readonly TenantContext $context,
        private readonly LedgerDatabase $database,
    ) {}

    public function tenant(?Tenant $tenant = null): Tenant
    {
        $tenant ??= $this->context->current();

        if (! $tenant instanceof Tenant || $tenant->dbPath === null) {
            throw new LedgerRejectedException('TENANT_UNAVAILABLE', 'ไม่พบบัญชีนี้ในเซสชัน');
        }

        return $tenant;
    }

    public function isOnboarded(?Tenant $tenant = null): bool
    {
        $tenant = $this->tenant($tenant);

        // Degraded/suspended tenants stay on the read-only overview instead of
        // being pushed into onboarding they cannot complete.
        if ($tenant->readOnly()) {
            return true;
        }

        try {
            $connection = $this->database->connection($tenant->dbPath);

            if (! $connection->getSchemaBuilder()->hasTable('tenant_settings')) {
                return false;
            }

            return $connection->table('tenant_settings')
                ->where('tenant_id', $tenant->id)
                ->where('key', self::ONBOARDING_KEY)
                ->exists();
        } catch (\Throwable $e) {
            throw new LedgerRejectedException('LEDGER_UNREADABLE', 'อ่านข้อมูลบัญชีนี้ไม่ได้ในขณะนี้', previous: $e);
        } finally {
            $this->database->purge();
        }
    }

    /**
     * @return list<FinancialAccount>
     */
    public function accounts(?Tenant $tenant = null): array
    {
        $tenant = $this->tenant($tenant);

        try {
            $connection = $this->database->connection($tenant->dbPath);

            if (! $connection->getSchemaBuilder()->hasTable('financial_accounts')) {
                return [];
            }

            return $this->mapAccounts($tenant->id, $connection);
        } finally {
            $this->database->purge();
        }
    }

    /**
     * @return list<FinancialAccount>
     */
    public function activeAccounts(): array
    {
        return array_values(array_filter($this->accounts(), fn (FinancialAccount $a): bool => ! $a->isClosed()));
    }

    public function totalRealSatang(): int
    {
        $total = 0;

        foreach ($this->accounts() as $account) {
            if (! $account->isClosed()) {
                $total += $account->balanceSatang;
            }
        }

        return $total;
    }

    /**
     * Create the first real account and mark onboarding complete in one
     * IMMEDIATE transaction (E01-REQ-06).
     */
    public function completeOnboarding(string $name, string $type, string $openingAmount, ?string $creditLimit = null, ?string $openingDate = null): FinancialAccount
    {
        $tenant = $this->tenant();

        return $this->runInTransaction(function (Connection $connection) use ($tenant, $name, $type, $openingAmount, $creditLimit, $openingDate): FinancialAccount {
            $this->ensureOnboardingOpen($connection, $tenant->id);

            $account = $this->insertAccount($connection, $tenant->id, $name, $type, $openingAmount, $creditLimit, $openingDate);

            $connection->table('tenant_settings')->insert([
                'tenant_id' => $tenant->id,
                'key' => self::ONBOARDING_KEY,
                'value' => now()->toIso8601String(),
                'updated_at' => now()->toIso8601String(),
            ]);

            return $account;
        });
    }

    public function createAccount(string $name, string $type, string $openingAmount, ?string $creditLimit = null, ?string $openingDate = null): FinancialAccount
    {
        $tenant = $this->tenant();

        return $this->runInTransaction(function (Connection $connection) use ($tenant, $name, $type, $openingAmount, $creditLimit, $openingDate): FinancialAccount {
            $this->ensureOnboarded($connection, $tenant->id);

            return $this->insertAccount($connection, $tenant->id, $name, $type, $openingAmount, $creditLimit, $openingDate);
        });
    }

    public function renameAccount(int $accountId, string $newName): FinancialAccount
    {
        $tenant = $this->tenant();

        return $this->runInTransaction(function (Connection $connection) use ($tenant, $accountId, $newName): FinancialAccount {
            $account = $this->findOwned($connection, $tenant->id, $accountId);
            if ($account->isClosed()) {
                throw new LedgerRejectedException('ACCOUNT_CLOSED', 'บัญชีนี้ปิดแล้ว แก้ไขไม่ได้');
            }

            $clean = $this->normalizeName($newName);

            $this->assertNameAvailable($connection, $tenant->id, $clean, $accountId);

            $connection->table('financial_accounts')
                ->where('tenant_id', $tenant->id)
                ->where('id', $accountId)
                ->update([
                    'name' => $clean,
                    'name_key' => $this->nameKey($clean),
                    'updated_at' => now()->toIso8601String(),
                ]);

            return $this->findOwned($connection, $tenant->id, $accountId);
        });
    }

    public function closeAccount(int $accountId): FinancialAccount
    {
        $tenant = $this->tenant();

        return $this->runInTransaction(function (Connection $connection) use ($tenant, $accountId): FinancialAccount {
            $account = $this->findOwned($connection, $tenant->id, $accountId);

            if ($account->isClosed()) {
                throw new LedgerRejectedException('ACCOUNT_ALREADY_CLOSED', 'บัญชีนี้ปิดแล้ว');
            }

            if ($account->balanceSatang !== 0) {
                throw new LedgerRejectedException('ACCOUNT_BALANCE_NOT_ZERO', 'ปิดบัญชีได้เฉพาะเมื่อยอดคงเหลือเป็น ฿ 0.00 เท่านั้น');
            }

            $now = now()->toIso8601String();
            $connection->table('financial_accounts')
                ->where('tenant_id', $tenant->id)
                ->where('id', $accountId)
                ->update([
                    'status' => 'closed',
                    'closed_at' => $now,
                    'updated_at' => $now,
                ]);

            return $this->findOwned($connection, $tenant->id, $accountId);
        });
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
        $this->ensureWritable($tenant);

        try {
            $connection = $this->database->connection($tenant->dbPath);

            return $connection->transaction(fn () => $callback($connection));
        } finally {
            $this->database->purge();
        }
    }

    private function ensureWritable(Tenant $tenant): void
    {
        if ($tenant->isSuspended()) {
            throw new LedgerRejectedException('TENANT_SUSPENDED', 'บัญชีนี้ถูกพักการใช้งานชั่วคราว แก้ไขรายการไม่ได้');
        }

        if ($tenant->readOnly()) {
            throw new LedgerRejectedException('TENANT_READ_ONLY', 'บัญชีนี้อยู่ในโหมดอ่านอย่างเดียว แก้ไขรายการไม่ได้');
        }
    }

    private function ensureOnboardingOpen(Connection $connection, string $tenantId): void
    {
        if (! $connection->getSchemaBuilder()->hasTable('tenant_settings')) {
            throw new LedgerRejectedException('LEDGER_SCHEMA_MISSING', 'ฐานข้อมูลบัญชีนี้ยังไม่พร้อมใช้งาน');
        }

        if ($connection->table('tenant_settings')
            ->where('tenant_id', $tenantId)
            ->where('key', self::ONBOARDING_KEY)
            ->exists()) {
            throw new LedgerRejectedException('ONBOARDING_ALREADY_DONE', 'บัญชีนี้ตั้งค่าเริ่มต้นเสร็จแล้ว');
        }
    }

    private function ensureOnboarded(Connection $connection, string $tenantId): void
    {
        if (! $connection->table('tenant_settings')
            ->where('tenant_id', $tenantId)
            ->where('key', self::ONBOARDING_KEY)
            ->exists()) {
            throw new LedgerRejectedException('ONBOARDING_REQUIRED', 'กรุณาตั้งค่าเริ่มต้นบัญชีก่อน');
        }
    }

    private function insertAccount(Connection $connection, string $tenantId, string $name, string $type, string $openingAmount, ?string $creditLimit, ?string $openingDate = null): FinancialAccount
    {
        if (! in_array($type, BalancePolicy::TYPES, true)) {
            throw new LedgerRejectedException('ACCOUNT_TYPE_INVALID', 'ชนิดบัญชีไม่ถูกต้อง');
        }

        $clean = $this->normalizeName($name);
        $this->assertNameAvailable($connection, $tenantId, $clean, null);

        try {
            $openingSatang = Satang::fromDecimalString($openingAmount);
        } catch (\InvalidArgumentException $e) {
            throw new LedgerRejectedException($e->getMessage(), match ($e->getMessage()) {
                'AMOUNT_TOO_MANY_DECIMALS' => 'ยอดเงินมีทศนิยมได้ไม่เกิน 2 ตำแหน่ง',
                'AMOUNT_OVERFLOW' => 'จำนวนเงินต้องไม่เกิน 9,999,999,999,999.99 บาท',
                default => 'กรุณากรอกยอดเงินเป็นตัวเลข',
            });
        }

        $balance = $openingSatang;
        $creditLimitSatang = null;

        if ($type === self::TYPE_CREDIT_CARD) {
            if ($openingSatang > 0) {
                // The user enters the outstanding debt as a positive amount;
                // convert once after parsing (liability balance is <= 0).
                $balance = -$openingSatang;
            }

            if ($creditLimit !== null && trim($creditLimit) !== '') {
                try {
                    $creditLimitSatang = Satang::fromDecimalString($creditLimit);
                } catch (\InvalidArgumentException $e) {
                    throw new LedgerRejectedException($e->getMessage(), 'วงเงินบัตรไม่ถูกต้อง');
                }

                if ($creditLimitSatang < 0) {
                    throw new LedgerRejectedException('CARD_LIMIT_INVALID', 'วงเงินบัตรต้องไม่ติดลบ');
                }
            }
        } elseif ($openingSatang < 0) {
            throw new LedgerRejectedException('NEGATIVE_NOT_ALLOWED', 'บัญชีเงินสดและธนาคารมียอดติดลบไม่ได้');
        }

        BalancePolicy::assert($type, $balance, $creditLimitSatang);

        $now = now()->toIso8601String();
        $openingDateNormalized = $this->normalizeOpeningDate($openingDate);

        try {
            $id = $connection->table('financial_accounts')->insertGetId([
                'tenant_id' => $tenantId,
                'name' => $clean,
                'name_key' => $this->nameKey($clean),
                'type' => $type,
                'balance_satang' => $balance,
                'opening_balance_satang' => $balance,
                'opening_date' => $openingDateNormalized,
                'credit_limit_satang' => $creditLimitSatang,
                'status' => 'active',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        } catch (QueryException $e) {
            if ($connection->getDriverName() === 'sqlite' && str_contains($e->getMessage(), 'UNIQUE constraint failed')) {
                throw new LedgerRejectedException('ACCOUNT_NAME_DUPLICATE', 'มีชื่อบัญชีนี้อยู่แล้วในบัญชีนี้');
            }

            throw $e;
        }

        return $this->findOwned($connection, $tenantId, (int) $id);
    }

    private function findOwned(Connection $connection, string $tenantId, int $accountId): FinancialAccount
    {
        $row = $connection->table('financial_accounts')
            ->where('tenant_id', $tenantId)
            ->where('id', $accountId)
            ->first();

        if ($row === null) {
            throw new LedgerRejectedException('ACCOUNT_NOT_FOUND', 'ไม่พบบัญชีนี้ในบัญชีของคุณ');
        }

        return $this->hydrate($row);
    }

    private function normalizeName(string $name): string
    {
        $clean = trim(preg_replace('/\s+/u', ' ', $name) ?? '');

        if ($clean === '') {
            throw new LedgerRejectedException('ACCOUNT_NAME_REQUIRED', 'กรุณากรอกชื่อบัญชี');
        }

        if (mb_strlen($clean) > 80) {
            throw new LedgerRejectedException('ACCOUNT_NAME_TOO_LONG', 'ชื่อบัญชีต้องไม่เกิน 80 ตัวอักษร');
        }

        return $clean;
    }

    private function nameKey(string $name): string
    {
        return mb_strtolower($name);
    }

    private function assertNameAvailable(Connection $connection, string $tenantId, string $name, ?int $exceptId): void
    {
        $query = $connection->table('financial_accounts')
            ->where('tenant_id', $tenantId)
            ->where('name_key', $this->nameKey($name));

        if ($exceptId !== null) {
            $query->where('id', '!=', $exceptId);
        }

        if ($query->exists()) {
            throw new LedgerRejectedException('ACCOUNT_NAME_DUPLICATE', 'มีชื่อบัญชีนี้อยู่แล้วในบัญชีนี้');
        }
    }

    /**
     * @return list<FinancialAccount>
     */
    private function mapAccounts(string $tenantId, Connection $connection): array
    {
        return $connection->table('financial_accounts')
            ->where('tenant_id', $tenantId)
            ->orderByRaw("CASE WHEN status = 'closed' THEN 1 ELSE 0 END")
            ->orderByRaw("CASE type WHEN 'bank' THEN 0 WHEN 'cash' THEN 1 ELSE 2 END")
            ->orderBy('id')
            ->get()
            ->map(fn (object $row): FinancialAccount => $this->hydrate($row))
            ->all();
    }

    private function normalizeOpeningDate(?string $date): string
    {
        $date = trim((string) $date);

        if ($date === '') {
            return now()->toDateString();
        }

        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);

        if (! $parsed || $parsed->format('Y-m-d') !== $date) {
            throw new LedgerRejectedException('OPENING_DATE_INVALID', 'วันที่ยอดตั้งต้นไม่ถูกต้อง');
        }

        return $date;
    }

    private function hydrate(object $row): FinancialAccount
    {
        return new FinancialAccount(
            id: (int) $row->id,
            tenantId: (string) $row->tenant_id,
            name: (string) $row->name,
            type: (string) $row->type,
            balanceSatang: (int) $row->balance_satang,
            creditLimitSatang: $row->credit_limit_satang !== null ? (int) $row->credit_limit_satang : null,
            status: (string) $row->status,
            openingBalanceSatang: property_exists($row, 'opening_balance_satang') && $row->opening_balance_satang !== null ? (int) $row->opening_balance_satang : (int) $row->balance_satang,
            openingDate: property_exists($row, 'opening_date') && $row->opening_date !== null ? (string) $row->opening_date : null,
        );
    }
}
