<?php

namespace App\Domain\Ledger;

use App\Domain\Ledger\Exceptions\LedgerRejectedException;
use App\Domain\Tenant\Support\TenantContext;
use App\Domain\Tenant\Tenant;
use Illuminate\Database\Connection;

/**
 * Read-only queries over the tenant ledger (W-04, W-03 carry-over). Every
 * query is scoped by the verified tenant_id and the connection is purged when
 * the unit of work ends. Confirmed entries are never edited here.
 */
final class LedgerReader
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly LedgerDatabase $database,
    ) {}

    public function tenant(): Tenant
    {
        $tenant = $this->context->current();

        if (! $tenant instanceof Tenant || $tenant->dbPath === null) {
            throw new LedgerRejectedException('TENANT_UNAVAILABLE', 'ไม่พบบัญชีนี้ในเซสชัน');
        }

        return $tenant;
    }

    /**
     * @param  array{q?: string, from?: string, to?: string, account_id?: int|string|null, type?: string}  $filters
     * @return array{items: list<LedgerTransaction>, total: int, page: int, perPage: int, lastPage: int, applied: array{q: string, from: string, to: string, account_id: int|null, type: string}}
     */
    public function search(array $filters, int $page = 1, int $perPage = 25): array
    {
        $tenant = $this->tenant();
        $applied = [
            'q' => trim((string) ($filters['q'] ?? '')),
            'from' => $this->validDateOrEmpty((string) ($filters['from'] ?? '')),
            'to' => $this->validDateOrEmpty((string) ($filters['to'] ?? '')),
            'account_id' => (int) ($filters['account_id'] ?? 0) > 0 ? (int) $filters['account_id'] : null,
            'type' => in_array((string) ($filters['type'] ?? ''), ['income', 'expense', 'transfer', 'reversal'], true) ? (string) $filters['type'] : '',
        ];

        $page = max(1, $page);
        $perPage = max(1, min(100, $perPage));

        try {
            $connection = $this->database->connection($tenant->dbPath);

            if (! $connection->getSchemaBuilder()->hasTable('ledger_transactions')) {
                return ['items' => [], 'total' => 0, 'page' => 1, 'perPage' => $perPage, 'lastPage' => 1, 'applied' => $applied];
            }

            $query = $connection->table('ledger_transactions')->where('tenant_id', $tenant->id);

            if ($applied['q'] !== '') {
                $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $applied['q']).'%';
                $hasCounterpartyName = $connection->getSchemaBuilder()->hasColumn('ledger_transactions', 'counterparty_name');
                $query->where(function ($w) use ($like, $hasCounterpartyName): void {
                    $w->whereRaw("description LIKE ? ESCAPE '\\'", [$like])
                        ->orWhereRaw("account_name LIKE ? ESCAPE '\\'", [$like])
                        ->orWhereRaw("counterpart_account_name LIKE ? ESCAPE '\\'", [$like])
                        ->orWhereRaw("bucket_name LIKE ? ESCAPE '\\'", [$like]);
                    if ($hasCounterpartyName) {
                        $w->orWhereRaw("counterparty_name LIKE ? ESCAPE '\\'", [$like]);
                    }
                });
            }

            if ($applied['from'] !== '') {
                $query->where('effective_date', '>=', $applied['from']);
            }

            if ($applied['to'] !== '') {
                $query->where('effective_date', '<=', $applied['to']);
            }

            if ($applied['account_id'] !== null) {
                $accountId = $applied['account_id'];
                $query->where(function ($w) use ($accountId): void {
                    $w->where('account_id', $accountId)->orWhere('counterpart_account_id', $accountId);
                });
            }

            if ($applied['type'] !== '') {
                $type = $applied['type'];
                if ($type === 'reversal') {
                    $query->where('kind', LedgerTransaction::KIND_REVERSAL);
                } else {
                    $query->where('kind', $type);
                }
            }

            $total = (int) (clone $query)->count();
            $lastPage = max(1, (int) ceil($total / $perPage));
            $page = min($page, $lastPage);

            $rows = $query
                ->orderByDesc('effective_date')
                ->orderByDesc('id')
                ->offset(($page - 1) * $perPage)
                ->limit($perPage)
                ->get();

            $items = [];
            foreach ($rows as $row) {
                $items[] = $this->hydrate($row);
            }

            return ['items' => $items, 'total' => $total, 'page' => $page, 'perPage' => $perPage, 'lastPage' => $lastPage, 'applied' => $applied];
        } finally {
            $this->database->purge();
        }
    }

    /**
     * Full detail for one entry plus its origin/reversal links, including the
     * transfer sibling leg when applicable.
     *
     * @return array{transaction: LedgerTransaction, reverses: ?LedgerTransaction, reversedBy: ?LedgerTransaction, sibling: ?LedgerTransaction, balanceBefore: ?string, balanceAfter: ?string}|null
     */
    public function detail(int $id): ?array
    {
        $tenant = $this->tenant();

        try {
            $connection = $this->database->connection($tenant->dbPath);

            if (! $connection->getSchemaBuilder()->hasTable('ledger_transactions')) {
                return null;
            }

            $row = $connection->table('ledger_transactions')
                ->where('tenant_id', $tenant->id)
                ->where('id', $id)
                ->first();

            if ($row === null) {
                return null;
            }

            $transaction = $this->hydrate($row);
            $reverses = $transaction->reversesId !== null ? $this->findRow($connection, $tenant->id, $transaction->reversesId) : null;
            $reversedBy = $this->findReversedBy($connection, $tenant->id, $transaction);

            $sibling = null;
            if ($transaction->isTransferLeg() && $transaction->counterpartAccountId !== null) {
                $sibling = $this->findTransferLeg($connection, $tenant->id, $transaction);
            }

            return [
                'transaction' => $transaction,
                'reverses' => $reverses,
                'reversedBy' => $reversedBy,
                'sibling' => $sibling,
                'balanceBefore' => null,
                'balanceAfter' => null,
            ];
        } finally {
            $this->database->purge();
        }
    }

    public function find(int $id): ?LedgerTransaction
    {
        $tenant = $this->tenant();

        try {
            $connection = $this->database->connection($tenant->dbPath);

            if (! $connection->getSchemaBuilder()->hasTable('ledger_transactions')) {
                return null;
            }

            return $this->findRow($connection, $tenant->id, $id);
        } finally {
            $this->database->purge();
        }
    }

    private function findRow(Connection $connection, string $tenantId, int $id): ?LedgerTransaction
    {
        $row = $connection->table('ledger_transactions')
            ->where('tenant_id', $tenantId)
            ->where('id', $id)
            ->first();

        return $row !== null ? $this->hydrate($row) : null;
    }

    private function findReversedBy(Connection $connection, string $tenantId, LedgerTransaction $transaction): ?LedgerTransaction
    {
        $row = $connection->table('ledger_transactions')
            ->where('tenant_id', $tenantId)
            ->where('kind', LedgerTransaction::KIND_REVERSAL)
            ->where('reverses_id', $transaction->id)
            ->first();

        return $row !== null ? $this->hydrate($row) : null;
    }

    private function findTransferLeg(Connection $connection, string $tenantId, LedgerTransaction $leg): ?LedgerTransaction
    {
        if ($leg->counterpartAccountId === null) {
            return null;
        }

        $row = $connection->table('ledger_transactions')
            ->where('tenant_id', $tenantId)
            ->where('kind', $leg->kind)
            ->where('account_id', $leg->counterpartAccountId)
            ->where('counterpart_account_id', $leg->accountId)
            ->where('amount_satang', $leg->amountSatang)
            ->where('signed_satang', -$leg->signedSatang)
            ->when($leg->reversesId !== null, fn ($q) => $q->where('reverses_id', $leg->reversesId))
            ->whereNull('idempotency_key')
            ->orderByDesc('id')
            ->first();

        return $row !== null ? $this->hydrate($row) : null;
    }

    private function validDateOrEmpty(string $value): string
    {
        $value = trim($value);

        if ($value === '') {
            return '';
        }

        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $parsed && $parsed->format('Y-m-d') === $value ? $value : '';
    }

    private function hydrate(object $row): LedgerTransaction
    {
        return self::hydrateRow($row);
    }

    public static function hydrateRow(object $row): LedgerTransaction
    {
        return new LedgerTransaction(
            id: (int) $row->id,
            tenantId: (string) $row->tenant_id,
            kind: (string) $row->kind,
            status: (string) $row->status,
            effectiveDate: (string) $row->effective_date,
            description: (string) $row->description,
            accountId: (int) $row->account_id,
            accountName: (string) $row->account_name,
            counterpartAccountId: $row->counterpart_account_id !== null ? (int) $row->counterpart_account_id : null,
            counterpartAccountName: $row->counterpart_account_name !== null ? (string) $row->counterpart_account_name : null,
            amountSatang: (int) $row->amount_satang,
            signedSatang: (int) $row->signed_satang,
            bucketId: $row->bucket_id !== null ? (int) $row->bucket_id : null,
            bucketName: $row->bucket_name !== null ? (string) $row->bucket_name : null,
            vatSatang: $row->vat_satang !== null ? (int) $row->vat_satang : null,
            whtSatang: $row->wht_satang !== null ? (int) $row->wht_satang : null,
            taxEffectiveDate: $row->tax_effective_date !== null ? (string) $row->tax_effective_date : null,
            taxType: $row->tax_type !== null ? (string) $row->tax_type : null,
            taxDirection: $row->tax_direction !== null ? (string) $row->tax_direction : null,
            taxEventId: $row->tax_event_id !== null ? (string) $row->tax_event_id : null,
            reversesId: $row->reverses_id !== null ? (int) $row->reverses_id : null,
            source: (string) $row->source,
            actorScope: (string) $row->actor_scope,
            confirmedAt: (string) $row->confirmed_at,
            counterpartyId: isset($row->counterparty_id) && $row->counterparty_id !== null ? (int) $row->counterparty_id : null,
            counterpartyName: isset($row->counterparty_name) && $row->counterparty_name !== null ? (string) $row->counterparty_name : null,
        );
    }
}
