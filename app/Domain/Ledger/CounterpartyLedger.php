<?php

namespace App\Domain\Ledger;

use App\Domain\Ledger\Exceptions\LedgerRejectedException;
use App\Domain\Tenant\Support\TenantContext;
use App\Domain\Tenant\Tenant;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;

/**
 * Tenant-scoped counterparty management (E02-REQ-02). Every read and write
 * is scoped by the verified tenant id, duplicate names are rejected on the
 * normalized name_key per tenant, archive/restore keep the same row so
 * historical ledger links never break, and all write paths fail closed on
 * read-only/degraded/suspended tenants. Writes run in one IMMEDIATE transaction.
 */
final class CounterpartyLedger
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly LedgerDatabase $database,
    ) {}

    /**
     * @return list<Counterparty>
     */
    public function all(?Tenant $tenant = null): array
    {
        $tenant = $this->tenant($tenant);

        try {
            $connection = $this->database->connection((string) $tenant->dbPath);
            if (! $connection->getSchemaBuilder()->hasTable('counterparties')) {
                return [];
            }

            return $connection->table('counterparties')
                ->where('tenant_id', $tenant->id)
                ->orderByRaw("CASE WHEN status = 'archived' THEN 1 ELSE 0 END")
                ->orderBy('id')
                ->get()
                ->map(fn (object $row): Counterparty => self::hydrate($row))
                ->all();
        } finally {
            $this->database->purge();
        }
    }

    /**
     * Archived rows are excluded so new ledger entries can only pick active
     * counterparties (E02-REQ-02/03).
     *
     * @return list<Counterparty>
     */
    public function active(?Tenant $tenant = null): array
    {
        return array_values(array_filter($this->all($tenant), static fn (Counterparty $c): bool => ! $c->isArchived()));
    }

    public function writable(): bool
    {
        $tenant = $this->context->current();

        return $tenant instanceof Tenant
            && $tenant->dbPath !== null
            && is_file($tenant->dbPath)
            && ! $tenant->readOnly();
    }

    public function find(int $id, ?Tenant $tenant = null): ?Counterparty
    {
        $tenant = $this->tenant($tenant);

        try {
            $connection = $this->database->connection((string) $tenant->dbPath);
            if (! $connection->getSchemaBuilder()->hasTable('counterparties')) {
                return null;
            }

            $row = $connection->table('counterparties')
                ->where('tenant_id', $tenant->id)
                ->where('id', $id)
                ->first();

            return $row !== null ? self::hydrate($row) : null;
        } finally {
            $this->database->purge();
        }
    }

    /** @return array<int, array<string, int>> Open balances by counterparty and direction. */
    public function pendingBalances(): array
    {
        $tenant = $this->tenant();
        try {
            $db = $this->database->connection($tenant->dbPath);
            if ($tenant->degraded && ! $db->getSchemaBuilder()->hasTable('pending_items')) {
                return [];
            }
            $rows = $db->table('pending_items')->where('tenant_id', $tenant->id)
                ->whereNotNull('counterparty_id')->whereIn('status', ['pending', 'partially_settled'])
                ->selectRaw('counterparty_id, direction, SUM(amount_satang - settled_satang) AS remaining')
                ->groupBy('counterparty_id', 'direction')->get();
            $balances = [];
            foreach ($rows as $row) {
                $balances[$row->counterparty_id][$row->direction] = (int) $row->remaining;
            }

            return $balances;
        } finally {
            $this->database->purge();
        }
    }

    /**
     * Confirmed ledger rows linked to this counterparty, newest first.
     *
     * @return list<LedgerTransaction>
     */
    public function timeline(int $counterpartyId, ?Tenant $tenant = null): array
    {
        $tenant = $this->tenant($tenant);

        try {
            $connection = $this->database->connection((string) $tenant->dbPath);
            if (! $connection->getSchemaBuilder()->hasTable('ledger_transactions')
                || ! $connection->getSchemaBuilder()->hasColumn('ledger_transactions', 'counterparty_id')) {
                return [];
            }

            return $connection->table('ledger_transactions')
                ->where('tenant_id', $tenant->id)
                ->where('counterparty_id', $counterpartyId)
                ->orderByDesc('effective_date')
                ->orderByDesc('id')
                ->get()
                ->map(fn (object $row): LedgerTransaction => LedgerReader::hydrateRow($row))
                ->all();
        } finally {
            $this->database->purge();
        }
    }

    /**
     * @param  array{name: string, role_hint?: string, tax_id?: ?string, email?: ?string, phone?: ?string, address?: ?string, notes?: ?string}  $input
     */
    public function create(array $input): Counterparty
    {
        $tenant = $this->tenant();

        return $this->runInTransaction(function (Connection $connection) use ($tenant, $input): Counterparty {
            $data = $this->validate($input);
            $this->assertNameAvailable($connection, $tenant->id, $data['name_key'], null);

            $now = now()->toIso8601String();
            try {
                $id = $connection->table('counterparties')->insertGetId([
                    'tenant_id' => $tenant->id,
                    'name' => $data['name'],
                    'name_key' => $data['name_key'],
                    'role_hint' => $data['role_hint'],
                    'tax_id' => $data['tax_id'],
                    'email' => $data['email'],
                    'phone' => $data['phone'],
                    'address' => $data['address'],
                    'notes' => $data['notes'],
                    'status' => Counterparty::STATUS_ACTIVE,
                    'archived_at' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            } catch (QueryException $e) {
                throw $this->uniqueOrRethrow($connection, $e, $tenant->id, $data['name_key']);
            }

            return $this->requireOwned($connection, $tenant->id, (int) $id);
        });
    }

    /**
     * @param  array{name: string, role_hint?: string, tax_id?: ?string, email?: ?string, phone?: ?string, address?: ?string, notes?: ?string}  $input
     */
    public function update(int $id, array $input): Counterparty
    {
        $tenant = $this->tenant();

        return $this->runInTransaction(function (Connection $connection) use ($tenant, $id, $input): Counterparty {
            $existing = $this->requireOwned($connection, $tenant->id, $id);
            if ($existing->isArchived()) {
                throw new LedgerRejectedException('COUNTERPARTY_ARCHIVED', 'คู่ค้านี้เก็บถาวรแล้ว กู้คืนก่อนแก้ไข');
            }

            $data = $this->validate($input);
            $this->assertNameAvailable($connection, $tenant->id, $data['name_key'], $id);

            try {
                $connection->table('counterparties')
                    ->where('tenant_id', $tenant->id)
                    ->where('id', $id)
                    ->update([
                        'name' => $data['name'],
                        'name_key' => $data['name_key'],
                        'role_hint' => $data['role_hint'],
                        'tax_id' => $data['tax_id'],
                        'email' => $data['email'],
                        'phone' => $data['phone'],
                        'address' => $data['address'],
                        'notes' => $data['notes'],
                        'updated_at' => now()->toIso8601String(),
                    ]);
            } catch (QueryException $e) {
                throw $this->uniqueOrRethrow($connection, $e, $tenant->id, $data['name_key']);
            }

            return $this->requireOwned($connection, $tenant->id, $id);
        });
    }

    public function archive(int $id): Counterparty
    {
        $tenant = $this->tenant();

        return $this->runInTransaction(function (Connection $connection) use ($tenant, $id): Counterparty {
            $existing = $this->requireOwned($connection, $tenant->id, $id);
            if ($existing->isArchived()) {
                throw new LedgerRejectedException('COUNTERPARTY_ALREADY_ARCHIVED', 'คู่ค้านี้เก็บถาวรไว้แล้ว');
            }

            $now = now()->toIso8601String();
            $connection->table('counterparties')
                ->where('tenant_id', $tenant->id)
                ->where('id', $id)
                ->update(['status' => Counterparty::STATUS_ARCHIVED, 'archived_at' => $now, 'updated_at' => $now]);

            return $this->requireOwned($connection, $tenant->id, $id);
        });
    }

    public function restore(int $id): Counterparty
    {
        $tenant = $this->tenant();

        return $this->runInTransaction(function (Connection $connection) use ($tenant, $id): Counterparty {
            $existing = $this->requireOwned($connection, $tenant->id, $id);
            if (! $existing->isArchived()) {
                throw new LedgerRejectedException('COUNTERPARTY_NOT_ARCHIVED', 'คู่ค้านี้ใช้งานอยู่แล้ว');
            }

            $connection->table('counterparties')
                ->where('tenant_id', $tenant->id)
                ->where('id', $id)
                ->update(['status' => Counterparty::STATUS_ACTIVE, 'archived_at' => null, 'updated_at' => now()->toIso8601String()]);

            return $this->requireOwned($connection, $tenant->id, $id);
        });
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{name: string, name_key: string, role_hint: string, tax_id: ?string, email: ?string, phone: ?string, address: ?string, notes: ?string}
     */
    private function validate(array $input): array
    {
        $name = trim(preg_replace('/\s+/u', ' ', (string) ($input['name'] ?? '')) ?? '');

        if ($name === '') {
            throw new LedgerRejectedException('COUNTERPARTY_NAME_REQUIRED', 'กรุณากรอกชื่อคู่ค้า');
        }
        if (mb_strlen($name) > 80) {
            throw new LedgerRejectedException('COUNTERPARTY_NAME_TOO_LONG', 'ชื่อคู่ค้าต้องไม่เกิน 80 ตัวอักษร');
        }

        $role = trim((string) ($input['role_hint'] ?? 'general'));
        $role = $role === '' ? 'general' : $role;
        if (! in_array($role, Counterparty::ROLES, true)) {
            throw new LedgerRejectedException('COUNTERPARTY_ROLE_INVALID', 'ประเภทคู่ค้าไม่ถูกต้อง');
        }

        $taxId = $this->optionalText($input['tax_id'] ?? null, 30, 'COUNTERPARTY_TAX_ID_TOO_LONG', 'เลขประจำตัวผู้เสียภาษีต้องไม่เกิน 30 ตัวอักษร');
        $email = $this->optionalText($input['email'] ?? null, 120, 'COUNTERPARTY_EMAIL_TOO_LONG', 'อีเมลต้องไม่เกิน 120 ตัวอักษร');
        if ($email !== null && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new LedgerRejectedException('COUNTERPARTY_EMAIL_INVALID', 'รูปแบบอีเมลไม่ถูกต้อง');
        }
        $phone = $this->optionalText($input['phone'] ?? null, 40, 'COUNTERPARTY_PHONE_TOO_LONG', 'เบอร์โทรต้องไม่เกิน 40 ตัวอักษร');
        $address = $this->optionalText($input['address'] ?? null, 300, 'COUNTERPARTY_ADDRESS_TOO_LONG', 'ที่อยู่ต้องไม่เกิน 300 ตัวอักษร');
        $notes = $this->optionalText($input['notes'] ?? null, 500, 'COUNTERPARTY_NOTES_TOO_LONG', 'บันทึกต้องไม่เกิน 500 ตัวอักษร');

        return [
            'name' => $name,
            'name_key' => mb_strtolower($name),
            'role_hint' => $role,
            'tax_id' => $taxId,
            'email' => $email,
            'phone' => $phone,
            'address' => $address,
            'notes' => $notes,
        ];
    }

    private function optionalText(mixed $value, int $max, string $reason, string $message): ?string
    {
        $text = trim(preg_replace('/\s+/u', ' ', (string) ($value ?? '')) ?? '');
        if ($text === '') {
            return null;
        }
        if (mb_strlen($text) > $max) {
            throw new LedgerRejectedException($reason, $message);
        }

        return $text;
    }

    private function assertNameAvailable(Connection $connection, string $tenantId, string $nameKey, ?int $exceptId): void
    {
        $query = $connection->table('counterparties')
            ->where('tenant_id', $tenantId)
            ->where('name_key', $nameKey);
        if ($exceptId !== null) {
            $query->where('id', '!=', $exceptId);
        }
        $existing = $query->first();
        if ($existing !== null) {
            throw $this->duplicateException((string) $existing->status === Counterparty::STATUS_ARCHIVED);
        }
    }

    private function duplicateException(bool $archived): LedgerRejectedException
    {
        return $archived
            ? new LedgerRejectedException('COUNTERPARTY_NAME_DUPLICATE_ARCHIVED', 'ชื่อนี้ตรงกับคู่ค้าที่เก็บถาวรไว้ กู้คืนคู่ค้าเดิมเพื่อใช้งานต่อ')
            : new LedgerRejectedException('COUNTERPARTY_NAME_DUPLICATE', 'มีชื่อคู่ค้านี้อยู่แล้วในบัญชีนี้');
    }

    private function uniqueOrRethrow(Connection $connection, QueryException $e, string $tenantId, string $nameKey): \Throwable
    {
        if ($connection->getDriverName() === 'sqlite' && str_contains($e->getMessage(), 'UNIQUE constraint failed')) {
            $row = $connection->table('counterparties')
                ->where('tenant_id', $tenantId)
                ->where('status', Counterparty::STATUS_ARCHIVED)
                ->where('name_key', $nameKey)
                ->first();

            return $this->duplicateException($row !== null);
        }

        return $e;
    }

    private function requireOwned(Connection $connection, string $tenantId, int $id): Counterparty
    {
        $row = $connection->table('counterparties')
            ->where('tenant_id', $tenantId)
            ->where('id', $id)
            ->first();

        if ($row === null) {
            throw new LedgerRejectedException('COUNTERPARTY_NOT_FOUND', 'ไม่พบคู่ค้านี้ในบัญชีของคุณ');
        }

        return self::hydrate($row);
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
            $connection = $this->database->connection((string) $tenant->dbPath);

            return $connection->transaction(fn (): mixed => $callback($connection));
        } finally {
            $this->database->purge();
        }
    }

    private function ensureWritable(Tenant $tenant): void
    {
        if ($tenant->isSuspended()) {
            throw new LedgerRejectedException('TENANT_SUSPENDED', 'บัญชีนี้ถูกพักการใช้งานชั่วคราว แก้ไขคู่ค้าไม่ได้');
        }
        if ($tenant->readOnly()) {
            throw new LedgerRejectedException('TENANT_READ_ONLY', 'บัญชีนี้อยู่ในโหมดอ่านอย่างเดียว แก้ไขคู่ค้าไม่ได้');
        }
    }

    private function tenant(?Tenant $tenant = null): Tenant
    {
        $tenant ??= $this->context->current();

        if (! $tenant instanceof Tenant || $tenant->dbPath === null) {
            throw new LedgerRejectedException('TENANT_UNAVAILABLE', 'ไม่พบบัญชีนี้ในเซสชัน');
        }

        return $tenant;
    }

    private static function hydrate(object $row): Counterparty
    {
        $optional = static fn (mixed $v): ?string => $v !== null && trim((string) $v) !== '' ? (string) $v : null;

        return new Counterparty(
            id: (int) $row->id,
            tenantId: (string) $row->tenant_id,
            name: (string) $row->name,
            roleHint: (string) $row->role_hint,
            taxId: $optional($row->tax_id ?? null),
            email: $optional($row->email ?? null),
            phone: $optional($row->phone ?? null),
            address: $optional($row->address ?? null),
            notes: $optional($row->notes ?? null),
            status: (string) $row->status,
            archivedAt: $row->archived_at ?? null,
        );
    }
}
