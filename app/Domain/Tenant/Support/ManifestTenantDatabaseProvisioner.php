<?php

namespace App\Domain\Tenant\Support;

use App\Domain\Ledger\LedgerSchema;
use App\Domain\Tenant\Contracts\TenantDatabaseProvisioner;
use App\Domain\Tenant\Contracts\TenantRegistry;
use App\Domain\Tenant\Exceptions\InvalidTenantState;
use App\Domain\Tenant\Manifest;
use App\Domain\Tenant\Tenant;
use App\Support\StoreBusy;
use PDO;
use PDOException;
use Throwable;

final class ManifestTenantDatabaseProvisioner implements TenantDatabaseProvisioner
{
    private readonly TenantSchemaUpgrader $upgrader;

    public function __construct(private readonly TenantRegistry $registry)
    {
        $this->upgrader = new TenantSchemaUpgrader;
    }

    public function provision(Tenant $tenant): Tenant
    {
        $dir = $this->tenantDirectory($tenant->id);
        $dbPath = $dir.'/tenant.sqlite';
        $manifestPath = $dir.'/manifest.json';

        $dbExists = is_file($dbPath);
        $manifestExists = is_file($manifestPath);

        if ($dbExists || $manifestExists) {
            if (! $dbExists || ! $manifestExists) {
                throw new InvalidTenantState('TENANT_PROVISION_INCOMPLETE');
            }

            $manifest = $this->readManifest($manifestPath);
            Manifest::verifyVersion($manifest, $tenant->id);
            Manifest::verifyProtection($manifest);
            $meta = $this->readMeta($dbPath);
            $this->assertMetaMatches($meta, $tenant->id);
            if ($tenant->isSuspended()) {
                return $this->hydrate($tenant, $manifest, $meta, true);
            }
            $manifest = $this->upgradeIfNeeded($manifestPath, $dbPath, $manifest, $tenant->id);
            $meta = $this->readMeta($dbPath);

            if ($tenant->dbPath !== $dbPath) {
                $this->registry->updatePath($tenant->id, $dbPath);
            }

            return $this->hydrate($tenant, $manifest, $meta, false);
        }

        // A registry row that was already provisioned (db_path recorded) but
        // whose files vanished must stay broken: never recreate empty files.
        if ($tenant->dbPath !== null) {
            throw new InvalidTenantState('TENANT_FILES_MISSING');
        }

        if (! is_dir($dir) && ! @mkdir($dir, 0700, true) && ! is_dir($dir)) {
            throw new InvalidTenantState('TENANT_DIRECTORY_UNWRITABLE');
        }

        try {
            $pdo = $this->open($dbPath, PDO::SQLITE_OPEN_READWRITE | PDO::SQLITE_OPEN_CREATE);

            try {
                $pdo->exec('PRAGMA journal_mode = WAL');
                $pdo->exec('PRAGMA foreign_keys = ON');
                $pdo->exec('CREATE TABLE tenant_meta (
                    id INTEGER PRIMARY KEY CHECK (id = 1),
                    tenant_id TEXT NOT NULL,
                    schema_version TEXT NOT NULL,
                    protection TEXT NOT NULL,
                    created_at TEXT NOT NULL
                )');
                $stmt = $pdo->prepare(
                    'INSERT INTO tenant_meta (id, tenant_id, schema_version, protection, created_at) VALUES (1, ?, ?, ?, ?)'
                );
                $stmt->execute([
                    $tenant->id,
                    Manifest::SCHEMA_VERSION,
                    Manifest::PROTECTION,
                    now()->toIso8601String(),
                ]);

                LedgerSchema::install($pdo);
            } finally {
                $pdo = null;
            }

            $manifest = Manifest::forTenant($tenant);
            $this->writeManifest($manifestPath, $manifest);

            // The last central write. A stall before it leaves a row without a path, which a later attempt
            // finishes; the row already carries the schema version from create().
            $this->registry->updatePath($tenant->id, $dbPath);
        } catch (Throwable $e) {
            $this->removeUnfinished($tenant->id);

            // A busy store is passed on unchanged, so the request can answer 503 instead of "provisioning failed".
            throw $e instanceof InvalidTenantState || StoreBusy::isBusy($e)
                ? $e
                : new InvalidTenantState('TENANT_PROVISION_FAILED');
        }

        return $this->hydrate($tenant, $manifest, [
            'tenant_id' => $tenant->id,
            'schema_version' => Manifest::SCHEMA_VERSION,
            'protection' => Manifest::PROTECTION,
        ], false);
    }

    public function removeUnfinished(string $tenantId): void
    {
        $dir = $this->tenantDirectory($tenantId);

        foreach ([$dir.'/tenant.sqlite', $dir.'/tenant.sqlite-wal', $dir.'/tenant.sqlite-shm', $dir.'/manifest.json'] as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }

        if (is_dir($dir) && count((array) scandir($dir)) === 2) {
            @rmdir($dir);
        }
    }

