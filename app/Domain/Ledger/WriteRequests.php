<?php

namespace App\Domain\Ledger;

use App\Domain\Ledger\Exceptions\LedgerRejectedException;
use App\Domain\Tenant\Tenant;
use App\Support\ThrottleReservation;
use Illuminate\Database\Connection;

/** A permanent outcome per tenant and request. Only a committed row is proof. */
final class WriteRequests
{
    public function __construct(private readonly LedgerDatabase $database) {}

    public static function valid(mixed $id): bool
    {
        return is_string($id) && preg_match('/\A[A-Za-z0-9_:.\-]{8,128}\z/', $id) === 1;
    }

    public static function validate(mixed $id): void
    {
        if (! self::valid($id)) {
            throw new LedgerRejectedException('REQUEST_ID_INVALID', 'รหัสคำขอไม่ถูกต้อง');
        }
    }

    private static function decode(object $row): array
    {
        $result = json_decode($row->result_json, true);
        if ($row->payload_hash === 'closed' && $row->transaction_id === 0 && $result === ['closed' => true]) {
            return ['status' => 'closed'];
        }
        $operation = null;
        if (is_array($result) && preg_match('/\A[a-f0-9]{64}\z/', $row->payload_hash) && is_int($row->transaction_id)) {
            if ($row->transaction_id > 0 && ($result['transaction_id'] ?? null) === $row->transaction_id) {
                $operation = match ($result['kind'] ?? null) {
                    'income', 'expense' => 'income_expense',
                    'transfer', 'reversal' => $result['kind'],
                    default => null,
                };
            } elseif ($row->transaction_id === 0 && in_array($result['operation'] ?? null, ['allocate', 'withdraw', 'move'], true)
                && is_int($result['amount_satang'] ?? null) && $result['amount_satang'] > 0 && $result['amount_satang'] <= Satang::MAX_STORED
                && is_string($result['bucket'] ?? null) && ($result['operation'] !== 'move' || is_string($result['to'] ?? null))) {
                $operation = $result['operation'];
            }
        }
        if (! $operation || ! is_string($row->created_at) || strtotime($row->created_at) === false) {
            throw new LedgerRejectedException('REQUEST_STATE_UNREADABLE', 'อ่านผลคำขอนี้ไม่ได้');
        }

        return ['status' => 'recorded', 'operation' => $operation, 'recorded_at' => $row->created_at,
            'hash' => $row->payload_hash, 'transaction_id' => $row->transaction_id, 'result' => $result];
    }

    public static function lookup(Connection $db, string $tenantId, string $id): ?array
    {
        self::validate($id);
        $row = $db->table('ledger_idempotency')->where('tenant_id', $tenantId)->where('idempotency_key', $id)->first();

        return $row ? self::decode($row) : null;
    }

    public static function replay(Connection $db, string $tenantId, string $id, string $hash): ?array
    {
        $saved = self::lookup($db, $tenantId, $id);
        if ($saved && ($saved['status'] === 'closed' || ! hash_equals($saved['hash'], $hash))) {
            throw new LedgerRejectedException('IDEMPOTENCY_CONFLICT', 'รหัสคำขอนี้ถูกใช้แล้ว');
        }

        return $saved;
    }

    /** External calls supply the owner for throttling. Refusals use the same close without quota. */
    public function resolve(Tenant $tenant, string $id, bool $close = false, ?int $owner = null): array
    {
        self::validate($id);
        try {
            $db = $this->database->connection($tenant->dbPath);
            $inspect = function () use ($db, $tenant, $id, $close, $owner): array {
                $saved = self::lookup($db, $tenant->id, $id);
                $insert = $close && ! $saved && ! $tenant->readOnly();
                if ($owner !== null) {
                    $key = ($insert ? 'write-close:' : 'write-check:').$owner;
                    if (ThrottleReservation::reserve($key, 60)->exceeds($insert ? 10 : 60)) {
                        abort(429);
                    }
                }
                if ($saved) {
                    return $saved;
                }
                if (! $insert) {
                    return ['status' => 'not_found', 'can_write' => ! $tenant->readOnly()];
                }
                $db->table('ledger_idempotency')->insert([
                    'tenant_id' => $tenant->id, 'idempotency_key' => $id, 'payload_hash' => 'closed',
                    'transaction_id' => 0, 'result_json' => '{"closed":true}', 'created_at' => now()->toIso8601String(),
                ]);

                return ['status' => 'closed', 'inserted' => true];
            };

            return $close && ! $tenant->readOnly() ? $db->transaction($inspect) : $inspect();
        } finally {
            $this->database->purge();
        }
    }

    /** Strict reads: a missing table must never qualify for manual unlock. */
    public function recent(Tenant $tenant, bool $onlyBuckets = false): array
    {
        try {
            $db = $this->database->connection($tenant->dbPath);
            $entries = $onlyBuckets ? [] : $db->table('ledger_transactions')->where('tenant_id', $tenant->id)
                ->orderByDesc('id')->limit(25)->get()->map(static fn ($row) => [
                    'at' => $row->confirmed_at, 'label' => (LedgerTransaction::KIND_LABELS[$row->kind] ?? 'ไม่ทราบชนิด').' · '.$row->account_name.' · '.$row->description,
                    'amount' => Satang::signed($row->signed_satang),
                ])->all();
            $changes = $db->table('ledger_idempotency as i')->where('i.tenant_id', $tenant->id)
                ->leftJoin('ledger_transactions as t', fn ($join) => $join->on('t.tenant_id', 'i.tenant_id')->on('t.id', 'i.transaction_id'))
                ->where('i.payload_hash', '!=', 'closed')->where(fn ($q) => $q->where('i.transaction_id', 0)->orWhereNull('t.id'))
                ->select('i.*')->orderByDesc('i.rowid')->limit(25)->get()->map(static function ($row) use ($onlyBuckets) {
                    $unknown = ['at' => $row->created_at, 'label' => 'ไม่ทราบชนิด', 'amount' => $onlyBuckets ? null : '—'];
                    try {
                        $saved = self::decode($row);
                    } catch (LedgerRejectedException) {
                        return $unknown;
                    }
                    if ($row->transaction_id !== 0) {
                        return $unknown;
                    }
                    $data = $saved['result'];
                    $label = match ($saved['operation']) {
                        'allocate' => 'จัดสรรเข้า '.$data['bucket'],
                        'withdraw' => 'ดึงคืนจาก '.$data['bucket'],
                        'move' => 'ย้ายจาก '.$data['bucket'].' ไป '.$data['to'],
                    };

                    return ['at' => $row->created_at, 'label' => $label, 'amount' => $onlyBuckets ? $data['amount_satang'] : Satang::hero($data['amount_satang'])];
                })->all();

            return ['tenant_id' => $tenant->id, 'entries' => $entries, 'changes' => $changes];
        } finally {
            $this->database->purge();
        }
    }
}
