<?php

namespace App\Domain\Tenant\Support;

use App\Domain\Tenant\Contracts\TenantRegistry;
use App\Domain\Tenant\Exceptions\InvalidTenantState;
use App\Domain\Tenant\Manifest;
use App\Domain\Tenant\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class ElixirTenantRegistry implements TenantRegistry
{
    public function find(string $tenantId): ?Tenant
    {
        if (! Str::isUuid($tenantId)) {
            return null;
        }

        $row = DB::connection('central')->table('tenants')->where('id', $tenantId)->first();

        return $row ? $this->hydrate($row) : null;
    }

    public function ownerOf(string $tenantId): ?int
    {
        if (! Str::isUuid($tenantId)) {
            return null;
        }

        $owner = DB::connection('central')->table('tenants')
            ->where('id', $tenantId)
            ->value('owner_id');

        return $owner !== null ? (int) $owner : null;
    }

    public function findForUser(int $userId, string $slug): ?Tenant
    {
        $row = DB::connection('central')->table('tenants')
            ->where('owner_id', $userId)
            ->where('slug', $slug)
            ->first();

        return $row ? $this->hydrate($row) : null;
    }

    public function create(string $type, string $name, int $ownerId): Tenant
    {
        $id = (string) Str::uuid();
        $slug = Str::slug($name) ?: $type;

        DB::connection('central')->table('tenants')->insert([
            'id' => $id,
            'owner_id' => $ownerId,
            'type' => $type,
            'name' => $name,
            'slug' => $slug,
            'status' => 'active',
            'schema_version' => Manifest::SCHEMA_VERSION,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $tenant = $this->find($id);
        if (! $tenant) {
            throw new InvalidTenantState('TENANT_CREATE_FAILED');
        }

        return $tenant;
    }

    public function updatePath(string $tenantId, string $path): void
    {
        DB::connection('central')->table('tenants')
            ->where('id', $tenantId)
            ->update(['db_path' => $path, 'updated_at' => now()]);
    }

    public function updateSchemaVersion(string $tenantId, string $version): void
    {
        DB::connection('central')->table('tenants')
            ->where('id', $tenantId)
            ->update(['schema_version' => $version, 'updated_at' => now()]);
    }

    public function schemaVersionOf(string $tenantId): ?string
    {
        $version = DB::connection('central')->table('tenants')
            ->where('id', $tenantId)
            ->value('schema_version');

        return $version !== null ? (string) $version : null;
    }

    public function rename(string $tenantId, string $name): void
    {
        DB::connection('central')->table('tenants')
            ->where('id', $tenantId)
            ->update(['name' => $name, 'updated_at' => now()]);
    }

    public function delete(string $tenantId): void
    {
        DB::connection('central')->table('tenants')->where('id', $tenantId)->delete();
    }

    public function forOwner(int $ownerId): array
    {
        return DB::connection('central')->table('tenants')
            ->where('owner_id', $ownerId)
            ->orderBy('created_at')
            ->get()
            ->map(fn (object $row): Tenant => $this->hydrate($row))
            ->all();
    }

    public function findByOwnerAndType(int $ownerId, string $type): ?Tenant
    {
        $row = DB::connection('central')->table('tenants')
            ->where('owner_id', $ownerId)
            ->where('type', $type)
            ->orderBy('created_at')
            ->first();

        return $row ? $this->hydrate($row) : null;
    }

    private function hydrate(object $row): Tenant
    {
        return new Tenant(
            id: (string) $row->id,
            type: (string) $row->type,
            name: (string) $row->name,
            status: (string) $row->status,
            dbPath: $row->db_path !== null ? (string) $row->db_path : null,
            // Without it every workspace open looks outdated and rewrites the central row (E01-REQ-60).
            schemaVersion: $row->schema_version !== null ? (string) $row->schema_version : null,
        );
    }
}
