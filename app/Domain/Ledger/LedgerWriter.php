<?php

namespace App\Domain\Ledger;

use App\Domain\Ledger\Exceptions\LedgerRejectedException;
use App\Domain\Tenant\Tenant;
use Illuminate\Database\Connection;
use Illuminate\Database\UniqueConstraintViolationException;
use WeakMap;

/**
 * The single controlled write path for confirmed ledger entries (AD-11,
 * E01-REQ-13..18, INV-3). Every write:
 *  - resolves the verified tenant and refuses read-only/suspended tenants
 *  - runs in ONE SQLite IMMEDIATE transaction through LedgerDatabase, marking
 *    that connection's PDO active in a WeakMap so only it passes the DB
 *    writer-guard triggers
 *  - verifies and consumes a one-time HMAC write gate bound to the canonical
 *    payload, tenant, actor and scope inside the same transaction
 *  - replays an identical idempotency key with the original result and rejects
 *    a modified payload under the same key with IDEMPOTENCY_CONFLICT
 *  - never edits or deletes a confirmed entry: reversals append linked entries
 *
 * The mid-flight hook is a test seam used to prove SQLite rollback leaves no
 * partial transfer leg or half reversal.
 */
final class LedgerWriter
{
    /** @var WeakMap<\PDO, true>|null PDOs currently inside a controlled writer transaction. */
    private static ?WeakMap $activePdos = null;

    /** @var (\Closure(string, array<int, mixed>): void)|null */
    private static ?\Closure $midFlightHook = null;

    public function __construct(
        private readonly TenantLedger $ledger,
        private readonly LedgerGate $gate,
        private readonly LedgerDatabase $database,
    ) {}

    public static function isPdoActive(\PDO $pdo): bool
    {
        return self::$activePdos !== null && isset(self::$activePdos[$pdo]);
    }

    /**
     * @param  (\Closure(string, array<int, mixed>): void)|null  $hook
     */
    public static function setMidFlightHook(?\Closure $hook): void
    {
        self::$midFlightHook = $hook;
    }

