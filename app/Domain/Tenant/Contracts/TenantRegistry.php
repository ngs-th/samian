<?php

namespace App\Domain\Tenant\Contracts;

use App\Domain\Tenant\Tenant;

interface TenantRegistry
{
    public function find(string $tenantId): ?Tenant;

    public function ownerOf(string $tenantId): ?int;

    public function findForUser(int $userId, string $slug): ?Tenant;

    public function create(string $type, string $name, int $ownerId): Tenant;

    public function updatePath(string $tenantId, string $path): void;

    public function rename(string $tenantId, string $name): void;

    public function delete(string $tenantId): void;

    /**
     * @return list<Tenant>
     */
    public function forOwner(int $ownerId): array;
}
