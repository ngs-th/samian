<?php

namespace App\Domain\Backup;

use App\Domain\Ledger\LedgerDatabase;
use App\Domain\Ledger\LedgerSchema;
use App\Domain\Tenant\Contracts\TenantDatabaseProvisioner;
use App\Domain\Tenant\Contracts\TenantRegistry;
use App\Domain\Tenant\Exceptions\InvalidTenantState;
use App\Domain\Tenant\Manifest;
use App\Domain\Tenant\Support\TenantContext;
use App\Domain\Tenant\Support\TenantSchemaUpgrader;
use App\Domain\Tenant\Tenant;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PDO;
use RuntimeException;
use SQLite3;
use Throwable;

/**
 * Isolated per-tenant SQLite Backup API snapshot and restore (AD-12 §6–§7,
 * E01-REQ-22). Snapshots use SQLite3::backup() under concurrent WAL
 * activity (never a raw copy of a live SQLite file). Restores always stage
 * into a separate directory, verify tenant metadata, schema version, row
 * counts, every account balance and VAT/WHT sums, refuse cutover when
 * post-snapshot writes exist without explicit reconciliation, and swap only
 * the target tenant's files after closing connections and purging caches.
 */
final class TenantBackup
{
    public const SQLITE_HDR = "SQLite format 3\0";

    /** Domain-separated manifest HMAC label; never shared with write gates or exports. */
    private const MANIFEST_KEY_LABEL = 'samian-backup-manifest|v1';

    private const COUNT_TABLES = [
        'financial_accounts',
        'allocation_buckets',
        'ledger_transactions',
        'ledger_write_gates',
        'ledger_idempotency',
        'tenant_settings',
        'counterparties',
        'pending_items',
        'pending_settlements',
        'recurring_schedules',
    ];

    /** Minimum schema version whose backup format this build can restore (E02-REQ-23). */
    private const MIN_RESTORE_SCHEMA = '4';

    /** Schema versions this build can step through with TenantSchemaUpgrader. */
    private const UPGRADEABLE_SCHEMAS = ['4', '5', '6'];

    public function __construct(
        private readonly TenantRegistry $registry,
        private readonly TenantDatabaseProvisioner $provisioner,
        private readonly TenantContext $context,
        private readonly LedgerDatabase $ledgerDatabase,
        private readonly string $root,
        private readonly ?TenantSchemaUpgrader $upgrader = null,
    ) {}

    public static function defaultRoot(): string
    {
        return storage_path('app/private/backups');
    }

