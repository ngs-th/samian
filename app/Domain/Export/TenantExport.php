<?php

namespace App\Domain\Export;

use App\Domain\Ledger\Satang;
use App\Domain\Tenant\Tenant;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use PDO;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * Tenant-scoped open-format ZIP export (E01-REQ-20/21, INV-6, F7/W-17).
 *
 * Reads only the verified tenant's own SQLite database in read-only mode and
 * writes JSONL files + manifest.json with SHA-256 checksums. Every money field
 * is an integer satang string (INV-2); secrets, gate tokens, idempotency keys,
 * password hashes and other tenants' rows are never included. Export stays
 * available while the account is read-only, degraded or suspended.
 */
final class TenantExport
{
    public const FORMAT = 'samian-open-export';

    public const FORMAT_VERSION = '1.0';

    private const FILES = ['accounts.jsonl', 'allocation_buckets.jsonl', 'transactions.jsonl'];

    public function __construct(private readonly string $root) {}

    public static function defaultRoot(): string
    {
        return storage_path('app/private/exports');
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function jobs(Tenant $tenant): array
    {
        $dir = $this->tenantDir($tenant->id);
        if (! is_dir($dir)) {
            return [];
        }

        $jobs = [];
        foreach (glob($dir.'/*.json') ?: [] as $file) {
            $meta = json_decode((string) @file_get_contents($file), true);
            if (! is_array($meta)
                || ($meta['tenant_id'] ?? null) !== $tenant->id
                || ! is_string($meta['reference_id'] ?? null)
                || ! Str::isUuid($meta['reference_id'])
                || basename($file) !== $meta['reference_id'].'.json'
                || ! in_array($meta['status'] ?? null, ['building', 'ready', 'failed'], true)) {
                continue;
            }

            if ($meta['status'] === 'ready' && ! is_file($dir.'/'.$meta['reference_id'].'.zip')) {
                $meta['status'] = 'failed';
                $meta['error'] = 'สร้างไฟล์ส่งออกไม่สำเร็จ ข้อมูลของคุณไม่ได้รับผลกระทบ';
            }

            $jobs[] = $meta;
        }

        usort($jobs, static fn (array $a, array $b): int => [$b['created_at'] ?? '', $b['reference_id']] <=> [$a['created_at'] ?? '', $a['reference_id']]);

        return $jobs;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(Tenant $tenant, string $reference): ?array
    {
        if (! Str::isUuid($reference)) {
            return null;
        }

        $file = $this->tenantDir($tenant->id).'/'.$reference.'.json';
        if (! is_file($file)) {
            return null;
        }

        $meta = json_decode((string) @file_get_contents($file), true);

        if (! is_array($meta) || ($meta['tenant_id'] ?? null) !== $tenant->id || ($meta['reference_id'] ?? null) !== $reference) {
            return null;
        }

        return $meta;
    }

    public function zipPath(Tenant $tenant, string $reference): ?string
    {
        $meta = $this->find($tenant, $reference);
        if ($meta === null || ($meta['status'] ?? null) !== 'ready') {
            return null;
        }

        $dir = realpath($this->tenantDir($tenant->id));
        $zip = realpath($this->tenantDir($tenant->id).'/'.$reference.'.zip');

        if ($dir === false || $zip === false || ! str_starts_with($zip, $dir.DIRECTORY_SEPARATOR) || ! is_file($zip)) {
            return null;
        }

        return $zip;
    }

    /**
     * Start a fresh export job: writes the building metadata immediately so
     * the UI can show กำลังสร้าง before the ZIP build finishes (F7/W-17).
     *
     * @return array<string, mixed>
     */
    public function begin(Tenant $tenant): array
    {
        $reference = (string) Str::uuid();
        $dir = $this->tenantDir($tenant->id);
        $meta = [
            'reference_id' => $reference,
            'tenant_id' => $tenant->id,
            'tenant_type' => $tenant->type,
            'tenant_name' => $tenant->name,
            'status' => 'building',
            'created_at' => now()->toISOString(),
            'exported_at' => null,
            'format_version' => self::FORMAT_VERSION,
            'counts' => [],
            'total_records' => 0,
            'size_bytes' => 0,
            'zip_sha256' => null,
            'error' => null,
        ];

        try {
            $this->ensureDir($dir);
            $this->writeMetadata($dir, $reference, $meta);
        } catch (Throwable $e) {
            throw new RuntimeException('EXPORT_FAILED', 0, $e);
        }

        return $meta;
    }

    /**
     * Build the ZIP + manifest for a previously begun job and mark it ready.
     *
     * @return array<string, mixed>
     */
    public function complete(Tenant $tenant, string $reference): array
    {
        $dir = $this->tenantDir($tenant->id);
        $meta = $this->find($tenant, $reference);

        if ($meta === null || ($meta['status'] ?? null) !== 'building') {
            throw new RuntimeException('EXPORT_JOB_NOT_BUILDING');
        }

        try {
            $rows = $this->readTenantRows($tenant);
            $files = [];
            $contents = [];
            $counts = [
                'accounts' => count($rows['accounts']),
                'allocation_buckets' => count($rows['allocation_buckets']),
                'transactions' => count($rows['transactions']),
                'reversals' => count(array_filter($rows['transactions'], static fn (array $r): bool => ($r['kind'] ?? null) === 'reversal')),
                'tax_entries' => count(array_filter($rows['transactions'], static fn (array $r): bool => ($r['vat_satang'] ?? null) !== null || ($r['wht_satang'] ?? null) !== null)),
            ];

            foreach ([
                'accounts.jsonl' => $rows['accounts'],
                'allocation_buckets.jsonl' => $rows['allocation_buckets'],
                'transactions.jsonl' => $rows['transactions'],
            ] as $name => $list) {
                $content = self::jsonl($list);
                $files[] = [
                    'name' => $name,
                    'records' => count($list),
                    'sha256' => hash('sha256', $content),
                ];
                $contents[$name] = $content;
            }

            $exportedAt = now()->toISOString();
            $manifest = [
                'format' => self::FORMAT,
                'format_version' => self::FORMAT_VERSION,
                'exported_at' => $exportedAt,
                'reference_id' => $reference,
                'tenant_id' => $tenant->id,
                'tenant_type' => $tenant->type,
                'tenant_name' => $tenant->name,
                'schema_version' => $tenant->schemaVersion,
                'checksum_algorithm' => 'sha256',
                'counts' => $counts,
                'total_records' => $counts['accounts'] + $counts['allocation_buckets'] + $counts['transactions'],
                'files' => $files,
            ];
            $manifestJson = json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n";

            $tmpZip = $dir.'/'.$reference.'.zip.tmp';
            $zip = new ZipArchive;
            if ($zip->open($tmpZip, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('EXPORT_ZIP_FAILED');
            }
            try {
                foreach (self::FILES as $name) {
                    $zip->addFromString($name, $contents[$name]);
                }
                $zip->addFromString('manifest.json', $manifestJson);
            } finally {
                $zip->close();
            }

            $zipPath = $dir.'/'.$reference.'.zip';
            if (! @rename($tmpZip, $zipPath)) {
                @unlink($tmpZip);
                throw new RuntimeException('EXPORT_ZIP_FAILED');
            }

            $ready = array_merge($meta, [
                'status' => 'ready',
                'exported_at' => $exportedAt,
                'counts' => $counts,
                'total_records' => $manifest['total_records'],
                'size_bytes' => (int) filesize($zipPath),
                'zip_sha256' => hash_file('sha256', $zipPath),
                'error' => null,
            ]);
            $this->writeMetadata($dir, $reference, $ready);

            return $ready;
        } catch (Throwable $e) {
            @unlink($dir.'/'.$reference.'.zip.tmp');

            try {
                $this->writeMetadata($dir, $reference, array_merge($meta, [
                    'status' => 'failed',
                    'error' => 'สร้างไฟล์ส่งออกไม่สำเร็จ ข้อมูลของคุณไม่ได้รับผลกระทบ',
                ]));
            } catch (Throwable) {
                // The directory may be unwritable; the caller surfaces a generic error.
            }

            throw new RuntimeException('EXPORT_FAILED', 0, $e);
        }
    }

    /**
     * Build a fresh export ZIP for the tenant and return its safe metadata.
     *
     * @return array<string, mixed>
     */
    public function create(Tenant $tenant): array
    {
        $job = $this->begin($tenant);

        return $this->complete($tenant, (string) $job['reference_id']);
    }

    public function deleteJob(Tenant $tenant, string $reference): void
    {
        $meta = $this->find($tenant, $reference);
        if ($meta === null || ($meta['status'] ?? null) === 'ready') {
            return;
        }

        $dir = $this->tenantDir($tenant->id);
        @unlink($dir.'/'.$reference.'.json');
        @unlink($dir.'/'.$reference.'.zip');
        @unlink($dir.'/'.$reference.'.zip.tmp');
    }

    public function tenantDir(string $tenantId): string
    {
        return rtrim($this->root, '/').'/'.$tenantId;
    }

    /**
     * Create export rows from the tenant's own DB in read-only mode.
     *
     * @return array{accounts: list<array<string, mixed>>, allocation_buckets: list<array<string, mixed>>, transactions: list<array<string, mixed>>}
     */
    private function readTenantRows(Tenant $tenant): array
    {
        if ($tenant->dbPath === null || ! is_file($tenant->dbPath)) {
            throw new RuntimeException('EXPORT_DB_MISSING');
        }

        $pdo = new PDO('sqlite:'.$tenant->dbPath, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::SQLITE_ATTR_OPEN_FLAGS => PDO::SQLITE_OPEN_READONLY,
        ]);
        $pdo->exec('PRAGMA busy_timeout = 5000');

        try {
            $tables = $pdo->query("SELECT name FROM sqlite_master WHERE type = 'table'")->fetchAll(PDO::FETCH_COLUMN);

            $fetch = function (string $table) use ($pdo, $tenant, $tables): array {
                if (! in_array($table, $tables, true)) {
                    return [];
                }
                $stmt = $pdo->prepare("SELECT * FROM \"{$table}\" WHERE tenant_id = ? ORDER BY id");
                $stmt->execute([$tenant->id]);

                return $stmt->fetchAll();
            };

            $accounts = [];
            foreach ($fetch('financial_accounts') as $row) {
                $accounts[] = [
                    'id' => (int) ($row['id'] ?? 0),
                    'tenant_id' => $tenant->id,
                    'name' => (string) ($row['name'] ?? ''),
                    'type' => (string) ($row['type'] ?? ''),
                    'balance_satang' => self::satang($row['balance_satang'] ?? 0),
                    'opening_balance_satang' => self::satang($row['opening_balance_satang'] ?? 0),
                    'opening_date' => $row['opening_date'] ?? null,
                    'credit_limit_satang' => ($row['credit_limit_satang'] ?? null) !== null ? self::satang($row['credit_limit_satang']) : null,
                    'status' => (string) ($row['status'] ?? ''),
                    'closed_at' => $row['closed_at'] ?? null,
                    'created_at' => $row['created_at'] ?? null,
                    'updated_at' => $row['updated_at'] ?? null,
                ];
            }

            $buckets = [];
            foreach ($fetch('allocation_buckets') as $row) {
                $buckets[] = [
                    'id' => (int) ($row['id'] ?? 0),
                    'tenant_id' => $tenant->id,
                    'name' => (string) ($row['name'] ?? ''),
                    'balance_satang' => self::satang($row['balance_satang'] ?? 0),
                    'status' => (string) ($row['status'] ?? ''),
                    'archived_at' => $row['archived_at'] ?? null,
                    'created_at' => $row['created_at'] ?? null,
                    'updated_at' => $row['updated_at'] ?? null,
                ];
            }

            $transactions = [];
            foreach ($fetch('ledger_transactions') as $row) {
                $transactions[] = [
                    'id' => (int) ($row['id'] ?? 0),
                    'tenant_id' => $tenant->id,
                    'kind' => (string) ($row['kind'] ?? ''),
                    'status' => (string) ($row['status'] ?? ''),
                    'effective_date' => (string) ($row['effective_date'] ?? ''),
                    'description' => (string) ($row['description'] ?? ''),
                    'account_id' => isset($row['account_id']) ? (int) $row['account_id'] : null,
                    'account_name' => (string) ($row['account_name'] ?? ''),
                    'counterpart_account_id' => isset($row['counterpart_account_id']) ? (int) $row['counterpart_account_id'] : null,
                    'counterpart_account_name' => $row['counterpart_account_name'] ?? null,
                    'amount_satang' => self::satang($row['amount_satang'] ?? 0),
                    'signed_satang' => self::satang($row['signed_satang'] ?? 0),
                    'bucket_id' => isset($row['bucket_id']) ? (int) $row['bucket_id'] : null,
                    'bucket_name' => $row['bucket_name'] ?? null,
                    'vat_satang' => ($row['vat_satang'] ?? null) !== null ? self::satang($row['vat_satang']) : null,
                    'wht_satang' => ($row['wht_satang'] ?? null) !== null ? self::satang($row['wht_satang']) : null,
                    'tax_effective_date' => $row['tax_effective_date'] ?? null,
                    'tax_type' => $row['tax_type'] ?? null,
                    'tax_direction' => $row['tax_direction'] ?? null,
                    'tax_event_id' => $row['tax_event_id'] ?? null,
                    'reverses_id' => isset($row['reverses_id']) ? (int) $row['reverses_id'] : null,
                    'source' => (string) ($row['source'] ?? ''),
                    'confirmed_at' => $row['confirmed_at'] ?? null,
                    'created_at' => $row['created_at'] ?? null,
                    'updated_at' => $row['updated_at'] ?? null,
                ];
            }

            return [
                'accounts' => $accounts,
                'allocation_buckets' => $buckets,
                'transactions' => $transactions,
            ];
        } finally {
            $pdo = null;
        }
    }

    private static function satang(mixed $value): string
    {
        return (string) (int) $value;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private static function jsonl(array $rows): string
    {
        if ($rows === []) {
            return '';
        }

        $lines = [];
        foreach ($rows as $row) {
            $lines[] = json_encode($row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        }

        return implode("\n", $lines)."\n";
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    private function writeMetadata(string $dir, string $reference, array $meta): void
    {
        $json = json_encode($meta, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n";
        $tmp = $dir.'/'.$reference.'.json.tmp';
        if (@file_put_contents($tmp, $json, LOCK_EX) === false) {
            throw new RuntimeException('EXPORT_METADATA_WRITE_FAILED');
        }
        if (! @rename($tmp, $dir.'/'.$reference.'.json')) {
            @unlink($tmp);
            throw new RuntimeException('EXPORT_METADATA_WRITE_FAILED');
        }
    }

    private function ensureDir(string $dir): void
    {
        if (! is_dir($dir) && ! @mkdir($dir, 0700, true) && ! is_dir($dir)) {
            throw new RuntimeException('EXPORT_DIRECTORY_UNWRITABLE');
        }
    }

    public static function presentCreatedAt(string $iso): string
    {
        try {
            $dt = Carbon::parse($iso)->timezone(config('app.timezone'));
        } catch (Throwable) {
            return $iso;
        }

        return Satang::thaiDate($dt->format('Y-m-d')).' '.$dt->format('H:i').' น.';
    }
}