    public function resolveFor(Tenant $tenant, int $expectedOwnerId): Tenant
    {
        $row = $this->registry->find($tenant->id);
        if (! $row) {
            throw new InvalidTenantState('TENANT_NOT_FOUND');
        }

        if ($this->registry->ownerOf($tenant->id) !== $expectedOwnerId) {
            throw new InvalidTenantState('TENANT_OWNER_MISMATCH');
        }

        $dir = $this->tenantDirectory($row->id);
        $expectedDb = $dir.'/tenant.sqlite';
        $manifestPath = $dir.'/manifest.json';

        if ($row->dbPath !== $expectedDb || ! is_file($expectedDb)) {
            throw new InvalidTenantState('TENANT_DATABASE_MISSING');
        }

        if (! is_file($manifestPath)) {
            throw new InvalidTenantState('TENANT_MANIFEST_MISSING');
        }

        $manifest = $this->readManifest($manifestPath);

        if (($manifest['tenant_id'] ?? null) !== $row->id) {
            throw new InvalidTenantState('MANIFEST_TENANT_MISMATCH');
        }

        if (($manifest['format_version'] ?? null) !== Manifest::FORMAT_VERSION) {
            throw new InvalidTenantState('MANIFEST_FORMAT_UNSUPPORTED');
        }

        Manifest::verifyVersion($manifest, $row->id);
        Manifest::verifyProtection($manifest);

        $meta = $this->readMeta($expectedDb);

        if (($meta['tenant_id'] ?? null) !== $row->id) {
            throw new InvalidTenantState('TENANT_METADATA_MISMATCH');
        }

        if (($meta['protection'] ?? null) !== Manifest::PROTECTION) {
            throw new InvalidTenantState('TENANT_PROTECTION_UNSUPPORTED');
        }

        $manifestVersion = (string) ($manifest['schema_version'] ?? '');
        $dbVersion = (string) ($meta['schema_version'] ?? '');

        // A suspended tenant stays frozen (never upgraded), while its status
        // still resolves; a genuinely unknown/corrupt schema version below
        // fails closed instead of silently degrading forever.
        if ($row->status !== 'suspended'
            && in_array($manifestVersion, ['4', '5', '6', Manifest::SCHEMA_VERSION], true)
            && in_array($dbVersion, ['4', '5', '6', Manifest::SCHEMA_VERSION], true)
            && ($manifestVersion !== Manifest::SCHEMA_VERSION || $dbVersion !== Manifest::SCHEMA_VERSION)) {
            $manifest = $this->upgradeIfNeeded($manifestPath, $expectedDb, $manifest, $row->id);
            $meta = $this->readMeta($expectedDb);
        }

        $degraded = ($meta['schema_version'] ?? null) !== Manifest::SCHEMA_VERSION
            || ($manifest['schema_version'] ?? null) !== Manifest::SCHEMA_VERSION;

        if (! $degraded && $row->schemaVersion !== Manifest::SCHEMA_VERSION) {
            $this->registry->updateSchemaVersion($row->id, Manifest::SCHEMA_VERSION);
        }

        // A database made or restored before the ledger guards gets them on first use. One that cannot take
        // them opens read-only, so it can still be read, exported, backed up and restored.
        if (! $degraded && $row->status !== 'suspended') {
            $degraded = ! $this->ensureLedgerGuards($expectedDb);
        }

        return new Tenant(
            id: $row->id,
            type: $row->type,
            name: $row->name,
            status: $row->status,
            dbPath: $expectedDb,
            manifestPath: $manifestPath,
            schemaVersion: (string) ($meta['schema_version'] ?? ''),
            formatVersion: (string) $manifest['format_version'],
            protection: (string) $meta['protection'],
            degraded: $degraded,
        );
    }

    private function ensureLedgerGuards(string $dbPath): bool
    {
        try {
            $pdo = $this->open($dbPath, PDO::SQLITE_OPEN_READWRITE);

            if (LedgerSchema::hasGuards($pdo)) {
                return true;
            }

            $pdo->exec('PRAGMA busy_timeout = 10000');
            $pdo->exec('BEGIN IMMEDIATE');
            LedgerSchema::installGuards($pdo);
            $pdo->exec('COMMIT');

            return true;
        } catch (Throwable $e) {
            // Closing the connection rolls back. A busy database is passed on unchanged.
            if (StoreBusy::isBusy($e)) {
                throw $e;
            }

            report($e);

            return false;
        }
    }