    /**
     * Capture a clean snapshot of the tenant database via the SQLite Online
     * Backup API and record a sidecar manifest with counts, balances and tax
     * sums. The live database stays untouched; siblings are never opened.
     *
     * @return array<string, mixed>
     */
    public function snapshot(string $tenantId): array
    {
        $tenant = $this->requireTenant($tenantId);
        $dir = $this->tenantDir($tenantId);
        $this->ensureDir($dir);

        $snapshotId = now()->format('Ymd\THis\v').'-'.bin2hex(random_bytes(4));
        $dbFile = $dir.'/'.$snapshotId.'.sqlite';
        $tmp = $dbFile.'.tmp';
        @unlink($tmp);

        $this->backupDatabase($this->requirePath($tenant), $tmp);
        $this->assertSqliteIntegrity($tmp);
        if (! @rename($tmp, $dbFile)) {
            @unlink($tmp);
            throw new RuntimeException('BACKUP_WRITE_FAILED');
        }

        // Verify the snapshot's own internal consistency; concurrent writes on
        // the live DB are expected and do not invalidate a point-in-time copy.
        try {
            $stored = $this->fingerprintPath($dbFile, $tenantId);
            $this->assertSnapshotInternallyConsistent($tenant, $stored, $dbFile);
        } catch (Throwable $e) {
            @unlink($dbFile);
            throw new RuntimeException('BACKUP_VERIFY_MISMATCH', 0, $e);
        }
        $stored['write_marker'] = $this->writeMarker($dbFile);

        $meta = array_merge($stored, [
            'snapshot_id' => $snapshotId,
            'tenant_id' => $tenant->id,
            'tenant_type' => $tenant->type,
            'tenant_name' => $tenant->name,
            'owner_id' => $this->registry->ownerOf($tenant->id),
            'schema_version' => $tenant->schemaVersion,
            'registry_schema_version' => $this->registry->schemaVersionOf($tenant->id),
            'created_at' => now()->toISOString(),
            'db_file' => basename($dbFile),
            'db_sha256' => hash_file('sha256', $dbFile),
        ]);
        unset($meta['_path']);
        $meta['manifest_signature'] = $this->signManifest($meta);
        file_put_contents($dir.'/'.$snapshotId.'.json', json_encode($meta, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n", LOCK_EX);

        return $meta;
    }

    /**
     * Stage the snapshot into a fresh directory and verify it against the
     * manifest and tenant registry. Cutover happens only when there are no
     * post-snapshot writes, or when the caller explicitly passes reconcile
     * after reviewing the verified differences.
     *
     * @return array<string, mixed>
     */
    public function restore(string $tenantId, string $snapshotId, bool $reconcile = false): array
    {
        $tenant = $this->requireTenant($tenantId);
        $dir = $this->tenantDir($tenantId);
        $snapshotFile = $dir.'/'.$snapshotId.'.sqlite';
        $manifestFile = $dir.'/'.$snapshotId.'.json';

        if (! is_file($snapshotFile) || ! is_file($manifestFile)) {
            throw new RuntimeException('SNAPSHOT_NOT_FOUND');
        }
        $meta = json_decode((string) file_get_contents($manifestFile), true);
        if (! is_array($meta)) {
            throw new RuntimeException('SNAPSHOT_INTEGRITY_FAILED');
        }
        if (! $this->verifyManifest($meta)) {
            throw new RuntimeException('MANIFEST_SIGNATURE_INVALID');
        }
        if (($meta['tenant_id'] ?? null) !== $tenantId
            || basename($snapshotFile) !== ($meta['db_file'] ?? null)
            || ! hash_equals((string) ($meta['db_sha256'] ?? ''), (string) hash_file('sha256', $snapshotFile))) {
            throw new RuntimeException('SNAPSHOT_INTEGRITY_FAILED');
        }

        // Check the backup against its own declared schema version before any
        // upgrade, so v4/v5 snapshots are never compared to current-only tables.
        $backupVersion = $this->assertBackupSchemaVersion($meta);

        $stagingRoot = rtrim($this->root, '/').'/staging/'.$tenantId.'/'.bin2hex(random_bytes(8));
        $staged = $stagingRoot.'/tenant.sqlite';
        $this->ensureDir($stagingRoot);

        try {
            $this->backupDatabase($snapshotFile, $staged);
            $this->assertSqliteIntegrity($staged);
            $stagedDigest = $this->fingerprintPath($staged, $tenantId);
            unset($stagedDigest['_path']);

            $this->assertStagedMatchesManifest($tenant, $meta, $stagedDigest, $backupVersion);
            // Recompute the snapshot's write marker from the staged SQLite file
            // itself; the manifest sidecar is never the sole source of truth.
            if (($stagedDigest['write_marker'] ?? null) !== ($meta['write_marker'] ?? null)) {
                throw new RuntimeException('MANIFEST_TAMPERED');
            }
            $meta['write_marker'] = $stagedDigest['write_marker'];

            $upgradeSteps = $this->upgradeStagedCopy($staged, $tenantId, $backupVersion);
            $upgradedDigest = $this->fingerprintPath($staged, $tenantId);
            unset($upgradedDigest['_path']);
            $this->assertUpgradedMatchesSource($meta, $upgradedDigest, $upgradeSteps);
            // After upgrade, the staged digest (including its write marker) is
            // the trusted baseline for post-snapshot write detection against the
            // live database, while $source keeps the original manifest.
            $source = $meta;
            $meta = array_merge($meta, $upgradedDigest, [
                'schema_version' => $backupVersion,
                'source_write_marker' => $stagedDigest['write_marker'],
            ]);

            $live = $this->fingerprint($tenant);
            $postSnapshot = $this->diff($meta, $live);

            $result = [
                'tenant_id' => $tenant->id,
                'snapshot_id' => $snapshotId,
                'schema_version' => Manifest::SCHEMA_VERSION,
                'upgraded_from_schema_version' => $backupVersion !== Manifest::SCHEMA_VERSION ? $backupVersion : null,
                'upgrade_steps' => $upgradeSteps,
                'verified' => [
                    'tenant_id' => $tenant->id,
                    'schema_version' => $upgradedDigest['schema_version'] === Manifest::SCHEMA_VERSION,
                    'counts' => $upgradedDigest['counts'] === $source['counts'],
                    'account_balances' => $upgradedDigest['accounts'] === $source['accounts'],
                    'tax_sums' => $upgradedDigest['tax_sums'] === $source['tax_sums'],
                    'staged_db_sha256' => hash_file('sha256', $staged),
                    'snapshot_db_sha256' => $meta['db_sha256'],
                    'post_upgrade_db_sha256' => hash_file('sha256', $staged),
                    'source_schema_version' => $backupVersion,
                    'post_upgrade_schema_version' => $upgradedDigest['schema_version'],
                ],
                'snapshot' => $this->businessView($meta),
                'live' => $this->businessView($live),
                'post_snapshot' => $postSnapshot,
                'has_post_snapshot_writes' => $postSnapshot['changed'],
                'reconciled' => $reconcile,
                'cutover' => false,
                'refused' => false,
            ];

            if ($postSnapshot['changed'] && ! $reconcile) {
                $result['refused'] = true;
                $result['reason'] = 'POST_SNAPSHOT_WRITES_UNRECONCILED';
                $result['message'] = 'ตรวจพบข้อมูลใหม่หลังจุดสำรอง ('
                    .implode(', ', $postSnapshot['details'] ?: ['มีการเปลี่ยนแปลง'])
                    .') ยังไม่เขียนทับ ให้ตรวจกระทบยอดและยืนยันด้วยธง --reconcile ก่อน';

                return $result;
            }

            if ($postSnapshot['changed'] && $reconcile) {
                $result['reconciled_at'] = now()->toISOString();
            }

            $this->cutover($tenant, $staged);

            $after = $this->fingerprint($tenant);
            $result['cutover'] = true;
            $result['after_cutover'] = $this->businessView($after);

            return $result;
        } finally {
            $this->removeDirectory($stagingRoot, rtrim($this->root, '/').'/staging/'.$tenantId);
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function snapshots(string $tenantId): array
    {
        $dir = $this->tenantDir($tenantId);
        if (! is_dir($dir)) {
            return [];
        }

        $out = [];
        foreach (glob($dir.'/*.json') ?: [] as $file) {
            $meta = json_decode((string) @file_get_contents($file), true);
            if (is_array($meta) && ($meta['tenant_id'] ?? null) === $tenantId) {
                $out[] = $meta;
            }
        }
        usort($out, static fn (array $a, array $b): int => strcmp((string) ($b['created_at'] ?? ''), (string) ($a['created_at'] ?? '')));

        return $out;
    }

    public function tenantDir(string $tenantId): string
    {
        return rtrim($this->root, '/').'/'.$tenantId;
    }

    /**
     * Replace only the target tenant's live database with the staged copy,
     * closing connections and clearing Livewire/cache state beforehand. The
     * sibling tenants' directories are never touched.
     */
    private function cutover(Tenant $tenant, string $stagedPath): void
    {
        $this->closeConnections();
        $dbPath = $this->requirePath($tenant);
        $dir = dirname($dbPath);
        $incoming = $dir.'/tenant.sqlite.restoring';

        if (! @copy($stagedPath, $incoming)) {
            throw new RuntimeException('RESTORE_STAGE_COPY_FAILED');
        }
        $this->assertSqliteIntegrity($incoming);
        $this->setDeleteJournalMode($incoming);
        $this->checkpointDatabase($dbPath);

        foreach ([$dbPath, $dbPath.'-wal', $dbPath.'-shm'] as $file) {
            if (is_file($file) && ! @unlink($file)) {
                @unlink($incoming);
                throw new RuntimeException('RESTORE_CUTOVER_FAILED');
            }
        }

        if (! @rename($incoming, $dbPath)) {
            @unlink($incoming);
            throw new RuntimeException('RESTORE_CUTOVER_FAILED');
        }

        clearstatcache(true, $dbPath);
        $this->closeConnections();
        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($dbPath, true);
        }
    }

    /**
     * Point-in-time snapshot invariants checked without reading the live DB.
     *
     * @param  array<string, mixed>  $stored
     */
    private function assertSnapshotInternallyConsistent(Tenant $tenant, array $stored, string $dbFile): void
    {
        if (($stored['tenant_id'] ?? null) !== $tenant->id) {
            throw new RuntimeException('SNAPSHOT_TENANT_MISMATCH');
        }

        if (($stored['schema_version'] ?? null) !== $tenant->schemaVersion) {
            throw new RuntimeException('SNAPSHOT_SCHEMA_MISMATCH');
        }
        $pdo = $this->openReadOnly($dbFile);
        try {
            $sums = [];
            foreach ($pdo->query('SELECT account_id, COALESCE(SUM(signed_satang), 0) AS delta FROM ledger_transactions GROUP BY account_id')->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $sums[(int) $row['account_id']] = (int) $row['delta'];
            }
            foreach ($pdo->query('SELECT id, balance_satang, opening_balance_satang FROM financial_accounts ORDER BY id')->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $id = (int) $row['id'];
                if ((int) $row['balance_satang'] !== (int) $row['opening_balance_satang'] + ($sums[$id] ?? 0)) {
                    throw new RuntimeException('SNAPSHOT_BALANCE_INCONSISTENT');
                }
            }
            if ((int) $pdo->query("SELECT COUNT(*) FROM ledger_transactions WHERE kind = 'reversal' AND reverses_id IS NULL")->fetchColumn() !== 0) {
                throw new RuntimeException('SNAPSHOT_REVERSAL_LINK_MISSING');
            }
        } finally {
            $pdo = null;
        }
    }

    /**
     * Verify the staged copy's metadata, counts, balances, buckets and tax
     * sums against the recorded snapshot manifest and the tenant registry.
     *
     * @param  array<string, mixed>  $meta
     * @param  array<string, mixed>  $staged
     */
    private function assertStagedMatchesManifest(Tenant $tenant, array $meta, array $staged, string $backupVersion): void
    {
        if (($meta['schema_version'] ?? null) !== $backupVersion) {
            throw new RuntimeException('RESTORE_SCHEMA_MISMATCH');
        }

        if (($meta['tenant_id'] ?? null) !== $tenant->id || ($staged['tenant_id'] ?? null) !== $tenant->id) {
            throw new RuntimeException('RESTORE_TENANT_MISMATCH');
        }

        if (($staged['schema_version'] ?? null) !== $backupVersion) {
            throw new RuntimeException('RESTORE_SCHEMA_MISMATCH');
        }

        if ($staged['counts'] !== $meta['counts']) {
            throw new RuntimeException('RESTORE_COUNT_MISMATCH');
        }

        if ($staged['accounts'] !== $meta['accounts']) {
            throw new RuntimeException('RESTORE_BALANCE_MISMATCH');
        }

        if ($staged['buckets'] !== $meta['buckets']) {
            throw new RuntimeException('RESTORE_BUCKET_MISMATCH');
        }

        if ($staged['transactions'] !== $meta['transactions']) {
            throw new RuntimeException('RESTORE_TRANSACTION_MISMATCH');
        }

        if (($staged['counterparties'] ?? []) !== ($meta['counterparties'] ?? [])) {
            throw new RuntimeException('RESTORE_COUNTERPARTY_MISMATCH');
        }

        if ($staged['tax_sums'] !== $meta['tax_sums']) {
            throw new RuntimeException('RESTORE_TAX_MISMATCH');
        }

        if ($staged['reversal_links'] !== $meta['reversal_links']) {
            throw new RuntimeException('RESTORE_LINK_MISMATCH');
        }
    }

    /**
     * Validate the backup against its own declared schema version before any
     * upgrade runs: known, supported (>= v4, <= current), and consistent across
     * manifest, tenant_meta and PRAGMA user_version.
     *
     * @param  array<string, mixed>  $meta
     */
    private function assertBackupSchemaVersion(array $meta): string
    {
        $declared = $meta['schema_version'] ?? null;
        if (! is_string($declared) || ! in_array($declared, Manifest::KNOWN_SCHEMAS, true)) {
            throw new RuntimeException('RESTORE_SCHEMA_UNSUPPORTED');
        }
        if (version_compare($declared, self::MIN_RESTORE_SCHEMA, '<')
            || version_compare($declared, Manifest::SCHEMA_VERSION, '>')
            || ! in_array($declared, [...self::UPGRADEABLE_SCHEMAS, Manifest::SCHEMA_VERSION], true)) {
            throw new RuntimeException('RESTORE_SCHEMA_UNSUPPORTED');
        }

        return $declared;
    }

    /**
     * Upgrade the isolated staged copy one version per transaction using the
     * tenant schema upgrader (E02-REQ-22), then restore the full ledger guard
     * set before cutover. Never touches the live database.
     *
     * @return list<string> executed version transitions
     */
    private function upgradeStagedCopy(string $stagedPath, string $tenantId, string $backupVersion): array
    {
        $steps = [];
        if ($backupVersion === Manifest::SCHEMA_VERSION) {
            return $steps;
        }

        $this->setDeleteJournalMode($stagedPath);
        $this->removeUpgradeTriggers($stagedPath);
        $upgrader = $this->upgrader ?? new TenantSchemaUpgrader;
        $this->assertStagedSchemaVersion($stagedPath, $tenantId, $backupVersion);
        $version = $backupVersion;
        while ($version !== Manifest::SCHEMA_VERSION) {
            if (! in_array($version, self::UPGRADEABLE_SCHEMAS, true)) {
                throw new RuntimeException('RESTORE_SCHEMA_UNSUPPORTED');
            }
            $next = (string) ((int) $version + 1);
            $upgrader->upgrade($stagedPath, $next);
            $this->assertStagedSchemaVersion($stagedPath, $tenantId, $next);
            $steps[] = $version.'->'.$next;
            $version = $next;
        }

        $pdo = new PDO('sqlite:'.$stagedPath, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        try {
            $pdo->exec('PRAGMA foreign_keys = ON');
            $pdo->exec('BEGIN IMMEDIATE');
            LedgerSchema::installGuards($pdo);
            LedgerSchema::replaceLedgerTransactionTriggers($pdo);
            $pdo->exec('COMMIT');
        } catch (Throwable $e) {
            try {
                $pdo->exec('ROLLBACK');
            } catch (Throwable) {
            }
            throw new RuntimeException('RESTORE_UPGRADE_FAILED', 0, $e);
        } finally {
            $pdo = null;
        }

        $this->assertSqliteIntegrity($stagedPath);

        return $steps;
    }

    /**
     * Staged upgrades run outside LedgerWriter; drop old triggers so upgrade
     * transactions can run, then install the full current guard set above.
     */
    private function removeUpgradeTriggers(string $stagedPath): void
    {
        $pdo = $this->openReadOnly($stagedPath);
        try {
            $triggers = $pdo->query("SELECT name FROM sqlite_master WHERE type = 'trigger'")->fetchAll(PDO::FETCH_COLUMN);
        } finally {
            $pdo = null;
        }
        if ($triggers === []) {
            return;
        }
        $db = new SQLite3($stagedPath, SQLITE3_OPEN_READWRITE);
        try {
            $db->busyTimeout(10000);
            foreach ($triggers as $name) {
                if (is_string($name)) {
                    $db->exec('DROP TRIGGER IF EXISTS "'.str_replace('"', '""', $name).'"');
                }
            }
        } finally {
            $db->close();
        }
    }

    private function assertStagedSchemaVersion(string $dbPath, string $tenantId, string $expected): void
    {
        $pdo = $this->openReadOnly($dbPath);
        try {
            $meta = $pdo->query('SELECT tenant_id, schema_version, protection FROM tenant_meta WHERE id = 1')->fetch(PDO::FETCH_ASSOC) ?: [];
            if (($meta['tenant_id'] ?? null) !== $tenantId
                || ($meta['schema_version'] ?? null) !== $expected
                || ($meta['protection'] ?? null) !== Manifest::PROTECTION) {
                throw new RuntimeException('RESTORE_UPGRADE_FAILED');
            }
            $userVersion = (string) $pdo->query('PRAGMA user_version')->fetchColumn();
            if ($userVersion !== '0' && $userVersion !== $expected) {
                throw new RuntimeException('RESTORE_SCHEMA_MISMATCH');
            }
        } finally {
            $pdo = null;
        }
    }

    /**
     * Re-verify integrity, preserved row counts and integer-satang totals after
     * the staged upgrade. Every numeric total must remain identical to the
     * source backup; newer tables start empty.
     *
     * @param  array<string, mixed>  $source
     * @param  array<string, mixed>  $upgraded
     * @param  list<string>  $steps
     */
    private function assertUpgradedMatchesSource(array $source, array $upgraded, array $steps): void
    {
        if ($upgraded['schema_version'] !== Manifest::SCHEMA_VERSION) {
            throw new RuntimeException('RESTORE_UPGRADE_FAILED');
        }
        if ($upgraded['tenant_id'] !== ($source['tenant_id'] ?? null)) {
            throw new RuntimeException('RESTORE_TENANT_MISMATCH');
        }
        if (($source['accounts'] ?? []) !== $upgraded['accounts']
            || ($source['buckets'] ?? []) !== $upgraded['buckets']
            || ($source['transactions'] ?? []) !== $upgraded['transactions']
            || ($source['counterparties'] ?? []) !== $upgraded['counterparties']
            || ($source['tax_sums'] ?? []) !== $upgraded['tax_sums']
            || ($source['reversal_links'] ?? []) !== $upgraded['reversal_links']
            || ($source['total_real_satang'] ?? null) !== $upgraded['total_real_satang']) {
            throw new RuntimeException('RESTORE_UPGRADE_DATA_MISMATCH');
        }
        if ($steps !== []) {
            foreach (self::COUNT_TABLES as $table) {
                if ((int) ($source['counts'][$table] ?? 0) !== (int) ($upgraded['counts'][$table] ?? 0)) {
                    throw new RuntimeException('RESTORE_COUNT_MISMATCH');
                }
            }
        }
    }

    /**
     * Compute changes between the snapshot manifest and the current live DB.
     *
     * @param  array<string, mixed>  $meta
     * @param  array<string, mixed>  $live
     * @return array{changed: bool, details: list<string>, counts_delta: array<string, int>, new_transactions: int}
     */
    private function diff(array $meta, array $live): array
    {
        $details = [];
        $delta = [];

        foreach (self::COUNT_TABLES as $table) {
            $snap = (int) ($meta['counts'][$table] ?? 0);
            $now = (int) ($live['counts'][$table] ?? 0);
            if ($snap !== $now) {
                $details[] = $table.': '.$snap.' → '.$now;
                $delta[$table] = $now - $snap;
            }
        }

        if (($meta['accounts'] ?? []) !== ($live['accounts'] ?? [])) {
            $details[] = 'ยอดบัญชีเงินจริงเปลี่ยน';
        }
        if (($meta['buckets'] ?? []) !== ($live['buckets'] ?? [])) {
            $details[] = 'ยอดกระเป๋าจัดสรรเปลี่ยน';
        }
        if (($meta['transactions'] ?? []) !== ($live['transactions'] ?? [])) {
            $details[] = 'รายการบัญชีเปลี่ยน';
        }
        if (($meta['counterparties'] ?? []) !== ($live['counterparties'] ?? [])) {
            $details[] = 'คู่ค้าเปลี่ยน';
        }
        if (($meta['tax_sums'] ?? []) !== ($live['tax_sums'] ?? [])) {
            $details[] = 'ผลรวมภาษีเปลี่ยน';
        }
        if (($meta['write_marker'] ?? []) !== ($live['write_marker'] ?? [])) {
            $details[] = 'มีการเขียนใหม่หลังจุดสำรอง';
        }

        return [
            'changed' => $details !== [],
            'details' => $details,
            'counts_delta' => $delta,
            'new_transactions' => max(0, (int) ($live['counts']['ledger_transactions'] ?? 0) - (int) ($meta['counts']['ledger_transactions'] ?? 0)),
        ];
    }

    /**
     * @param  array<string, mixed>  $view
     * @return array<string, mixed>
     */
    private function businessView(array $view): array
    {
        return [
            'counts' => $view['counts'],
            'accounts' => $view['accounts'],
            'buckets' => $view['buckets'],
            'counterparties' => $view['counterparties'] ?? [],
            'tax_sums' => $view['tax_sums'],
            'total_real_satang' => $view['total_real_satang'],
            'write_marker' => $view['write_marker'],
        ];
    }

    /**
     * Live database fingerprint including its write marker.
     *
     * @return array<string, mixed>
     */
    private function fingerprint(Tenant $tenant): array
    {
        return $this->fingerprintPath($this->requirePath($tenant), $tenant->id);
    }

    /**
     * @return array<string, mixed>
     */
    private function fingerprintPath(string $dbPath, string $tenantId): array
    {
        $summary = $this->summaryFromDb($dbPath, $tenantId);
        $summary['write_marker'] = $this->writeMarker($dbPath);
        $summary['_path'] = $dbPath;

        return $summary;
    }

    /**
     * @return array<string, int|string>
     */
    private function writeMarker(string $dbPath): array
    {
        $pdo = $this->openReadOnly($dbPath);
        try {
            $has = fn (string $table): bool => (bool) $pdo->query("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = '{$table}'")->fetchColumn();

            $marker = [
                'transactions' => $has('ledger_transactions') ? (int) $pdo->query('SELECT COUNT(*) FROM ledger_transactions')->fetchColumn() : 0,
                'max_tx_id' => $has('ledger_transactions') ? (int) $pdo->query('SELECT COALESCE(MAX(id), 0) FROM ledger_transactions')->fetchColumn() : 0,
                'gates' => $has('ledger_write_gates') ? (int) $pdo->query('SELECT COUNT(*) FROM ledger_write_gates')->fetchColumn() : 0,
                'gates_consumed' => $has('ledger_write_gates') ? (int) $pdo->query('SELECT COUNT(*) FROM ledger_write_gates WHERE consumed_at IS NOT NULL')->fetchColumn() : 0,
                'idempotency' => $has('ledger_idempotency') ? (int) $pdo->query('SELECT COUNT(*) FROM ledger_idempotency')->fetchColumn() : 0,
                'settings_updated_at' => $has('tenant_settings') ? (string) $pdo->query("SELECT COALESCE(MAX(updated_at), '') FROM tenant_settings")->fetchColumn() : '',
            ];

            // Hash every table touched by writable tenant data so any post-snapshot
            // mutation (including settings updates within the same timestamp) is
            // detected without trusting the sidecar manifest alone.
            foreach (self::COUNT_TABLES as $table) {
                $marker['digest_'.$table] = $has($table)
                    ? hash('sha256', json_encode($pdo->query('SELECT * FROM "'.$table.'" ORDER BY rowid')->fetchAll(PDO::FETCH_ASSOC), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR))
                    : '';
            }

            return $marker;
        } finally {
            $pdo = null;
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function summaryFromDb(string $dbPath, string $tenantId): array
    {
        $pdo = $this->openReadOnly($dbPath);
        try {
            $meta = $pdo->query('SELECT tenant_id, schema_version, protection FROM tenant_meta WHERE id = 1')->fetch(PDO::FETCH_ASSOC) ?: [];

            $tables = [];
            foreach ($pdo->query("SELECT name FROM sqlite_master WHERE type = 'table'")->fetchAll(PDO::FETCH_COLUMN) as $name) {
                if (is_string($name)) {
                    $tables[$name] = true;
                }
            }

            $counts = [];
            foreach (self::COUNT_TABLES as $table) {
                $counts[$table] = isset($tables[$table])
                    ? (int) $pdo->query("SELECT COUNT(*) FROM \"{$table}\"")->fetchColumn()
                    : 0;
            }

            $accounts = [];
            if (isset($tables['financial_accounts'])) {
                foreach ($pdo->query('SELECT id, name, type, balance_satang, status FROM financial_accounts ORDER BY id')->fetchAll(PDO::FETCH_ASSOC) as $row) {
                    $accounts[] = [
                        'id' => (int) $row['id'],
                        'name' => (string) $row['name'],
                        'type' => (string) $row['type'],
                        'balance_satang' => (int) $row['balance_satang'],
                        'status' => (string) $row['status'],
                    ];
                }
            }

            $buckets = [];
            if (isset($tables['allocation_buckets'])) {
                foreach ($pdo->query('SELECT id, name, balance_satang, status FROM allocation_buckets ORDER BY id')->fetchAll(PDO::FETCH_ASSOC) as $row) {
                    $buckets[] = [
                        'id' => (int) $row['id'],
                        'name' => (string) $row['name'],
                        'balance_satang' => (int) $row['balance_satang'],
                        'status' => (string) $row['status'],
                    ];
                }
            }

            $counterparties = [];
            if (isset($tables['counterparties'])) {
                foreach ($pdo->query('SELECT id, name, status, role_hint FROM counterparties ORDER BY id')->fetchAll(PDO::FETCH_ASSOC) as $row) {
                    $counterparties[] = [
                        'id' => (int) $row['id'],
                        'name' => (string) $row['name'],
                        'status' => (string) $row['status'],
                        'role_hint' => (string) $row['role_hint'],
                    ];
                }
            }

            $transactions = [];
            $reversalLinks = [];
            $taxSums = ['vat_satang' => 0, 'wht_satang' => 0, 'vat_count' => 0, 'wht_count' => 0];
            if (isset($tables['ledger_transactions'])) {
                // Suspended v4 tenants have no counterparty columns yet (B1).
                $txColumns = [];
                foreach ($pdo->query('PRAGMA table_info(ledger_transactions)')->fetchAll(PDO::FETCH_ASSOC) as $col) {
                    $txColumns[(string) $col['name']] = true;
                }
                $counterpartyIdExpr = isset($txColumns['counterparty_id']) ? 'counterparty_id' : 'NULL AS counterparty_id';
                foreach ($pdo->query("SELECT id, kind, status, account_id, counterpart_account_id, {$counterpartyIdExpr}, amount_satang, signed_satang, bucket_id, vat_satang, wht_satang, reverses_id FROM ledger_transactions ORDER BY id")->fetchAll(PDO::FETCH_ASSOC) as $row) {
                    $transactions[] = [
                        'id' => (int) $row['id'],
                        'kind' => (string) $row['kind'],
                        'status' => (string) $row['status'],
                        'account_id' => (int) $row['account_id'],
                        'counterpart_account_id' => $row['counterpart_account_id'] !== null ? (int) $row['counterpart_account_id'] : null,
                        'counterparty_id' => $row['counterparty_id'] !== null ? (int) $row['counterparty_id'] : null,
                        'amount_satang' => (int) $row['amount_satang'],
                        'signed_satang' => (int) $row['signed_satang'],
                        'bucket_id' => $row['bucket_id'] !== null ? (int) $row['bucket_id'] : null,
                        'vat_satang' => $row['vat_satang'] !== null ? (int) $row['vat_satang'] : null,
                        'wht_satang' => $row['wht_satang'] !== null ? (int) $row['wht_satang'] : null,
                        'reverses_id' => $row['reverses_id'] !== null ? (int) $row['reverses_id'] : null,
                    ];
                    if ($row['vat_satang'] !== null) {
                        $taxSums['vat_satang'] += (int) $row['vat_satang'];
                        $taxSums['vat_count']++;
                    }
                    if ($row['wht_satang'] !== null) {
                        $taxSums['wht_satang'] += (int) $row['wht_satang'];
                        $taxSums['wht_count']++;
                    }
                    if ($row['reverses_id'] !== null) {
                        $reversalLinks[] = [(int) $row['id'], (int) $row['reverses_id']];
                    }
                }
            }
            sort($reversalLinks);

            return [
                'tenant_id' => (string) ($meta['tenant_id'] ?? ''),
                'schema_version' => (string) ($meta['schema_version'] ?? ''),
                'protection' => (string) ($meta['protection'] ?? ''),
                'counts' => $counts,
                'accounts' => $accounts,
                'buckets' => $buckets,
                'transactions' => $transactions,
                'counterparties' => $counterparties,
                'tax_sums' => $taxSums,
                'reversal_links' => $reversalLinks,
                'total_real_satang' => array_sum(array_map(static fn (array $a): int => $a['status'] !== 'closed' ? $a['balance_satang'] : 0, $accounts)),
                '_requested_tenant' => $tenantId,
            ];
        } finally {
            $pdo = null;
        }
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    private function signManifest(array $meta): string
    {
        return hash_hmac('sha256', $this->manifestCanonicalJson($meta), self::manifestKey());
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    private function verifyManifest(array $meta): bool
    {
        $given = $meta['manifest_signature'] ?? null;
        if (! is_string($given) || preg_match('/^[a-f0-9]{64}$/', $given) !== 1) {
            return false;
        }
        unset($meta['manifest_signature']);

        return hash_equals($this->signManifest($meta), $given);
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    private function manifestCanonicalJson(array $meta): string
    {
        unset($meta['manifest_signature']);
        $this->sortKeysRecursive($meta);

        return json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    /**
     * @param  array<mixed>  $value
     */
    private function sortKeysRecursive(array &$value): void
    {
        foreach ($value as &$item) {
            if (is_array($item)) {
                $this->sortKeysRecursive($item);
            }
        }
        unset($item);
        if (! array_is_list($value)) {
            ksort($value);
        }
    }

    private static function manifestKey(): string
    {
        $appKey = (string) config('app.key');
        if ($appKey === '') {
            throw new RuntimeException('MANIFEST_SECRET_MISSING');
        }
        if (str_starts_with($appKey, 'base64:')) {
            $decoded = base64_decode(substr($appKey, 7), true);
            if ($decoded !== false) {
                $appKey = $decoded;
            }
        }

        return hash_hmac('sha256', self::MANIFEST_KEY_LABEL, $appKey, true);
    }

    private function backupDatabase(string $source, string $destination): void
    {
        if (is_file($destination)) {
            @unlink($destination);
        }
        foreach ([$destination.'-wal', $destination.'-shm', $destination.'-journal'] as $sidecar) {
            @unlink($sidecar);
        }

        $src = null;
        $dst = null;
        try {
            $src = new SQLite3($source, SQLITE3_OPEN_READONLY);
            $src->busyTimeout(10000);
            $dst = new SQLite3($destination, SQLITE3_OPEN_READWRITE | SQLITE3_OPEN_CREATE);
            $dst->busyTimeout(10000);

            if (! $src->backup($dst)) {
                throw new RuntimeException('BACKUP_API_FAILED');
            }
            $dst->exec('PRAGMA journal_mode = DELETE');
            $dst->close();
            $dst = null;
            $src->close();
            $src = null;
        } finally {
            if ($dst instanceof SQLite3) {
                $dst->close();
            }
            if ($src instanceof SQLite3) {
                $src->close();
            }
        }

        foreach ([$destination.'-wal', $destination.'-shm', $destination.'-journal'] as $sidecar) {
            if (is_file($sidecar)) {
                @unlink($sidecar);
            }
        }
    }

    private function setDeleteJournalMode(string $path): void
    {
        $db = new SQLite3($path, SQLITE3_OPEN_READWRITE);
        try {
            $db->busyTimeout(10000);
            $db->exec('PRAGMA journal_mode = DELETE');
        } finally {
            $db->close();
        }
    }

    private function checkpointDatabase(string $path): void
    {
        if (! is_file($path)) {
            return;
        }
        try {
            $pdo = new PDO('sqlite:'.$path, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            $pdo->exec('PRAGMA busy_timeout = 5000');
            $pdo->query('PRAGMA wal_checkpoint(TRUNCATE)')->fetchAll();
            $pdo = null;
        } catch (Throwable) {
            // Best effort: cutover still removes any stale WAL/SHM below.
        }
    }

    private function assertSqliteIntegrity(string $path): void
    {
        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            throw new RuntimeException('BACKUP_FILE_UNREADABLE');
        }
        $header = fread($handle, 16);
        fclose($handle);
        if ($header !== self::SQLITE_HDR) {
            throw new RuntimeException('BACKUP_NOT_SQLITE');
        }

        $db = new SQLite3($path, SQLITE3_OPEN_READONLY);
        try {
            $db->busyTimeout(5000);
            if ($db->querySingle('PRAGMA integrity_check') !== 'ok') {
                throw new RuntimeException('BACKUP_INTEGRITY_FAILED');
            }
        } finally {
            $db->close();
        }
    }

    private function openReadOnly(string $path): PDO
    {
        $pdo = new PDO('sqlite:'.$path, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::SQLITE_ATTR_OPEN_FLAGS => PDO::SQLITE_OPEN_READONLY,
        ]);
        $pdo->exec('PRAGMA busy_timeout = 5000');

        return $pdo;
    }

    private function closeConnections(): void
    {
        $this->context->clear();
        $this->ledgerDatabase->purge();
        DB::disconnect();
        DB::purge('central');
        DB::setDefaultConnection('central');
        if (class_exists(Livewire::class)) {
            try {
                Livewire::flushState();
            } catch (Throwable) {
            }
        }
    }

    private function requireTenant(string $tenantId): Tenant
    {
        $tenant = $this->registry->find($tenantId);

        if (! $tenant) {
            throw new InvalidTenantState('TENANT_NOT_FOUND');
        }

        $ownerId = $this->registry->ownerOf($tenant->id);
        if ($ownerId === null) {
            throw new InvalidTenantState('TENANT_OWNER_MISMATCH');
        }

        // Re-verify manifest + tenant metadata through the same fail-closed
        // path every tenant request uses, so schema_version reflects the
        // tenant's own database rather than the central registry row.
        return $this->provisioner->resolveFor($tenant, $ownerId);
    }

    private function requirePath(Tenant $tenant): string
    {
        if ($tenant->dbPath === null || ! is_file($tenant->dbPath)) {
            throw new InvalidTenantState('TENANT_DATABASE_MISSING');
        }

        return $tenant->dbPath;
    }

    private function ensureDir(string $dir): void
    {
        if (! is_dir($dir) && ! @mkdir($dir, 0700, true) && ! is_dir($dir)) {
            throw new RuntimeException('BACKUP_DIRECTORY_UNWRITABLE');
        }
    }

    private function removeDirectory(string $dir, string $stopAt): void
    {
        if (! is_dir($dir)) {
            return;
        }
        $realDir = realpath($dir);
        $realStop = realpath($stopAt);
        if ($realDir === false || $realStop === false || ! str_starts_with($realDir, $realStop)) {
            return;
        }
        foreach (scandir($realDir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $realDir.'/'.$entry;
            if (is_dir($path)) {
                $this->removeDirectory($path, $realStop);
            } else {
                @unlink($path);
            }
        }
        @rmdir($realDir);
    }
}
