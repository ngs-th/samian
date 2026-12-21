<?php

namespace App\Domain\Ledger;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;

/**
 * Builds an on-demand SQLite connection for the verified tenant with DB::build()
 * (never mutates config/database.php or the default connection). The connection
 * uses transaction_mode=IMMEDIATE so each write runs BEGIN IMMEDIATE (AD-11).
 * Callers must purge() in a finally block when the unit of work ends.
 */
final class LedgerDatabase
{
    private ?Connection $connection = null;

    public function connection(string $dbPath): Connection
    {
        if ($this->connection !== null && $this->connection->getConfig('database') === $dbPath) {
            return $this->connection;
        }

        $this->purge();

        $this->connection = DB::build([
            'driver' => 'sqlite',
            'database' => $dbPath,
            'prefix' => '',
            'foreign_key_constraints' => true,
            'busy_timeout' => 5000,
            'journal_mode' => 'WAL',
            'transaction_mode' => 'IMMEDIATE',
        ]);

        return $this->connection;
    }

    public function purge(): void
    {
        if ($this->connection === null) {
            return;
        }

        DB::purge($this->connection->getName());
        $this->connection->disconnect();
        $this->connection = null;
    }
}