    /**
     * Canonical hash of a payload; gates and idempotency keys bind to it.
     *
     * @param  array<string, mixed>  $payload
     */
    public static function payloadHash(array $payload): string
    {
        return hash('sha256', json_encode(self::normalizeForHash($payload), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    /**
     * Issue a write gate bound to the payload. Writer and approver scopes are
     * signed with distinct derived secrets (AD-11).
     *
     * @param  array<string, mixed>  $payload
     * @return array{gate: string, gate_id: string, expires_at: string, ttl_seconds: int}
     */
    public function issueGate(array $payload, int $actorId, string $scope = LedgerGate::SCOPE_WRITER, ?int $ttlSeconds = null, ?int $tenantSwitchEpoch = null): array
    {
        $tenant = $this->ledger->tenant();
        $this->ensureWritable($tenant);

        if ($actorId <= 0) {
            throw new LedgerRejectedException('ACTOR_REQUIRED', 'ไม่พบผู้ใช้สำหรับการบันทึกนี้');
        }

        $epoch = $tenantSwitchEpoch ?? LedgerContext::epoch();
        LedgerContext::assertCurrent($epoch);

        return $this->gate->issue($tenant, $actorId, $scope, self::payloadHash(self::bindPayload($payload, $actorId)), $ttlSeconds, purpose: LedgerGate::PURPOSE_WRITE, tenantSwitchEpoch: $epoch);
    }

    /**
     * Record an income or expense entry.
     *
     * @param  array<string, mixed>  $input  kind, account_id, amount, effective_date, description, bucket_id?, vat?, wht?
     * @return array{transaction: LedgerTransaction, replayed: bool}
     */
    public function recordIncomeExpense(array $input, string $idempotencyKey, string $gateToken, int $actorId): array
    {
        return $this->postIncomeExpense($this->prepareIncomeExpense($input, $actorId), $idempotencyKey, $gateToken, $actorId);
    }

    public function preparePendingSettlement(array $input, int $actorId): array
    {
        foreach (['pending_item_id', 'account_id'] as $field) {
            if ((! is_int($input[$field] ?? null) && ! is_string($input[$field] ?? null)) || ! filter_var($input[$field] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])) {
                throw $field === 'account_id'
                    ? new LedgerRejectedException('ACCOUNT_REQUIRED', 'กรุณาเลือกบัญชีเงินจริง')
                    : new LedgerRejectedException('PENDING_NOT_FOUND', 'ไม่พบรายการค้าง');
            }
        }
        foreach (['cash', 'wht', 'vat'] as $field) {
            if (! is_string($input[$field] ?? '') && ! is_int($input[$field])) {
                throw new LedgerRejectedException(strtoupper($field).'_INVALID', 'กรุณากรอกยอดเงินเป็นตัวเลข');
            }
        }
        if (! is_string($input['effective_date'] ?? null) || trim($input['effective_date']) === '') {
            throw new LedgerRejectedException('DATE_INVALID', 'กรุณาเลือกวันที่ชำระ');
        }
        if (! is_string($input['description'] ?? '')) {
            throw new LedgerRejectedException('DESCRIPTION_INVALID', 'หมายเหตุไม่ถูกต้อง');
        }
        if (! is_array($input['snapshot'] ?? null) || ! $input['snapshot']) {
            throw new LedgerRejectedException('PENDING_SNAPSHOT_REQUIRED', 'กรุณาเปิดรายการเพื่อตรวจยอดอีกครั้ง');
        }
        $cash = $this->parsePositiveAmount((string) ($input['cash'] ?? ''));
        $wht = $this->parseOptionalTax($input['wht'] ?? null, 'WHT');
        $vat = $this->parseOptionalTax($input['vat'] ?? null, 'VAT');
        if ($vat !== null && $vat >= $cash + ($wht ?? 0)) {
            throw new LedgerRejectedException('VAT_NOT_BELOW_SETTLEMENT', 'VAT ต้องน้อยกว่ายอดที่ชำระครั้งนี้รวมภาษีหัก ณ ที่จ่าย');
        }

        return self::bindPayload([
            'operation' => 'pending_settlement',
            'pending_item_id' => (int) $input['pending_item_id'],
            'snapshot' => $input['snapshot'],
            'account_id' => (int) $input['account_id'],
            'amount_satang' => $cash,
            'wht_satang' => $wht,
            'vat_satang' => $vat,
            'effective_date' => $this->normalizeDate($input['effective_date']),
            'description' => $this->normalizeDescription($input['description'] ?? ''),
            'bucket_id' => null,
        ], $actorId);
    }

    public function recordPendingSettlement(array $input, string $idempotencyKey, string $gateToken, int $actorId): array
    {
        $prepared = $this->preparePendingSettlement($input, $actorId);

        return $this->postIncomeExpense($prepared, $idempotencyKey, $gateToken, $actorId);
    }

    private function postIncomeExpense(array $prepared, string $idempotencyKey, string $gateToken, int $actorId): array
    {
        return $this->runInWriterTransaction(function (Connection $connection, Tenant $tenant) use ($prepared, $idempotencyKey, $gateToken, $actorId): array {
            $hash = self::payloadHash($prepared);

            $itemId = $prepared['pending_item_id'] ?? null;
            $replay = $this->checkIdempotency($connection, $tenant->id, $idempotencyKey, $hash);
            if ($replay !== null) {
                if ($itemId !== null) {
                    $replay['item'] = PendingLedger::requireItem($connection, $tenant->id, $itemId);
                }

                return $replay;
            }

            $this->gate->verifyAndConsume($connection, $gateToken, $tenant, $actorId, LedgerGate::SCOPE_WRITER, $hash);

            if ($itemId !== null) {
                $item = PendingLedger::requireItem($connection, $tenant->id, $itemId);
                if ($prepared['snapshot'] !== $item->snapshot()) {
                    throw new LedgerRejectedException('PENDING_CHANGED', 'ยอดคงค้างเปลี่ยนเป็น '.Satang::hero($item->remainingSatang()).' แล้ว ตรวจยอดก่อนบันทึก');
                }
                if (! $item->isOpen() || $item->counterpartyId === null) {
                    throw new LedgerRejectedException('PENDING_NOT_OPEN', 'รายการนี้ไม่เปิดให้ชำระแล้ว');
                }
                $settled = $item->settledSatang + $prepared['amount_satang'] + ($prepared['wht_satang'] ?? 0);
                if ($settled > $item->amountSatang) {
                    throw new LedgerRejectedException('PENDING_OVERPAYMENT', 'เงินรวมภาษีเกินยอดคงค้าง '.Satang::hero($item->remainingSatang()));
                }
                $prepared['kind'] = $item->direction === 'receivable' ? 'income' : 'expense';
                $prepared['counterparty_id'] = $item->counterpartyId;
                if ($prepared['description'] === '') {
                    $prepared['description'] = $item->description ?: 'ชำระรายการ #'.$itemId;
                }
            }

            $account = $this->requireActiveAccount($connection, $tenant->id, $prepared['account_id']);
            $bucket = $prepared['bucket_id'] !== null ? $this->requireActiveBucket($connection, $tenant->id, $prepared['bucket_id']) : null;
            // Only a verified, existing pending item supplies its own counterparty link.
            $counterparty = $prepared['counterparty_id'] !== null
                ? $this->requireCounterparty($connection, $tenant->id, $prepared['counterparty_id'], existingLink: $itemId !== null)
                : null;

            $signed = $prepared['kind'] === LedgerTransaction::KIND_INCOME ? $prepared['amount_satang'] : -$prepared['amount_satang'];

            if ($signed < 0 && $bucket !== null) {
                if ($bucket->balanceSatang + $signed < 0) {
                    throw new LedgerRejectedException('BUCKET_INSUFFICIENT_USE', 'ยอดในกระเป๋าจัดสรรไม่พอสำหรับรายจ่ายที่ผูกไว้นี้');
                }
            }

            $newBalance = $account->balanceSatang + $signed;
            BalancePolicy::assert($account->type, $newBalance, $account->creditLimitSatang);

            $this->updateAccountBalance($connection, $tenant->id, $account->id, $newBalance);
            if ($bucket !== null && $signed < 0) {
                $this->updateBucketBalance($connection, $tenant->id, $bucket->id, $bucket->balanceSatang + $signed);
            }

            $now = now()->toIso8601String();
            $hasTax = $prepared['vat_satang'] !== null || $prepared['wht_satang'] !== null;

            $id = $this->insertEntry($connection, [
                'tenant_id' => $tenant->id,
                'kind' => $prepared['kind'],
                'status' => 'confirmed',
                'effective_date' => $prepared['effective_date'],
                'description' => $prepared['description'],
                'account_id' => $account->id,
                'account_name' => $account->name,
                'counterpart_account_id' => null,
                'counterpart_account_name' => null,
                'counterparty_id' => $counterparty?->id,
                'counterparty_name' => $counterparty?->name,
                'amount_satang' => $prepared['amount_satang'],
                'signed_satang' => $signed,
                'bucket_id' => $bucket?->id,
                'bucket_name' => $bucket?->name,
                'vat_satang' => $prepared['vat_satang'],
                'wht_satang' => $prepared['wht_satang'],
                'tax_effective_date' => $hasTax ? $prepared['effective_date'] : null,
                'tax_type' => $hasTax ? ($prepared['vat_satang'] !== null && $prepared['wht_satang'] !== null ? 'VAT+WHT' : ($prepared['vat_satang'] !== null ? 'VAT' : 'WHT')) : null,
                'tax_direction' => $hasTax ? ($prepared['kind'] === LedgerTransaction::KIND_INCOME ? 'sale' : 'purchase') : null,
                'tax_event_id' => ($hasTax || $itemId !== null) ? 'tax_'.bin2hex(random_bytes(10)) : null,
                'reverses_id' => null,
                'idempotency_key' => $idempotencyKey,
                'payload_hash' => $hash,
                'source' => $itemId === null ? 'manual' : 'pending_settlement',
                'actor_scope' => LedgerGate::SCOPE_WRITER,
                'confirmed_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $transaction = $this->findOwned($connection, $tenant->id, $id);
            $result = ['transaction' => $transaction, 'replayed' => false];
            if ($itemId !== null) {
                $this->fireHook('settlement:entry', [$id]);
                $connection->table('pending_settlements')->insert([
                    'tenant_id' => $tenant->id, 'pending_item_id' => $itemId, 'transaction_id' => $id,
                    'cash_satang' => $transaction->amountSatang, 'wht_satang' => $transaction->whtSatang ?? 0,
                    'vat_satang' => $transaction->vatSatang, 'effective_date' => $transaction->effectiveDate,
                    'idempotency_key' => $idempotencyKey, 'created_at' => $now,
                ]);
                $connection->table('pending_items')->where('tenant_id', $tenant->id)->where('id', $itemId)->update([
                    'settled_satang' => $settled,
                    'status' => $settled === $item->amountSatang ? 'settled' : 'partially_settled',
                    'updated_at' => $now,
                ]);
                $this->fireHook('settlement:linked', [$id]);
                $result['item'] = PendingLedger::requireItem($connection, $tenant->id, $itemId);
            }
            $this->storeIdempotency($connection, $tenant->id, $idempotencyKey, $hash, $transaction);

            return $result;
        });
    }

    /**
     * Record an atomic same-tenant dual-leg transfer. Both accounts change in
     * one transaction and net cash stays the same (E01-REQ-16).
     *
     * @param  array<string, mixed>  $input  from_account_id, to_account_id, amount, effective_date, description
     * @return array{transaction: LedgerTransaction, replayed: bool}
     */
    public function recordTransfer(array $input, string $idempotencyKey, string $gateToken, int $actorId): array
    {
        $prepared = $this->prepareTransfer($input, $actorId);

        return $this->runInWriterTransaction(function (Connection $connection, Tenant $tenant) use ($prepared, $idempotencyKey, $gateToken, $actorId): array {
            $hash = self::payloadHash($prepared);

            $replay = $this->checkIdempotency($connection, $tenant->id, $idempotencyKey, $hash);
            if ($replay !== null) {
                return $replay;
            }

            $this->gate->verifyAndConsume($connection, $gateToken, $tenant, $actorId, LedgerGate::SCOPE_WRITER, $hash);

            $from = $this->requireActiveAccount($connection, $tenant->id, $prepared['from_account_id']);
            $to = $this->requireActiveAccount($connection, $tenant->id, $prepared['to_account_id']);

            $amount = $prepared['amount_satang'];
            $fromAfter = $from->balanceSatang - $amount;
            $toAfter = $to->balanceSatang + $amount;

            BalancePolicy::assert($from->type, $fromAfter, $from->creditLimitSatang);
            BalancePolicy::assert($to->type, $toAfter, $to->creditLimitSatang);

            $now = now()->toIso8601String();
            $description = $prepared['description'] !== '' ? $prepared['description'] : 'โอน '.$from->name.' → '.$to->name;

            $legs = [];
            $legs[] = $this->insertEntry($connection, [
                'tenant_id' => $tenant->id,
                'kind' => LedgerTransaction::KIND_TRANSFER,
                'status' => 'confirmed',
                'effective_date' => $prepared['effective_date'],
                'description' => $description,
                'account_id' => $from->id,
                'account_name' => $from->name,
                'counterpart_account_id' => $to->id,
                'counterpart_account_name' => $to->name,
                'counterparty_id' => null,
                'counterparty_name' => null,
                'amount_satang' => $amount,
                'signed_satang' => -$amount,
                'bucket_id' => null,
                'bucket_name' => null,
                'vat_satang' => null,
                'wht_satang' => null,
                'tax_effective_date' => null,
                'tax_type' => null,
                'tax_direction' => null,
                'tax_event_id' => null,
                'reverses_id' => null,
                'idempotency_key' => $idempotencyKey,
                'payload_hash' => $hash,
                'source' => 'manual',
                'actor_scope' => LedgerGate::SCOPE_WRITER,
                'confirmed_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $this->fireHook('transfer:first-leg', [$from->id, $to->id, $amount]);

            $this->updateAccountBalance($connection, $tenant->id, $from->id, $fromAfter);
            $this->updateAccountBalance($connection, $tenant->id, $to->id, $toAfter);

            $legs[] = $this->insertEntry($connection, [
                'tenant_id' => $tenant->id,
                'kind' => LedgerTransaction::KIND_TRANSFER,
                'status' => 'confirmed',
                'effective_date' => $prepared['effective_date'],
                'description' => $description,
                'account_id' => $to->id,
                'account_name' => $to->name,
                'counterpart_account_id' => $from->id,
                'counterpart_account_name' => $from->name,
                'counterparty_id' => null,
                'counterparty_name' => null,
                'amount_satang' => $amount,
                'signed_satang' => $amount,
                'bucket_id' => null,
                'bucket_name' => null,
                'vat_satang' => null,
                'wht_satang' => null,
                'tax_effective_date' => null,
                'tax_type' => null,
                'tax_direction' => null,
                'tax_event_id' => null,
                'reverses_id' => null,
                'idempotency_key' => null,
                'payload_hash' => $hash,
                'source' => 'manual',
                'actor_scope' => LedgerGate::SCOPE_WRITER,
                'confirmed_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $this->fireHook('transfer:second-leg', $legs);

            $transaction = $this->findOwned($connection, $tenant->id, $legs[0]);
            $this->storeIdempotency($connection, $tenant->id, $idempotencyKey, $hash, $transaction);

            return ['transaction' => $transaction, 'replayed' => false];
        });
    }

    /**
     * Append a linked reversal entry for a confirmed transaction and mark the
     * original voided. The original row is never deleted; balances return to
     * their exact pre-entry values (E01-REQ-18).
     *
     * @return array{transaction: LedgerTransaction, replayed: bool}
     */
    public function reverseTransaction(int $transactionId, string $idempotencyKey, string $gateToken, int $actorId, string $effectiveDate): array
    {
        $prepared = $this->prepareReversal($transactionId, $effectiveDate, $actorId);

        return $this->runInWriterTransaction(function (Connection $connection, Tenant $tenant) use ($prepared, $idempotencyKey, $gateToken, $actorId, $transactionId): array {
            $hash = self::payloadHash($prepared);

            $replay = $this->checkIdempotency($connection, $tenant->id, $idempotencyKey, $hash);
            if ($replay !== null) {
                return $replay;
            }

            $this->gate->verifyAndConsume($connection, $gateToken, $tenant, $actorId, LedgerGate::SCOPE_WRITER, $hash);

            $original = $this->findOwned($connection, $tenant->id, $transactionId);

            if ($original->isReversed()) {
                throw new LedgerRejectedException('ALREADY_REVERSED', 'รายการนี้ถูกกลับรายการไปแล้ว');
            }

            if ($original->isReversal()) {
                throw new LedgerRejectedException('CANNOT_REVERSE_REVERSAL', 'รายการกลับรายการกลับซ้ำไม่ได้');
            }

            $now = now()->toIso8601String();
            $description = 'กลับรายการ: '.($original->description !== '' ? $original->description : $original->kindLabel());
            $originalLegs = $this->transferLegsOf($connection, $tenant->id, $original);

            $counterpartDeltas = [];
            $primaryId = null;

            foreach ($originalLegs as $leg) {
                $account = $this->requireActiveAccount($connection, $tenant->id, $leg->accountId);
                $delta = -$leg->signedSatang;
                $counterpartDeltas[$leg->accountId] = ($counterpartDeltas[$leg->accountId] ?? 0) + $delta;

                if ($leg->id === $original->id) {
                    $primaryId = $account->id;
                }
            }

            $balances = [];
            foreach ($counterpartDeltas as $accountId => $delta) {
                $account = $this->requireActiveAccount($connection, $tenant->id, $accountId);
                $after = $account->balanceSatang + $delta;
                BalancePolicy::assert($account->type, $after, $account->creditLimitSatang);
                $balances[$accountId] = $after;
            }

            $reversalIds = [];
            $first = true;

            foreach ($originalLegs as $leg) {
                $account = $this->requireActiveAccount($connection, $tenant->id, $leg->accountId);
                $counterpartName = $leg->counterpartAccountName;
                $counterpartId = $leg->counterpartAccountId;

                $reversalIds[] = $this->insertEntry($connection, [
                    'tenant_id' => $tenant->id,
                    'kind' => LedgerTransaction::KIND_REVERSAL,
                    'status' => 'confirmed',
                    'effective_date' => $prepared['effective_date'],
                    'description' => $description,
                    'account_id' => $account->id,
                    'account_name' => $account->name,
                    'counterpart_account_id' => $counterpartId,
                    'counterpart_account_name' => $counterpartName,
                    'counterparty_id' => $leg->counterpartyId,
                    'counterparty_name' => $leg->counterpartyName,
                    'amount_satang' => $leg->amountSatang,
                    'signed_satang' => -$leg->signedSatang,
                    'bucket_id' => $leg->bucketId,
                    'bucket_name' => $leg->bucketName,
                    'vat_satang' => $first ? $leg->vatSatang : null,
                    'wht_satang' => $first ? $leg->whtSatang : null,
                    'tax_effective_date' => null,
                    'tax_type' => $first ? $leg->taxType : null,
                    'tax_direction' => $first ? $leg->taxDirection : null,
                    'tax_event_id' => null,
                    'reverses_id' => $leg->id,
                    'idempotency_key' => $first ? $idempotencyKey : null,
                    'payload_hash' => $hash,
                    'source' => 'manual',
                    'actor_scope' => LedgerGate::SCOPE_WRITER,
                    'confirmed_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                if ($first) {
                    $this->fireHook('reversal:first-leg', $reversalIds);
                }

                $first = false;
            }

            foreach ($balances as $accountId => $after) {
                $this->updateAccountBalance($connection, $tenant->id, (int) $accountId, $after);
            }

            if ($original->kind === LedgerTransaction::KIND_EXPENSE && $original->bucketId !== null) {
                $bucket = $this->findBucket($connection, $tenant->id, $original->bucketId);
                if ($bucket !== null && (string) $bucket->status === 'active') {
                    $this->updateBucketBalance($connection, $tenant->id, (int) $bucket->id, (int) $bucket->balance_satang + $original->amountSatang);
                }
            }

            foreach ($originalLegs as $leg) {
                $this->markVoided($connection, $tenant->id, $leg->id, $now);
            }

            if ($original->source === 'pending_settlement') {
                $link = $connection->table('pending_settlements')->where('tenant_id', $tenant->id)
                    ->where('transaction_id', $transactionId)->where('status', 'confirmed')->first();
                if (! $link || $link->cash_satang !== $original->amountSatang || $link->wht_satang !== ($original->whtSatang ?? 0)) {
                    throw new LedgerRejectedException('SETTLEMENT_LINK_INVALID', 'ข้อมูลการชำระไม่ตรงกับรายการเงิน');
                }
                $item = PendingLedger::requireItem($connection, $tenant->id, $link->pending_item_id);
                if ($item->counterpartyId !== $original->counterpartyId || $link->vat_satang !== $original->vatSatang || $item->settledSatang < $link->cash_satang + $link->wht_satang) {
                    throw new LedgerRejectedException('SETTLEMENT_LINK_INVALID', 'ยอดชำระไม่ตรงกับรายการค้าง');
                }
                $settled = $item->settledSatang - $link->cash_satang - $link->wht_satang;
                $connection->table('pending_settlements')->where('tenant_id', $tenant->id)->where('id', $link->id)
                    ->update(['status' => 'reversed']);
                $connection->table('pending_items')->where('tenant_id', $tenant->id)->where('id', $item->id)->update([
                    'settled_satang' => $settled,
                    'status' => $item->status === 'cancelled' ? 'cancelled' : ($settled === 0 ? 'pending' : 'partially_settled'),
                    'updated_at' => $now,
                ]);
                $this->fireHook('reversal:pending', [$transactionId]);
            }

            $reversal = $this->findOwned($connection, $tenant->id, $reversalIds[0]);
            $this->storeIdempotency($connection, $tenant->id, $idempotencyKey, $hash, $reversal);

            return ['transaction' => $reversal, 'replayed' => false];
        });
    }

    /**
     * @template T
     *
     * @param  \Closure(Connection, Tenant): T  $callback
     * @return T
     */
    private function runInWriterTransaction(\Closure $callback): mixed
    {
        $tenant = $this->ledger->tenant();
        $this->ensureWritable($tenant);

        $map = self::$activePdos ??= new WeakMap;

        try {
            $connection = $this->database->connection((string) $tenant->dbPath);
            $pdo = $connection->getPdo();
            $connection->beginTransaction();
            $map[$pdo] = true;

            try {
                $result = $callback($connection, $tenant);
                $connection->commit();

                return $result;
            } catch (\Throwable $e) {
                $connection->rollBack();

                throw $e;
            } finally {
                unset($map[$pdo]);
            }
        } finally {
            $this->database->purge();
        }
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function prepareIncomeExpense(array $input, int $actorId): array
    {
        $kind = (string) ($input['kind'] ?? '');

        if (! in_array($kind, [LedgerTransaction::KIND_INCOME, LedgerTransaction::KIND_EXPENSE], true)) {
            throw new LedgerRejectedException('KIND_INVALID', 'ชนิดรายการไม่ถูกต้อง');
        }

        $accountId = (int) ($input['account_id'] ?? 0);
        if ($accountId <= 0) {
            throw new LedgerRejectedException('ACCOUNT_REQUIRED', 'กรุณาเลือกบัญชีเงินจริง');
        }

        $amount = $this->parsePositiveAmount((string) ($input['amount'] ?? ''));
        $date = $this->normalizeDate((string) ($input['effective_date'] ?? ''));
        $description = $this->normalizeDescription((string) ($input['description'] ?? ''));

        $rawBucket = $input['bucket_id'] ?? null;
        $bucketId = $rawBucket !== null && $rawBucket !== '' ? (int) $rawBucket : null;

        if ($bucketId !== null && $kind === LedgerTransaction::KIND_INCOME) {
            throw new LedgerRejectedException('BUCKET_TAG_EXPENSE_ONLY', 'ผูกกระเป๋าจัดสรรได้เฉพาะรายจ่าย');
        }

        $rawCounterparty = $input['counterparty_id'] ?? null;
        $counterpartyId = $rawCounterparty !== null && $rawCounterparty !== '' ? (int) $rawCounterparty : null;
        if ($counterpartyId !== null) {
            $this->assertCounterpartyUsable($counterpartyId);
        }

        $this->assertAccountUsable($accountId);

        return self::bindPayload([
            'operation' => 'income_expense',
            'kind' => $kind,
            'account_id' => $accountId,
            'amount_satang' => $amount,
            'effective_date' => $date,
            'description' => $description,
            'bucket_id' => $bucketId,
            'counterparty_id' => $counterpartyId,
            'vat_satang' => $this->parseOptionalTax($input['vat'] ?? null, 'VAT'),
            'wht_satang' => $this->parseOptionalTax($input['wht'] ?? null, 'WHT'),
        ], $actorId);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function prepareTransfer(array $input, int $actorId): array
    {
        $fromId = (int) ($input['from_account_id'] ?? 0);
        $toId = (int) ($input['to_account_id'] ?? 0);

        if ($fromId <= 0 && $toId <= 0) {
            throw new LedgerRejectedException('TRANSFER_FROM_REQUIRED', 'กรุณาเลือกบัญชีต้นทาง');
        }

        if ($fromId <= 0) {
            throw new LedgerRejectedException('TRANSFER_FROM_REQUIRED', 'กรุณาเลือกบัญชีต้นทาง');
        }

        if ($toId <= 0) {
            throw new LedgerRejectedException('TRANSFER_TO_REQUIRED', 'กรุณาเลือกบัญชีปลายทาง');
        }

        if ($fromId === $toId) {
            throw new LedgerRejectedException('TRANSFER_SAME_ACCOUNT', 'กรุณาเลือกบัญชีต้นทางและปลายทางที่ต่างกัน');
        }

        $this->assertAccountUsable($fromId);
        $this->assertAccountUsable($toId);

        return self::bindPayload([
            'operation' => 'transfer',
            'from_account_id' => $fromId,
            'to_account_id' => $toId,
            'amount_satang' => $this->parsePositiveAmount((string) ($input['amount'] ?? '')),
            'effective_date' => $this->normalizeDate((string) ($input['effective_date'] ?? '')),
            'description' => $this->normalizeDescription((string) ($input['description'] ?? '')),
        ], $actorId);
    }

    /**
     * @return array<string, mixed>
     */
    public function prepareReversal(int $transactionId, string $effectiveDate, int $actorId): array
    {
        return self::bindPayload([
            'operation' => 'reversal',
            'transaction_id' => $transactionId,
            'effective_date' => $this->normalizeDate($effectiveDate),
        ], $actorId);
    }

    private function assertAccountUsable(int $accountId): void
    {
        $tenant = $this->ledger->tenant();
        $connection = $this->database->connection((string) $tenant->dbPath);

        try {
            $row = $connection->table('financial_accounts')
                ->where('tenant_id', $tenant->id)
                ->where('id', $accountId)
                ->first();

            if ($row === null) {
                throw new LedgerRejectedException('ACCOUNT_NOT_FOUND', 'ไม่พบบัญชีนี้ในบัญชีของคุณ');
            }

            if ((string) $row->status === 'closed') {
                throw new LedgerRejectedException('ACCOUNT_CLOSED', 'บัญชีนี้ปิดแล้ว รับรายการใหม่ไม่ได้');
            }
        } finally {
            $this->database->purge();
        }
    }

    /**
     * Counterparty links are tenant-scoped and fail closed: another tenant's
     * id (COUNTERPARTY_NOT_FOUND), missing id, or archived row are rejected
     * before any gate is bound or balance touched (E02-REQ-03).
     */
    private function assertCounterpartyUsable(int $counterpartyId): void
    {
        $tenant = $this->ledger->tenant();
        $connection = $this->database->connection((string) $tenant->dbPath);

        try {
            if (! $connection->getSchemaBuilder()->hasTable('counterparties')) {
                throw new LedgerRejectedException('COUNTERPARTY_NOT_FOUND', 'ไม่พบคู่ค้านี้ในบัญชีของคุณ');
            }

            $row = $connection->table('counterparties')
                ->where('tenant_id', $tenant->id)
                ->where('id', $counterpartyId)
                ->first();

            if ($row === null) {
                throw new LedgerRejectedException('COUNTERPARTY_NOT_FOUND', 'ไม่พบคู่ค้านี้ในบัญชีของคุณ');
            }

            if ((string) $row->status === 'archived') {
                throw new LedgerRejectedException('COUNTERPARTY_ARCHIVED', 'คู่ค้านี้เก็บถาวรแล้ว เลือกผูกกับรายการใหม่ไม่ได้');
            }
        } finally {
            $this->database->purge();
        }
    }

    /**
     * Bind the verified actor into the hash so a gate/request issued for one
     * user cannot be replayed by another.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private static function bindPayload(array $payload, int $actorId): array
    {
        $payload['actor_id'] = $actorId;

        return $payload;
    }

    /**
     * @return list<LedgerTransaction>
     */
    private function transferLegsOf(Connection $connection, string $tenantId, LedgerTransaction $original): array
    {
        if ($original->kind === LedgerTransaction::KIND_TRANSFER) {
            $pair = $this->findTransferLeg($connection, $tenantId, $original);

            // One leg alone would move money on one side only, so a transfer without its own
            // confirmed other leg is refused.
            if ($pair === null || $pair->isReversed()) {
                throw new LedgerRejectedException('TRANSFER_PAIR_BROKEN', 'กลับรายการโอนนี้ไม่ได้ เพราะข้อมูลสองขาของรายการไม่ตรงกัน');
            }

            return [$original, $pair];
        }

        if ($original->isReversal()) {
            $originals = [];

            if ($original->reversesId !== null) {
                $originals[] = $this->findOwned($connection, $tenantId, $original->reversesId);
            }

            if ($original->isTransferLeg() && $original->counterpartAccountId !== null && $original->reversesId !== null) {
                $pair = $this->findTransferLeg($connection, $tenantId, $originals[0]);
                if ($pair !== null && $pair->id !== $originals[0]->id) {
                    $originals[] = $pair;
                }
            }

            return $originals !== [] ? $originals : [$original];
        }

        return [$original];
    }

    private function findTransferLeg(Connection $connection, string $tenantId, LedgerTransaction $leg): ?LedgerTransaction
    {
        $row = TransferPair::otherLeg($connection, $tenantId, $leg->id);

        return $row !== null ? $this->hydrate($row) : null;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function insertEntry(Connection $connection, array $data): int
    {
        return (int) $connection->table('ledger_transactions')->insertGetId($data);
    }

    private function markVoided(Connection $connection, string $tenantId, int $id, string $now): void
    {
        $connection->table('ledger_transactions')
            ->where('tenant_id', $tenantId)
            ->where('id', $id)
            ->where('status', 'confirmed')
            ->update(['status' => 'voided', 'updated_at' => $now]);
    }

    private function updateAccountBalance(Connection $connection, string $tenantId, int $accountId, int $newBalance): void
    {
        $connection->table('financial_accounts')
            ->where('tenant_id', $tenantId)
            ->where('id', $accountId)
            ->update(['balance_satang' => $newBalance, 'updated_at' => now()->toIso8601String()]);
    }

    private function updateBucketBalance(Connection $connection, string $tenantId, int $bucketId, int $newBalance): void
    {
        BalancePolicy::assertStorable($newBalance);

        $connection->table('allocation_buckets')
            ->where('tenant_id', $tenantId)
            ->where('id', $bucketId)
            ->update(['balance_satang' => $newBalance, 'updated_at' => now()->toIso8601String()]);
    }

    /**
     * @return array{transaction: LedgerTransaction, replayed: bool}|null
     */
    private function checkIdempotency(Connection $connection, string $tenantId, string $idempotencyKey, string $hash): ?array
    {
        if (strlen($idempotencyKey) < 8 || strlen($idempotencyKey) > 128 || preg_match('/^[A-Za-z0-9_\-:.]{8,128}$/D', $idempotencyKey) !== 1) {
            throw new LedgerRejectedException('IDEMPOTENCY_KEY_INVALID', 'รหัสคำขอไม่ถูกต้อง');
        }

        $row = $connection->table('ledger_idempotency')
            ->where('tenant_id', $tenantId)
            ->where('idempotency_key', $idempotencyKey)
            ->first();

        if ($row === null) {
            return null;
        }

        if (! hash_equals((string) $row->payload_hash, $hash)) {
            throw new LedgerRejectedException('IDEMPOTENCY_CONFLICT', 'รหัสคำขอเดิมถูกใช้กับเนื้อหารายการที่ต่างออกไป');
        }

        $transaction = $this->findOwned($connection, $tenantId, (int) $row->transaction_id);

        return ['transaction' => $transaction, 'replayed' => true];
    }

    private function storeIdempotency(Connection $connection, string $tenantId, string $idempotencyKey, string $hash, LedgerTransaction $transaction): void
    {
        try {
            $connection->table('ledger_idempotency')->insert([
                'tenant_id' => $tenantId,
                'idempotency_key' => $idempotencyKey,
                'payload_hash' => $hash,
                'transaction_id' => $transaction->id,
                'result_json' => json_encode(['transaction_id' => $transaction->id, 'kind' => $transaction->kind], JSON_UNESCAPED_UNICODE),
                'created_at' => now()->toIso8601String(),
            ]);
        } catch (UniqueConstraintViolationException) {
            throw new LedgerRejectedException('IDEMPOTENCY_CONFLICT', 'รหัสคำขอเดิมถูกใช้ไปแล้ว');
        }
    }

    private function requireActiveAccount(Connection $connection, string $tenantId, int $accountId): FinancialAccount
    {
        $row = $connection->table('financial_accounts')
            ->where('tenant_id', $tenantId)
            ->where('id', $accountId)
            ->first();

        if ($row === null) {
            throw new LedgerRejectedException('ACCOUNT_NOT_FOUND', 'ไม่พบบัญชีนี้ในบัญชีของคุณ');
        }

        if ((string) $row->status === 'closed') {
            throw new LedgerRejectedException('ACCOUNT_CLOSED', 'บัญชีนี้ปิดแล้ว รับรายการใหม่ไม่ได้');
        }

        return new FinancialAccount(
            id: (int) $row->id,
            tenantId: (string) $row->tenant_id,
            name: (string) $row->name,
            type: (string) $row->type,
            balanceSatang: (int) $row->balance_satang,
            creditLimitSatang: $row->credit_limit_satang !== null ? (int) $row->credit_limit_satang : null,
            status: (string) $row->status,
        );
    }

    private function requireActiveBucket(Connection $connection, string $tenantId, int $bucketId): AllocationBucket
    {
        $row = $connection->table('allocation_buckets')
            ->where('tenant_id', $tenantId)
            ->where('id', $bucketId)
            ->first();

        if ($row === null) {
            throw new LedgerRejectedException('BUCKET_NOT_FOUND', 'ไม่พบกระเป๋านี้ในบัญชีของคุณ');
        }

        if ((string) $row->status === 'archived') {
            throw new LedgerRejectedException('BUCKET_ARCHIVED', 'กระเป๋านี้เก็บถาวรแล้ว แก้ไขไม่ได้');
        }

        return new AllocationBucket(
            id: (int) $row->id,
            tenantId: (string) $row->tenant_id,
            name: (string) $row->name,
            balanceSatang: (int) $row->balance_satang,
            status: (string) $row->status,
        );
    }

    private function requireCounterparty(Connection $connection, string $tenantId, int $counterpartyId, bool $existingLink): Counterparty
    {
        if (! $connection->getSchemaBuilder()->hasTable('counterparties')) {
            throw new LedgerRejectedException('COUNTERPARTY_NOT_FOUND', 'ไม่พบคู่ค้านี้ในบัญชีของคุณ');
        }

        $row = $connection->table('counterparties')
            ->where('tenant_id', $tenantId)
            ->where('id', $counterpartyId)
            ->first();

        if ($row === null) {
            throw new LedgerRejectedException('COUNTERPARTY_NOT_FOUND', 'ไม่พบคู่ค้านี้ในบัญชีของคุณ');
        }

        if (! $existingLink && (string) $row->status === 'archived') {
            throw new LedgerRejectedException('COUNTERPARTY_ARCHIVED', 'คู่ค้านี้เก็บถาวรแล้ว เลือกผูกกับรายการใหม่ไม่ได้');
        }

        return new Counterparty(
            id: (int) $row->id,
            tenantId: (string) $row->tenant_id,
            name: (string) $row->name,
            roleHint: (string) $row->role_hint,
            taxId: null,
            email: null,
            phone: null,
            address: null,
            notes: null,
            status: (string) $row->status,
            archivedAt: null,
        );
    }

    private function findBucket(Connection $connection, string $tenantId, int $bucketId): ?object
    {
        return $connection->table('allocation_buckets')
            ->where('tenant_id', $tenantId)
            ->where('id', $bucketId)
            ->first();
    }

    private function findOwned(Connection $connection, string $tenantId, int $id): LedgerTransaction
    {
        $row = $connection->table('ledger_transactions')
            ->where('tenant_id', $tenantId)
            ->where('id', $id)
            ->first();

        if ($row === null) {
            throw new LedgerRejectedException('TRANSACTION_NOT_FOUND', 'ไม่พบรายการนี้ในบัญชีของคุณ');
        }

        return $this->hydrate($row);
    }

    private function hydrate(object $row): LedgerTransaction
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
            counterpartyId: isset($row->counterparty_id) ? (int) $row->counterparty_id : null,
            counterpartyName: isset($row->counterparty_name) ? (string) $row->counterparty_name : null,
        );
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

    /**
     * Blank / null means "not specified" (stored null, shown —); "0" is an
     * explicit zero (stored 0, shown ฿ 0.00). E01-REQ-17 / AD-11.
     */
    private function parseOptionalTax(mixed $raw, string $label): ?int
    {
        if ($raw === null) {
            return null;
        }

        if (! is_string($raw) && ! is_int($raw) && ! is_float($raw)) {
            throw new LedgerRejectedException(($label === 'VAT' ? 'VAT_INVALID' : 'WHT_INVALID'), 'ยอด '.$label.' ไม่ถูกต้อง');
        }

        $text = trim((string) $raw);

        if ($text === '') {
            return null;
        }

        $prefix = $label === 'VAT' ? 'VAT_' : 'WHT_';

        try {
            $satang = Satang::fromDecimalString($text);
        } catch (\InvalidArgumentException $e) {
            $code = $e->getMessage();
            throw new LedgerRejectedException($prefix.$code, match ($code) {
                'AMOUNT_TOO_MANY_DECIMALS' => 'ยอด '.$label.' มีทศนิยมได้ไม่เกิน 2 ตำแหน่ง',
                'AMOUNT_OVERFLOW' => 'ยอด '.$label.' เกินจำนวนสูงสุดที่รองรับ',
                default => 'กรุณากรอกยอด '.$label.' เป็นตัวเลข',
            });
        }

        if ($satang < 0) {
            throw new LedgerRejectedException($prefix.'NEGATIVE', 'ยอด '.$label.' ต้องไม่ติดลบ');
        }

        return $satang;
    }

    public static function percentOf(int $amountSatang, int $basisPoints): int
    {
        $numerator = $amountSatang * $basisPoints;

        return intdiv($numerator + 5000, 10000);
    }

    public function hasWritableTenant(): bool
    {
        try {
            $tenant = $this->ledger->tenant();

            return ! $tenant->readOnly();
        } catch (LedgerRejectedException) {
            return false;
        }
    }

    private function normalizeDate(string $date): string
    {
        $date = trim($date);

        if ($date === '') {
            return now()->toDateString();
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

    private function fireHook(string $stage, array $data): void
    {
        if (self::$midFlightHook !== null) {
            (self::$midFlightHook)($stage, $data);
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private static function normalizeForHash(array $payload): array
    {
        ksort($payload);

        foreach ($payload as $key => $value) {
            if (is_array($value)) {
                $payload[$key] = self::normalizeForHash($value);
            } elseif ($value === null) {
                continue;
            } elseif (is_bool($value)) {
                $payload[$key] = $value;
            } else {
                $payload[$key] = (string) $value;
            }
        }

        return $payload;
    }
}
