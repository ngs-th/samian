<?php

namespace App\Domain\Tenant;

final class Manifest
{
    public const FORMAT_VERSION = '1.0';

    public const SCHEMA_VERSION = '7';

    public const PROTECTION = 'plaintext';

    /**
     * Every schema version this build recognises: 1..3 stay readable in
     * degraded read-only mode (v4 and v5 upgrade automatically); anything
     * outside this list fails closed as MANIFEST_SCHEMA_UNSUPPORTED.
     *
     * @var list<string>
     */
    public const KNOWN_SCHEMAS = ['1', '2', '3', '4', '5', '6', self::SCHEMA_VERSION];

    /**
     * No real encryption key exists in S1; these stay null until the
     * encrypted-at-rest tier ships.
     */
    public const KEY = [
        'id' => null,
        'version' => null,
        'holder' => null,
    ];

    /**
     * @return array<string, mixed>
     */
    public static function forTenant(Tenant $tenant): array
    {
        return [
            'tenant_id' => $tenant->id,
            'type' => $tenant->type,
            'name' => $tenant->name,
            'format_version' => self::FORMAT_VERSION,
            'schema_version' => self::SCHEMA_VERSION,
            'protection' => self::PROTECTION,
            'key' => self::KEY,
            'files' => ['tenant.sqlite'],
            'created_at' => now()->toIso8601String(),
        ];
    }

    /**
     * @param  array<string, mixed>  $manifest
     */
    public static function verifyProtection(array $manifest): void
    {
        if (($manifest['protection'] ?? null) !== self::PROTECTION) {
            throw new Exceptions\InvalidTenantState('MANIFEST_PROTECTION_UNSUPPORTED');
        }

        $key = $manifest['key'] ?? null;
        if (! is_array($key) || count($key) !== count(self::KEY)) {
            throw new Exceptions\InvalidTenantState('MANIFEST_KEY_UNSUPPORTED');
        }

        foreach (self::KEY as $field => $expected) {
            if (! array_key_exists($field, $key) || $key[$field] !== $expected) {
                throw new Exceptions\InvalidTenantState('MANIFEST_KEY_UNSUPPORTED');
            }
        }
    }

    /**
     * @param  array<string, mixed>  $manifest
     */
    public static function verify(array $manifest, string $expectedTenantId): void
    {
        self::verifyVersion($manifest, $expectedTenantId);

        if (($manifest['schema_version'] ?? null) !== self::SCHEMA_VERSION) {
            throw new Exceptions\InvalidTenantState('MANIFEST_SCHEMA_UNSUPPORTED');
        }

        self::verifyProtection($manifest);
    }

    /**
     * Identity + format only; lets a known older schema (v4) upgrade while
     * unknown or future versions still fail closed.
     *
     * @param  array<string, mixed>  $manifest
     */
    public static function verifyVersion(array $manifest, string $expectedTenantId): void
    {
        if (($manifest['tenant_id'] ?? null) !== $expectedTenantId) {
            throw new Exceptions\InvalidTenantState('MANIFEST_TENANT_MISMATCH');
        }

        if (($manifest['format_version'] ?? null) !== self::FORMAT_VERSION) {
            throw new Exceptions\InvalidTenantState('MANIFEST_FORMAT_UNSUPPORTED');
        }

        if (! in_array($manifest['schema_version'] ?? null, self::KNOWN_SCHEMAS, true)) {
            throw new Exceptions\InvalidTenantState('MANIFEST_SCHEMA_UNSUPPORTED');
        }
    }
}
