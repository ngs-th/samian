<?php

namespace App\Domain\Ledger;

use PDO;

/**
 * v5 tenant ledger schema installed for new tenants and upgraded in place
 * from v4 (E02-REQ-01). Every business row carries tenant_id so queries are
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

        self::replaceLedgerTransactionTriggers($pdo);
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
}
