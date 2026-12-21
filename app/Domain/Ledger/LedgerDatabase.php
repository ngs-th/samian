<?php

namespace App\Domain\Ledger;

use Illuminate\Database\Connection;
use Illuminate\Database\SQLiteConnection;

/**
 * Builds an on-demand SQLite connection for a verified tenant without touching
 * config/database.php, the default connection, or DatabaseManager's dynamic
 * connection configuration map (DB::build() accumulates one entry per tenant
 * path in long-lived workers). SQLiteConnection still honours
 * transaction_mode=IMMEDIATE so each write runs BEGIN IMMEDIATE (AD-11).
 * Callers must purge() in a finally block when the unit of work ends.
 */
final class LedgerDatabase
{
    private ?Connection $connection = null;

    private ?string $configSignature = null;

    public function connection(string $dbPath): Connection
    {
        $config = $this->config($dbPath);
        $signature = md5((string) json_encode($config));

        if ($this->connection !== null && $this->configSignature === $signature) {
            return $this->connection;
        }

        $this->purge();

        $pdo = new \PDO('sqlite:'.$dbPath, null, null, [
            \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
            \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_OBJ,
        ]);
        $pdo->exec('PRAGMA foreign_keys = ON');
        $pdo->exec('PRAGMA busy_timeout = 5000');

        // PDO-bound writer guard: only the connection currently inside a
        // LedgerWriter transaction reports 1; every other connection (including
        // a second connection opened while a writer is active) reports 0.
        $pdo->sqliteCreateFunction('ledger_writer_guard', static fn (): int => LedgerWriter::isPdoActive($pdo) ? 1 : 0, 0);

        $this->connection = new SQLiteConnection($pdo, $config['database'], $config['prefix'], $config);
        $this->configSignature = $signature;

        return $this->connection;
    }

    public function purge(): void
    {
        if ($this->connection === null) {
            return;
        }

        $this->connection->disconnect();
        $this->connection = null;
        $this->configSignature = null;
    }

    /**
     * @return array<string, mixed>
     */
    private function config(string $dbPath): array
    {
        return [
            'driver' => 'sqlite',
            'database' => $dbPath,
            'prefix' => '',
            'foreign_key_constraints' => true,
            'busy_timeout' => 5000,
            'journal_mode' => 'WAL',
            'transaction_mode' => 'IMMEDIATE',
        ];
    }
}
