<?php

namespace App\Domain\Tenant\Support;

use App\Domain\Ledger\LedgerSchema;
use App\Domain\Tenant\Exceptions\InvalidTenantState;
use App\Domain\Tenant\Manifest;
use PDO;
use Throwable;

/**
 * Step-by-step transactional per-tenant SQLite schema upgrade (E02-REQ-22).
 * Each version step runs in its own IMMEDIATE transaction: v4 -> v5 adds
 * counterparties and ledger counterparty columns; v5 -> v6 adds pending
 * receivables/payables and settlement links; v6 -> v7 adds recurring bill
 * schedules and the recurring-period dedup index. Re-running is a no-op;
 * unknown versions fail closed.
 */
final class TenantSchemaUpgrader
{
    public function upgrade(string $dbPath, ?string $targetVersion = null): void
    {
        $target = $targetVersion ?? Manifest::SCHEMA_VERSION;
        if (! in_array($target, Manifest::KNOWN_SCHEMAS, true)) {
            throw new InvalidTenantState('TENANT_SCHEMA_UNSUPPORTED');
        }

        try {
            $pdo = new PDO('sqlite:'.$dbPath, null, null, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::SQLITE_ATTR_OPEN_FLAGS => PDO::SQLITE_OPEN_READWRITE,
            ]);
            $pdo->exec('PRAGMA busy_timeout = 10000');
        } catch (Throwable) {
            throw new InvalidTenantState('TENANT_DATABASE_UNREADABLE');
        }

        do {
            $pdo->exec('BEGIN IMMEDIATE');
            try {
                // A concurrent opener may already have finished either step.
                $version = (string) $pdo->query('SELECT schema_version FROM tenant_meta WHERE id = 1')->fetchColumn();
                if ($version === $target) {
                    $pdo->exec('COMMIT');

                    return;
                }
                if ($version === Manifest::SCHEMA_VERSION) {
                    throw new InvalidTenantState('TENANT_SCHEMA_UNSUPPORTED');
                }
                match ($version) {
                    '4' => $this->addCounterparties($pdo),
                    '5', '6' => LedgerSchema::installPendingTables($pdo),
                    default => throw new InvalidTenantState('TENANT_SCHEMA_UNSUPPORTED'),
                };
                $next = (string) ((int) $version + 1);
                $update = $pdo->prepare('UPDATE tenant_meta SET schema_version = ? WHERE id = 1 AND schema_version = ?');
                $update->execute([$next, $version]);
                if ($update->rowCount() !== 1) {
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
        } while ($next !== $target);
    }

    private function addCounterparties(PDO $pdo): void
    {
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
    }
}