    /**
     * Upgrade a v4 or v5 tenant database + manifest + central registry marker to
     * the current schema. Already-current files are untouched; any unknown
     * schema version fails closed before a single byte is written.
     *
     * @param  array<string, mixed>  $manifest
     * @return array<string, mixed>
     */
    private function upgradeIfNeeded(string $manifestPath, string $dbPath, array $manifest, string $tenantId): array
    {
        $meta = $this->readMeta($dbPath);
        $this->assertMetaMatches($meta, $tenantId);

        $manifestVersion = (string) ($manifest['schema_version'] ?? '');
        $dbVersion = (string) ($meta['schema_version'] ?? '');

        if (! in_array($manifestVersion, Manifest::KNOWN_SCHEMAS, true)
            || ! in_array($dbVersion, Manifest::KNOWN_SCHEMAS, true)) {
            throw new InvalidTenantState('TENANT_SCHEMA_UNSUPPORTED');
        }

        if ($manifestVersion === Manifest::SCHEMA_VERSION && $dbVersion === Manifest::SCHEMA_VERSION) {
            if ($this->registry->schemaVersionOf($tenantId) !== Manifest::SCHEMA_VERSION) {
                $this->registry->updateSchemaVersion($tenantId, Manifest::SCHEMA_VERSION);
            }

            return $manifest;
        }

        if (! in_array($dbVersion, ['4', '5', '6', Manifest::SCHEMA_VERSION], true) || ! in_array($manifestVersion, ['4', '5', '6', Manifest::SCHEMA_VERSION], true)) {
            throw new InvalidTenantState('TENANT_SCHEMA_UNSUPPORTED');
        }
        if ($dbVersion !== Manifest::SCHEMA_VERSION) {
            $this->upgrader->upgrade($dbPath);
        }

        if ($manifestVersion !== Manifest::SCHEMA_VERSION) {
            $updated = $manifest;
            $updated['schema_version'] = Manifest::SCHEMA_VERSION;
            $this->writeManifestAtomic($manifestPath, $updated);

            try {
                $this->registry->updateSchemaVersion($tenantId, Manifest::SCHEMA_VERSION);
            } catch (Throwable $e) {
                $this->writeManifestAtomic($manifestPath, $manifest);

                throw $e;
            }

            $manifest = $updated;
        } else {
            $this->registry->updateSchemaVersion($tenantId, Manifest::SCHEMA_VERSION);
        }

        return $manifest;
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    private function assertMetaMatches(array $meta, string $tenantId): void
    {
        if (($meta['tenant_id'] ?? null) !== $tenantId) {
            throw new InvalidTenantState('TENANT_METADATA_MISMATCH');
        }

        if (($meta['protection'] ?? null) !== Manifest::PROTECTION) {
            throw new InvalidTenantState('TENANT_PROTECTION_UNSUPPORTED');
        }
    }

    /**
     * @param  array<string, mixed>  $manifest
     */
    private function writeManifestAtomic(string $path, array $manifest): void
    {
        $json = json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $tmp = $path.'.upgrade.tmp';
        if ($json === false || @file_put_contents($tmp, $json.PHP_EOL, LOCK_EX) === false) {
            @unlink($tmp);
            throw new InvalidTenantState('MANIFEST_WRITE_FAILED');
        }
        if (! @rename($tmp, $path)) {
            @unlink($tmp);
            throw new InvalidTenantState('MANIFEST_WRITE_FAILED');
        }
    }

    private function hydrate(Tenant $tenant, array $manifest, array $meta, bool $degraded): Tenant
    {
        return new Tenant(
            id: $tenant->id,
            type: $tenant->type,
            name: $tenant->name,
            status: $tenant->status,
            dbPath: $this->tenantDirectory($tenant->id).'/tenant.sqlite',
            manifestPath: $this->tenantDirectory($tenant->id).'/manifest.json',
            schemaVersion: (string) ($meta['schema_version'] ?? ''),
            formatVersion: (string) ($manifest['format_version'] ?? ''),
            protection: (string) ($meta['protection'] ?? ''),
            degraded: $degraded,
        );
    }

    private function tenantDirectory(string $tenantId): string
    {
        return rtrim((string) config('app.tenant_storage_path', storage_path('tenants')), '/').'/'.$tenantId;
    }

    /**
     * @return array<string, mixed>
     */
    private function readManifest(string $path): array
    {
        $raw = @file_get_contents($path);
        if ($raw === false) {
            throw new InvalidTenantState('MANIFEST_UNREADABLE');
        }

        $decoded = json_decode($raw, true);
        if (! is_array($decoded)) {
            throw new InvalidTenantState('MANIFEST_INVALID');
        }

        return $decoded;
    }

    /**
     * @param  array<string, mixed>  $manifest
     */
    private function writeManifest(string $path, array $manifest): void
    {
        $json = json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($json === false || @file_put_contents($path, $json.PHP_EOL, LOCK_EX) === false) {
            throw new InvalidTenantState('MANIFEST_WRITE_FAILED');
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function readMeta(string $dbPath): array
    {
        try {
            $pdo = $this->open($dbPath, PDO::SQLITE_OPEN_READONLY);

            try {
                $stmt = $pdo->query('SELECT tenant_id, schema_version, protection FROM tenant_meta WHERE id = 1');
                $meta = $stmt !== false ? $stmt->fetch(PDO::FETCH_ASSOC) : false;
            } finally {
                $pdo = null;
            }
        } catch (PDOException) {
            throw new InvalidTenantState('TENANT_DATABASE_UNREADABLE');
        }

        if (! is_array($meta)) {
            throw new InvalidTenantState('TENANT_METADATA_MISSING');
        }

        return $meta;
    }

    private function open(string $path, int $flags): PDO
    {
        return new PDO('sqlite:'.$path, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::SQLITE_ATTR_OPEN_FLAGS => $flags,
        ]);
    }
}
