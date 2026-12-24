<?php

namespace App\Domain\Ledger;

use App\Domain\Ledger\Exceptions\LedgerRejectedException;
use App\Domain\Tenant\Tenant;
use Illuminate\Database\Connection;

/**
 * Server-issued, HMAC-bound, one-time write gates (AD-11, INV-3, E01-REQ-13).
 *
 * The token binds tenant, actor, scope (writer vs approver), purpose, the
 * canonical payload hash, issue time and expiry. The authoritative one-time
 * record lives in the tenant's own ledger_write_gates table and is consumed
 * inside the same IMMEDIATE transaction as the ledger write, so a rolled-back
 * write never burns the gate and a committed gate can never be used twice.
 * Writer and approver scopes are signed with distinct derived secrets.
 */
final class LedgerGate
{
    public const SCOPE_WRITER = 'writer';

    public const SCOPE_APPROVER = 'approver';

    public const PURPOSE_WRITE = 'ledger.write';

    public const SCOPES = [self::SCOPE_WRITER, self::SCOPE_APPROVER];

    public const DEFAULT_TTL_SECONDS = 300;

    public function __construct(private readonly LedgerDatabase $database) {}

    /**
     * @return array{gate: string, gate_id: string, expires_at: string, ttl_seconds: int}
     */
    public function issue(Tenant $tenant, int $actorId, string $scope, string $payloadHash, ?int $ttlSeconds = null, string $purpose = self::PURPOSE_WRITE, ?int $tenantSwitchEpoch = null): array
    {
        if ($tenant->dbPath === null) {
            throw new LedgerRejectedException('TENANT_UNAVAILABLE', 'ไม่พบบัญชีนี้ในเซสชัน');
        }

        if (! in_array($scope, self::SCOPES, true)) {
            throw new LedgerRejectedException('GATE_SCOPE_INVALID', 'ขอบเขตคำขอไม่ถูกต้อง');
        }

        if ($actorId <= 0) {
            throw new LedgerRejectedException('ACTOR_REQUIRED', 'ไม่พบผู้ใช้สำหรับการบันทึกนี้');
        }

        if (preg_match('/^[a-f0-9]{64}$/', $payloadHash) !== 1) {
            throw new LedgerRejectedException('GATE_MALFORMED', 'คำขอยืนยันไม่ถูกต้อง');
        }

        $switchEpoch = $tenantSwitchEpoch ?? LedgerContext::epoch();

        // No valid workspace epoch: refuse to issue a gate that could later match.
        if ($switchEpoch < 0) {
            throw new LedgerRejectedException('WORKSPACE_STALE_EPOCH', 'แท็บนี้ใช้บันทึกต่อไม่ได้');
        }

        $ttl = $ttlSeconds ?? (int) config('ledger.gate_ttl_seconds', self::DEFAULT_TTL_SECONDS);
        $issuedAt = now()->getTimestamp();
        $expiresAt = $issuedAt + $ttl;
        $gateId = bin2hex(random_bytes(16));

        $payload = [
            'v' => 1,
            'gate_id' => $gateId,
            'tenant_id' => $tenant->id,
            'actor_id' => $actorId,
            'scope' => $scope,
            'purpose' => $purpose,
            'payload_hash' => $payloadHash,
            'issued_at' => $issuedAt,
            'expires_at' => $expiresAt,
            'tenant_switch_epoch' => $switchEpoch,
        ];

        $encoded = self::encode($payload);
        $token = $encoded.'.'.hash_hmac('sha256', $encoded, self::secretFor($scope));

        try {
            $connection = $this->database->connection($tenant->dbPath);
            $connection->table('ledger_write_gates')->insert([
                'gate_id' => $gateId,
                'tenant_id' => $tenant->id,
                'actor_id' => $actorId,
                'actor_scope' => $scope,
                'purpose' => $purpose,
                'payload_hash' => $payloadHash,
                'payload_json' => self::canonicalJson($payload),
                'issued_at' => $issuedAt,
                'expires_at' => $expiresAt,
                'consumed_at' => null,
            ]);
        } finally {
            $this->database->purge();
        }

        return [
            'gate' => $token,
            'gate_id' => $gateId,
            'expires_at' => now()->setTimestamp($expiresAt)->toIso8601String(),
            'ttl_seconds' => $ttl,
        ];
    }

