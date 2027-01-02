<?php

namespace App\Domain\Ledger;

use PDO;

/**
 * v6 tenant ledger schema installed for new tenants and upgraded in place
 * from v4 or v5 (E02-REQ-22). Every business row carries tenant_id so queries are
 * scoped per tenant. Confirmed ledger entries stay immutable through triggers.
 */
final class LedgerSchema
{
    public static function install(PDO $pdo): void
    {
        $pdo->exec('CREATE TABLE IF NOT EXISTS tenant_settings (
            tenant_id TEXT NOT NULL,
            key TEXT NOT NULL,
            value TEXT NOT NULL,
            updated_at TEXT NOT NULL,
            PRIMARY KEY (tenant_id, key)
        )');

        $pdo->exec('CREATE TABLE IF NOT EXISTS financial_accounts (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            tenant_id TEXT NOT NULL,
            name TEXT NOT NULL,
            name_key TEXT NOT NULL,
            type TEXT NOT NULL CHECK (type IN (\'cash\', \'bank\', \'credit_card\')),
            balance_satang INTEGER NOT NULL DEFAULT 0,
            opening_balance_satang INTEGER NOT NULL DEFAULT 0,
            opening_date TEXT,
            credit_limit_satang INTEGER,
            status TEXT NOT NULL DEFAULT \'active\' CHECK (status IN (\'active\', \'closed\')),
            closed_at TEXT,
            created_at TEXT NOT NULL,
            updated_at TEXT NOT NULL,
            UNIQUE (tenant_id, name_key)
        )');

        $pdo->exec('CREATE INDEX IF NOT EXISTS financial_accounts_tenant_status ON financial_accounts (tenant_id, status)');

        $pdo->exec('CREATE TABLE IF NOT EXISTS allocation_buckets (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            tenant_id TEXT NOT NULL,
            name TEXT NOT NULL,
            name_key TEXT NOT NULL,
            balance_satang INTEGER NOT NULL DEFAULT 0,
            status TEXT NOT NULL DEFAULT \'active\' CHECK (status IN (\'active\', \'archived\')),
            archived_at TEXT,
            created_at TEXT NOT NULL,
            updated_at TEXT NOT NULL,
            UNIQUE (tenant_id, name_key)
        )');

        $pdo->exec('CREATE INDEX IF NOT EXISTS allocation_buckets_tenant_status ON allocation_buckets (tenant_id, status)');

        $pdo->exec('CREATE TABLE IF NOT EXISTS counterparties (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            tenant_id TEXT NOT NULL,
            name TEXT NOT NULL,
            name_key TEXT NOT NULL,
            role_hint TEXT NOT NULL DEFAULT \'general\' CHECK (role_hint IN (\'general\', \'customer\', \'vendor\', \'both\')),
            tax_id TEXT,
            email TEXT,
            phone TEXT,
            address TEXT,
            notes TEXT,
            status TEXT NOT NULL DEFAULT \'active\' CHECK (status IN (\'active\', \'archived\')),
            archived_at TEXT,
            created_at TEXT NOT NULL,
            updated_at TEXT NOT NULL,
            UNIQUE (tenant_id, name_key)
        )');

        $pdo->exec('CREATE INDEX IF NOT EXISTS counterparties_tenant_status ON counterparties (tenant_id, status)');

        $pdo->exec('CREATE TABLE IF NOT EXISTS ledger_transactions (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            tenant_id TEXT NOT NULL,
            kind TEXT NOT NULL CHECK (kind IN (\'income\', \'expense\', \'transfer\', \'reversal\')),
            status TEXT NOT NULL DEFAULT \'confirmed\' CHECK (status IN (\'confirmed\', \'voided\')),
            effective_date TEXT NOT NULL,
            description TEXT NOT NULL DEFAULT \'\',
            account_id INTEGER NOT NULL,
            account_name TEXT NOT NULL,
            counterpart_account_id INTEGER,
            counterpart_account_name TEXT,
            counterparty_id INTEGER,
            counterparty_name TEXT,
            amount_satang INTEGER NOT NULL,
            signed_satang INTEGER NOT NULL,
            bucket_id INTEGER,
            bucket_name TEXT,
            vat_satang INTEGER,
            wht_satang INTEGER,
            tax_effective_date TEXT,
            tax_type TEXT,
            tax_direction TEXT,
            tax_event_id TEXT,
            reverses_id INTEGER,
            idempotency_key TEXT,
            payload_hash TEXT,
            source TEXT NOT NULL DEFAULT \'manual\',
            actor_scope TEXT NOT NULL DEFAULT \'writer\',
            confirmed_at TEXT NOT NULL,
            created_at TEXT NOT NULL,
            updated_at TEXT NOT NULL
        )');

        $pdo->exec('CREATE INDEX IF NOT EXISTS ledger_transactions_tenant_date ON ledger_transactions (tenant_id, effective_date, id)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS ledger_transactions_tenant_account ON ledger_transactions (tenant_id, account_id)');
        $pdo->exec('CREATE UNIQUE INDEX IF NOT EXISTS ledger_transactions_tenant_idem ON ledger_transactions (tenant_id, idempotency_key) WHERE idempotency_key IS NOT NULL');
        $pdo->exec('CREATE UNIQUE INDEX IF NOT EXISTS ledger_transactions_tenant_reversal ON ledger_transactions (tenant_id, reverses_id) WHERE reverses_id IS NOT NULL');
        $pdo->exec('CREATE INDEX IF NOT EXISTS ledger_transactions_tenant_counterparty ON ledger_transactions (tenant_id, counterparty_id)');

        $pdo->exec('CREATE TABLE IF NOT EXISTS ledger_idempotency (
            tenant_id TEXT NOT NULL,
            idempotency_key TEXT NOT NULL,
            payload_hash TEXT NOT NULL,
            transaction_id INTEGER NOT NULL,
            result_json TEXT NOT NULL,
            created_at TEXT NOT NULL,
            PRIMARY KEY (tenant_id, idempotency_key)
        )');

        $pdo->exec('CREATE TABLE IF NOT EXISTS ledger_write_gates (
            gate_id TEXT PRIMARY KEY,
            tenant_id TEXT NOT NULL,
            actor_id INTEGER NOT NULL,
            actor_scope TEXT NOT NULL CHECK (actor_scope IN (\'writer\', \'approver\')),
            purpose TEXT NOT NULL,
            payload_hash TEXT NOT NULL,
            payload_json TEXT NOT NULL,
            issued_at INTEGER NOT NULL,
            expires_at INTEGER NOT NULL,
            consumed_at INTEGER
        )');

        $pdo->exec('CREATE INDEX IF NOT EXISTS ledger_write_gates_tenant ON ledger_write_gates (tenant_id, consumed_at)');

        self::installPendingTables($pdo);
        self::replaceLedgerTransactionTriggers($pdo);
        self::installGuards($pdo);
    }

    /**
     * Guards added after v5 shipped. They use plain SQLite only, so D1 behaves
     * the same. CREATE ... IF NOT EXISTS keeps an existing trigger: give a
     * changed rule a new name.
     */
    public static function installGuards(PDO $pdo): void
    {
        foreach (self::guards() as $name => $body) {
            $pdo->exec('CREATE TRIGGER IF NOT EXISTS '.$name.' '.$body);
        }
    }

    public static function hasGuards(PDO $pdo): bool
    {
        $names = array_keys(self::guards());
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM sqlite_master WHERE type = \'trigger\' AND name IN ('
            .implode(',', array_fill(0, count($names), '?')).')');
        $stmt->execute($names);

        return (int) $stmt->fetchColumn() === count($names);
    }

    /**
     * @return array<string, string> trigger name => definition
     */
    private static function guards(): array
    {
        $guards = [
            // INSERT OR REPLACE removes the colliding row without firing the delete trigger, so the insert
            // itself refuses a collision on the primary key or any unique index (E01-REQ-59). A new unique
            // index on this table belongs here too.
            'ledger_transactions_guard_replace' => 'BEFORE INSERT ON ledger_transactions
                WHEN EXISTS (SELECT 1 FROM ledger_transactions WHERE id = NEW.id)
                  OR EXISTS (SELECT 1 FROM ledger_transactions WHERE tenant_id = NEW.tenant_id AND idempotency_key = NEW.idempotency_key)
                  OR EXISTS (SELECT 1 FROM ledger_transactions WHERE tenant_id = NEW.tenant_id AND reverses_id = NEW.reverses_id)
                BEGIN SELECT RAISE(ABORT, \'LEDGER_IMMUTABLE\'); END',
            // UPDATE OR REPLACE onto another row\'s id would remove that row the same way.
            'ledger_transactions_guard_id' => 'BEFORE UPDATE ON ledger_transactions
                WHEN NEW.id IS NOT OLD.id
                BEGIN SELECT RAISE(ABORT, \'LEDGER_IMMUTABLE\'); END',
        ];

        // Money stays within ±(2^53 - 1) satang (E01-REQ-58). Entry amounts cannot be updated at all.
        $money = [
            'ledger_transactions' => [['amount_satang', 'signed_satang', 'vat_satang', 'wht_satang'], ['insert']],
            'financial_accounts' => [['balance_satang', 'opening_balance_satang', 'credit_limit_satang'], ['insert', 'update']],
            'allocation_buckets' => [['balance_satang'], ['insert', 'update']],
        ];

        foreach ($money as $table => [$columns, $events]) {
            // The column's INTEGER affinity applies first, so typeof catches other text, fractions and the
            // REAL that an overflowing sum turns into. NULL passes where the column allows it.
            $outside = implode(' OR ', array_map(
                static fn (string $column): string => '(NEW.'.$column.' IS NOT NULL AND (typeof(NEW.'.$column.') <> \'integer\''
                    .' OR NEW.'.$column.' NOT BETWEEN -'.Satang::MAX_STORED.' AND '.Satang::MAX_STORED.'))',
                $columns,
            ));

            foreach ($events as $event) {
                // Only a write to a money column is checked, so renaming or closing a row never fails on it.
                $of = $event === 'update' ? ' OF '.implode(', ', $columns) : '';
                $guards[$table.'_range_'.$event] = 'BEFORE '.strtoupper($event).$of.' ON '.$table.'
                    WHEN '.$outside.'
                    BEGIN SELECT RAISE(ABORT, \'SATANG_OUT_OF_RANGE\'); END';
            }
        }

        return $guards;
    }

    /**
     * Confirmed ledger entries are immutable (AD-11): only LedgerWriter on
     * its own guarded PDO may insert, and the only allowed update is the
     * confirmed -> voided transition made by a linked reversal. Deletes are
     * always rejected. Direct SQL outside LedgerWriter aborts. Re-installed
     * idempotently by the v4 -> v5 upgrade after adding counterparty columns.
     */
    public static function replaceLedgerTransactionTriggers(PDO $pdo): void
    {
        $pdo->exec('DROP TRIGGER IF EXISTS ledger_transactions_guard_insert');
        $pdo->exec('DROP TRIGGER IF EXISTS ledger_transactions_guard_update');
        $pdo->exec('DROP TRIGGER IF EXISTS ledger_transactions_guard_delete');

        $pdo->exec('CREATE TRIGGER ledger_transactions_guard_insert BEFORE INSERT ON ledger_transactions
            WHEN ledger_writer_guard() = 0
            BEGIN SELECT RAISE(ABORT, \'WRITER_GUARD_REQUIRED\'); END');

        $pdo->exec('CREATE TRIGGER ledger_transactions_guard_delete BEFORE DELETE ON ledger_transactions
            BEGIN SELECT RAISE(ABORT, \'LEDGER_IMMUTABLE\'); END');

        $pdo->exec('CREATE TRIGGER ledger_transactions_guard_update BEFORE UPDATE ON ledger_transactions
            WHEN ledger_writer_guard() = 0
              OR NEW.status <> \'voided\' OR OLD.status <> \'confirmed\'
              OR NEW.tenant_id IS NOT OLD.tenant_id
              OR NEW.kind IS NOT OLD.kind
              OR NEW.effective_date IS NOT OLD.effective_date
              OR NEW.description IS NOT OLD.description
              OR NEW.account_id IS NOT OLD.account_id
              OR NEW.account_name IS NOT OLD.account_name
              OR NEW.counterpart_account_id IS NOT OLD.counterpart_account_id
              OR NEW.counterpart_account_name IS NOT OLD.counterpart_account_name
              OR NEW.counterparty_id IS NOT OLD.counterparty_id
              OR NEW.counterparty_name IS NOT OLD.counterparty_name
              OR NEW.amount_satang IS NOT OLD.amount_satang
              OR NEW.signed_satang IS NOT OLD.signed_satang
              OR NEW.bucket_id IS NOT OLD.bucket_id
              OR NEW.bucket_name IS NOT OLD.bucket_name
              OR NEW.vat_satang IS NOT OLD.vat_satang
              OR NEW.wht_satang IS NOT OLD.wht_satang
              OR NEW.tax_effective_date IS NOT OLD.tax_effective_date
              OR NEW.tax_type IS NOT OLD.tax_type
              OR NEW.tax_direction IS NOT OLD.tax_direction
              OR NEW.tax_event_id IS NOT OLD.tax_event_id
              OR NEW.reverses_id IS NOT OLD.reverses_id
              OR NEW.idempotency_key IS NOT OLD.idempotency_key
              OR NEW.payload_hash IS NOT OLD.payload_hash
              OR NEW.source IS NOT OLD.source
              OR NEW.actor_scope IS NOT OLD.actor_scope
              OR NEW.confirmed_at IS NOT OLD.confirmed_at
              OR NEW.created_at IS NOT OLD.created_at
            BEGIN SELECT RAISE(ABORT, \'LEDGER_IMMUTABLE\'); END');
    }

    public static function installPendingTables(PDO $pdo): void
    {
        $limit = Satang::MAX_STORED;
        $pdo->exec(<<<SQL
            CREATE TABLE IF NOT EXISTS pending_items (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                tenant_id TEXT NOT NULL,
                direction TEXT NOT NULL CHECK (direction IN ('receivable','payable')),
                counterparty_id INTEGER,
                amount_satang INTEGER NOT NULL CHECK (typeof(amount_satang) = 'integer' AND amount_satang BETWEEN 1 AND $limit),
                settled_satang INTEGER NOT NULL DEFAULT 0 CHECK (typeof(settled_satang) = 'integer' AND settled_satang BETWEEN 0 AND amount_satang),
                expected_wht_satang INTEGER CHECK (expected_wht_satang IS NULL OR (typeof(expected_wht_satang) = 'integer' AND expected_wht_satang >= 0 AND expected_wht_satang < amount_satang)),
                due_date TEXT NOT NULL,
                status TEXT NOT NULL DEFAULT 'pending',
                description TEXT NOT NULL DEFAULT '',
                reference_code TEXT,
                source TEXT DEFAULT 'manual' CHECK (source IN ('manual','recurring_auto','document')),
                recurring_bill_id INTEGER, period_year INTEGER, period_month INTEGER,
                created_at TEXT NOT NULL, updated_at TEXT NOT NULL,
                CHECK (status = 'cancelled' OR (status = 'pending' AND settled_satang = 0)
                    OR (status = 'partially_settled' AND settled_satang > 0 AND settled_satang < amount_satang)
                    OR (status = 'settled' AND settled_satang = amount_satang))
            )
        SQL);
        $pdo->exec('CREATE INDEX IF NOT EXISTS pending_items_tenant_open ON pending_items (tenant_id, status, due_date)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS pending_items_tenant_counterparty ON pending_items (tenant_id, counterparty_id)');
        $pdo->exec(<<<'SQL'
            CREATE UNIQUE INDEX IF NOT EXISTS pending_items_recurring_period
            ON pending_items (tenant_id, recurring_bill_id, period_year, period_month)
            WHERE recurring_bill_id IS NOT NULL
        SQL);
        $pdo->exec(<<<SQL
            CREATE TABLE IF NOT EXISTS recurring_schedules (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                tenant_id TEXT NOT NULL,
                name TEXT NOT NULL,
                name_key TEXT NOT NULL,
                amount_satang INTEGER NOT NULL CHECK (typeof(amount_satang) = 'integer' AND amount_satang BETWEEN 1 AND $limit),
                is_end_of_month INTEGER NOT NULL DEFAULT 0 CHECK (is_end_of_month IN (0, 1)),
                day_of_month INTEGER NOT NULL DEFAULT 1 CHECK (day_of_month BETWEEN 1 AND 31),
                counterparty_id INTEGER,
                active INTEGER NOT NULL DEFAULT 1 CHECK (active IN (0, 1)),
                created_at TEXT NOT NULL,
                updated_at TEXT NOT NULL,
                UNIQUE (tenant_id, name_key)
            )
        SQL);
        $pdo->exec('CREATE INDEX IF NOT EXISTS recurring_schedules_tenant_active ON recurring_schedules (tenant_id, active)');
        $pdo->exec(<<<SQL
            CREATE TABLE IF NOT EXISTS pending_settlements (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                tenant_id TEXT NOT NULL, pending_item_id INTEGER NOT NULL, transaction_id INTEGER NOT NULL,
                cash_satang INTEGER NOT NULL CHECK (typeof(cash_satang) = 'integer' AND cash_satang BETWEEN 1 AND $limit),
                wht_satang INTEGER NOT NULL DEFAULT 0 CHECK (typeof(wht_satang) = 'integer' AND wht_satang BETWEEN 0 AND $limit - cash_satang),
                vat_satang INTEGER CHECK (vat_satang IS NULL OR (typeof(vat_satang) = 'integer' AND vat_satang >= 0 AND vat_satang < cash_satang + wht_satang)),
                effective_date TEXT NOT NULL,
                status TEXT NOT NULL DEFAULT 'confirmed' CHECK (status IN ('confirmed','reversed')),
                idempotency_key TEXT NOT NULL, created_at TEXT NOT NULL,
                UNIQUE (tenant_id, idempotency_key), UNIQUE (tenant_id, transaction_id)
            )
        SQL);
        $pdo->exec('CREATE INDEX IF NOT EXISTS pending_settlements_tenant_item ON pending_settlements (tenant_id, pending_item_id)');
    }
}
