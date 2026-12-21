<?php

namespace App\Domain\Tenant;

final class Manifest
{
    public const FORMAT_VERSION = '1.0';

    public const SCHEMA_VERSION = '1';

    public const PROTECTION = 'at-rest';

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
            'key' => [
                'id' => 'tenant-'.$tenant->id,
                'version' => 1,
                'holder' => 'tenant',
            ],
            'files' => ['tenant.sqlite'],
            'created_at' => now()->toIso8601String(),
        ];
    }

    /**
     * @param  array<string, mixed>  $manifest
     */
    public static function verify(array $manifest, string $expectedTenantId): void
    {
        if (($manifest['tenant_id'] ?? null) !== $expectedTenantId) {
            throw new Exceptions\InvalidTenantState('MANIFEST_TENANT_MISMATCH');
        }

        if (($manifest['format_version'] ?? null) !== self::FORMAT_VERSION) {
            throw new Exceptions\InvalidTenantState('MANIFEST_FORMAT_UNSUPPORTED');
        }

        if (($manifest['schema_version'] ?? null) !== self::SCHEMA_VERSION) {
            throw new Exceptions\InvalidTenantState('MANIFEST_SCHEMA_UNSUPPORTED');
        }

        if (($manifest['protection'] ?? null) !== self::PROTECTION) {
            throw new Exceptions\InvalidTenantState('MANIFEST_PROTECTION_UNSUPPORTED');
        }
    }
}
