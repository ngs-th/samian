<?php

namespace App\Domain\Tenant;

use App\Domain\Tenant\Exceptions\InvalidTenantState;

final readonly class Tenant
{
    public function __construct(
        public string $id,
        public string $type,
        public string $name,
        public string $status,
        public ?string $dbPath = null,
        public ?string $manifestPath = null,
        public ?string $schemaVersion = null,
        public ?string $formatVersion = null,
        public ?string $protection = null,
        public bool $degraded = false,
    ) {
        if (! in_array($type, self::TYPES, true)) {
            throw new InvalidTenantState('INVALID_TENANT_TYPE');
        }

        if (! in_array($status, self::STATUSES, true)) {
            throw new InvalidTenantState('INVALID_TENANT_STATUS');
        }
    }

    public const TYPES = ['personal', 'company'];

    public const STATUSES = ['active', 'suspended', 'exported'];

    public function isPersonal(): bool
    {
        return $this->type === 'personal';
    }

    public function isCompany(): bool
    {
        return $this->type === 'company';
    }

    public function isSuspended(): bool
    {
        return $this->status === 'suspended';
    }

    /**
     * Read-only means the database is still readable (wire-compatible enough
     * for export) but schema upgrades are pending, or the account is suspended.
     */
    public function readOnly(): bool
    {
        return $this->degraded || $this->status !== 'active';
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function accentColor(): string
    {
        return $this->isPersonal() ? 'var(--color-tenant-personal)' : 'var(--color-tenant-company)';
    }

    public function typeLabel(): string
    {
        return $this->isPersonal() ? 'บุคคล' : 'บริษัท';
    }

    public function titlePrefix(): string
    {
        return $this->isPersonal() ? '[บุคคล]' : '[บริษัท]';
    }

    public function badgeLabel(): string
    {
        return $this->typeLabel().' · '.$this->name;
    }

    public function icon(): string
    {
        return $this->isPersonal() ? 'user' : 'building-office';
    }
}