    /**
     * Verify signature, claims, expiry, payload binding and atomically consume
     * the gate on the writer's own connection/transaction.
     *
     * @return array<string, mixed>
     */
    public function verifyAndConsume(
        Connection $connection,
        string $token,
        Tenant $tenant,
        int $actorId,
        string $expectedScope,
        string $presentedPayloadHash,
        string $purpose = self::PURPOSE_WRITE,
    ): array {
        if (trim($token) === '') {
            throw new LedgerRejectedException('GATE_REQUIRED', 'ไม่พบคำขอยืนยันการบันทึก กรุณาลองใหม่');
        }

        if (preg_match('/^([A-Za-z0-9_-]{1,8192})\.([a-f0-9]{64})$/', $token, $matches) !== 1) {
            throw new LedgerRejectedException('GATE_MALFORMED', 'คำขอยืนยันไม่ถูกต้อง');
        }

        $decoded = base64_decode(strtr($matches[1], '-_', '+/'), true);
        $payload = $decoded === false ? null : json_decode($decoded, true);

        if (! is_array($payload)
            || ($payload['v'] ?? null) !== 1
            || preg_match('/^[a-f0-9]{32}$/', (string) ($payload['gate_id'] ?? '')) !== 1
            || ! is_string($payload['scope'] ?? null)
            || ! in_array($payload['scope'], self::SCOPES, true)
            || ! is_int($payload['actor_id'] ?? null)
            || ! is_int($payload['issued_at'] ?? null)
            || ! is_int($payload['expires_at'] ?? null)
            || ! is_string($payload['payload_hash'] ?? null)
            || ! is_string($payload['tenant_id'] ?? null)
            || ! is_string($payload['purpose'] ?? null)
        ) {
            throw new LedgerRejectedException('GATE_MALFORMED', 'คำขอยืนยันไม่ถูกต้อง');
        }

        $expectedSignature = hash_hmac('sha256', $matches[1], self::secretFor($payload['scope']));
        if (! hash_equals($expectedSignature, $matches[2])) {
            throw new LedgerRejectedException('GATE_INVALID', 'คำขอยืนยันไม่ถูกต้องหรือถูกแก้ไข');
        }

        if ($payload['scope'] !== $expectedScope) {
            throw new LedgerRejectedException('GATE_SCOPE_MISMATCH', 'คำขอนี้ไม่ได้ออกให้สำหรับการบันทึกนี้');
        }

        if (! hash_equals($tenant->id, $payload['tenant_id']) || $payload['actor_id'] !== $actorId || $payload['purpose'] !== $purpose) {
            throw new LedgerRejectedException('GATE_INVALID', 'คำขอยืนยันไม่ถูกต้องหรือถูกแก้ไข');
        }

        if (! is_int($payload['tenant_switch_epoch'] ?? null)) {
            throw new LedgerRejectedException('GATE_MALFORMED', 'คำขอยืนยันไม่ถูกต้อง');
        }

        $currentEpoch = LedgerContext::epoch();

        if ($currentEpoch < 0 || $payload['tenant_switch_epoch'] !== $currentEpoch) {
            throw new LedgerRejectedException('WORKSPACE_STALE_EPOCH', 'แท็บนี้ใช้บันทึกต่อไม่ได้');
        }

        if (preg_match('/^[a-f0-9]{64}$/', $payload['payload_hash']) !== 1) {
            throw new LedgerRejectedException('GATE_MALFORMED', 'คำขอยืนยันไม่ถูกต้อง');
        }

        $row = $connection->table('ledger_write_gates')
            ->where('gate_id', $payload['gate_id'])
            ->where('tenant_id', $tenant->id)
            ->first();

        if ($row === null
            || (string) $row->payload_hash !== $payload['payload_hash']
            || (int) $row->actor_id !== $actorId
            || (string) $row->actor_scope !== $expectedScope
            || (string) $row->purpose !== $purpose
            || (int) $row->issued_at !== $payload['issued_at']
            || (int) $row->expires_at !== $payload['expires_at']
        ) {
            throw new LedgerRejectedException('GATE_INVALID', 'คำขอยืนยันไม่ถูกต้องหรือถูกแก้ไข');
        }

        if (! hash_equals((string) $row->payload_hash, $payload['payload_hash']) || ! hash_equals($payload['payload_hash'], $presentedPayloadHash)) {
            throw new LedgerRejectedException('GATE_PAYLOAD_MISMATCH', 'เนื้อหารายการเปลี่ยนหลังตรวจสอบ กรุณายืนยันใหม่');
        }

        $now = now()->getTimestamp();
        if ($now >= (int) $row->expires_at || $now >= $payload['expires_at']) {
            throw new LedgerRejectedException('GATE_EXPIRED', 'คำขอหมดอายุ กรุณายืนยันใหม่');
        }

        if ($row->consumed_at !== null) {
            throw new LedgerRejectedException('GATE_ALREADY_USED', 'คำขอนี้ถูกใช้ไปแล้ว');
        }

        $affected = $connection->table('ledger_write_gates')
            ->where('gate_id', $payload['gate_id'])
            ->where('tenant_id', $tenant->id)
            ->whereNull('consumed_at')
            ->update(['consumed_at' => $now]);

        if ((int) $affected !== 1) {
            throw new LedgerRejectedException('GATE_ALREADY_USED', 'คำขอนี้ถูกใช้ไปแล้ว');
        }

        return $payload;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function canonicalJson(array $payload): string
    {
        return json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private static function encode(array $payload): string
    {
        return rtrim(strtr(base64_encode(self::canonicalJson($payload)), '+/', '-_'), '=');
    }

    private static function secretFor(string $scope): string
    {
        $appKey = (string) config('app.key');

        if ($appKey === '') {
            throw new LedgerRejectedException('GATE_SECRET_MISSING', 'ยังไม่ได้ตั้งค่ากุญแจสำหรับการยืนยันการบันทึก');
        }

        if (str_starts_with($appKey, 'base64:')) {
            $decoded = base64_decode(substr($appKey, 7), true);
            if ($decoded !== false) {
                $appKey = $decoded;
            }
        }

        return hash_hmac('sha256', 'samian-ledger-gate|'.$scope.'|v1', $appKey, true);
    }
}
