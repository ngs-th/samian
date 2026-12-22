<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * E01-REQ-25 / ADR-0002: one owner may hold one personal and one company
 * workspace. Existing tenant UUIDs and rows are preserved byte-for-byte in a
 * transactional SQLite table rebuild (CHECK on type + UNIQUE(owner_id, type)).
 * Down refuses to restore unique(owner_id) while any owner holds two rows.
 */
return new class extends Migration
{
    public function up(): void
    {
        $db = DB::connection('central');

        $before = $db->table('tenants')
            ->select('id', 'owner_id', 'type', 'name', 'slug', 'status', 'db_path', 'schema_version')
            ->orderBy('id')
            ->get()
            ->map(fn (object $r): array => (array) $r)
            ->all();

        $db->transaction(function () use ($db, $before): void {
            $db->statement('CREATE TABLE tenants__dual_workspace (
                id varchar(36) NOT NULL PRIMARY KEY,
                owner_id integer NOT NULL,
                type varchar(16) NOT NULL CHECK (type IN (\'personal\', \'company\')),
                name varchar NOT NULL,
                slug varchar NOT NULL,
                status varchar(16) NOT NULL DEFAULT \'active\',
                db_path varchar NULL,
                created_at datetime NULL,
                updated_at datetime NULL,
                schema_version varchar(8) NULL,
                UNIQUE (owner_id, type)
            )');

            $db->statement('INSERT INTO tenants__dual_workspace (id, owner_id, type, name, slug, status, db_path, created_at, updated_at, schema_version)
                SELECT id, owner_id, type, name, slug, status, db_path, created_at, updated_at, schema_version FROM tenants');

            $db->statement('DROP TABLE tenants');
            $db->statement('ALTER TABLE tenants__dual_workspace RENAME TO tenants');

            Schema::connection('central')->table('users', function (Blueprint $table): void {
                $table->string('last_tenant_id', 36)->nullable()->after('remember_token');
            });

            $after = $db->table('tenants')
                ->select('id', 'owner_id', 'type', 'name', 'slug', 'status', 'db_path', 'schema_version')
                ->orderBy('id')
                ->get()
                ->map(fn (object $r): array => (array) $r)
                ->all();

            if ($after !== $before) {
                throw new RuntimeException('TENANT_MIGRATION_VERIFY_FAILED');
            }
        });
    }

    public function down(): void
    {
        $db = DB::connection('central');

        $ownersWithTwo = (int) $db->table('tenants')
            ->select('owner_id')
            ->groupBy('owner_id')
            ->havingRaw('COUNT(*) > 1')
            ->get()
            ->count();

        if ($ownersWithTwo > 0) {
            throw new RuntimeException('TENANT_DUAL_WORKSPACE_DOWN_REFUSED');
        }

        $before = $db->table('tenants')
            ->select('id', 'owner_id', 'type', 'name', 'slug', 'status', 'db_path', 'schema_version')
            ->orderBy('id')
            ->get()
            ->map(fn (object $r): array => (array) $r)
            ->all();

        $db->transaction(function () use ($db, $before): void {
            $db->statement('CREATE TABLE tenants__single_workspace (
                id varchar(36) NOT NULL PRIMARY KEY,
                owner_id integer NOT NULL UNIQUE,
                type varchar(16) NOT NULL,
                name varchar NOT NULL,
                slug varchar NOT NULL,
                status varchar(16) NOT NULL DEFAULT \'active\',
                db_path varchar NULL,
                created_at datetime NULL,
                updated_at datetime NULL,
                schema_version varchar(8) NULL
            )');

            $db->statement('INSERT INTO tenants__single_workspace (id, owner_id, type, name, slug, status, db_path, created_at, updated_at, schema_version)
                SELECT id, owner_id, type, name, slug, status, db_path, created_at, updated_at, schema_version FROM tenants');

            $db->statement('DROP TABLE tenants');
            $db->statement('ALTER TABLE tenants__single_workspace RENAME TO tenants');

            Schema::connection('central')->table('users', function (Blueprint $table): void {
                $table->dropColumn('last_tenant_id');
            });

            $after = $db->table('tenants')
                ->select('id', 'owner_id', 'type', 'name', 'slug', 'status', 'db_path', 'schema_version')
                ->orderBy('id')
                ->get()
                ->map(fn (object $r): array => (array) $r)
                ->all();

            if ($after !== $before) {
                throw new RuntimeException('TENANT_DOWN_MIGRATION_VERIFY_FAILED');
            }
        });
    }
};
