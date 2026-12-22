<?php

namespace App\Domain\Tenant\Support;

use App\Domain\Ledger\LedgerSchema;
use App\Domain\Tenant\Exceptions\InvalidTenantState;
use App\Domain\Tenant\Manifest;
use PDO;
use Throwable;

/**
 * Transactional per-tenant SQLite schema upgrade (E02-REQ-01). v4 -> v5 adds
 * the counterparties table, nullable counterparty columns on ledger_transactions
 * and reinstalls the immutability triggers (including the new columns) in one
 * IMMEDIATE transaction. Re-running is a no-op; unknown versions fail closed.
 */
final class TenantSchemaUpgrader
{
    public function upgrade(string $dbPath): void
    {
        try {
            $pdo = new PDO('sqlite:'.$dbPath, null, null, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);
            $pdo->exec('PRAGMA busy_timeout = 10000');
        } catch (Throwable $e) {
            throw new InvalidTenantState('TENANT_DATABASE_UNREADABLE');
        }

        try {
            $pdo->exec('BEGIN IMMEDIATE');

            try {
                $stmt = $pdo->query('SELECT schema_version FROM tenant_meta WHERE id = 1');
                $row = $stmt !== false ? $stmt->fetch() : false;
                $version = is_array($row) ? (string) ($row['schema_version'] ?? '') : '';

                if ($version === Manifest::SCHEMA_VERSION) {
                    $pdo->exec('COMMIT');

                    return;
                }

                if ($version !== '4') {
                    throw new InvalidTenantState('TENANT_SCHEMA_UNSUPPORTED');
                }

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

                $columns = [];
                foreach ($pdo->query('PRAGMA table_info(ledger_transactions)')->fetchAll() as $col) {
                    $columns[(string) $col['name']] = true;
                }
                if (! isset($columns['counterparty_id'])) {
                    $pdo->exec('ALTER TABLE ledger_transactions ADD COLUMN counterparty_id INTEGER');
                }
                if (! isset($columns['counterparty_name'])) {
                    $pdo->exec('ALTER TABLE ledger_transactions ADD COLUMN counterparty_name TEXT');
                }
                $pdo->exec('CREATE INDEX IF NOT EXISTS ledger_transactions_tenant_counterparty ON ledger_transactions (tenant_id, counterparty_id)');

                LedgerSchema::replaceLedgerTransactionTriggers($pdo);

                $updated = $pdo->exec("UPDATE tenant_meta SET schema_version = '5' WHERE id = 1 AND schema_version = '4'");
                if ($updated !== 1) {
                    throw new InvalidTenantState('TENANT_SCHEMA_UPGRADE_FAILED');
                }

                $pdo->exec('COMMIT');
            } catch (Throwable $e) {
                try {
                    $pdo->exec('ROLLBACK');
                } catch (Throwable) {
                }

                throw $e instanceof InvalidTenantState ? $e : new InvalidTenantState('TENANT_SCHEMA_UPGRADE_FAILED');
            }
        } finally {
            $pdo = null;
        }
    }
}
