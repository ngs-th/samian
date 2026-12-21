<?php

namespace App\Domain\Ledger;

use PDO;

/**
 * S2 ledger schema installed into each tenant's SQLite database at provisioning
 * time. Every business row carries tenant_id so queries are scoped per tenant.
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
    }
}
