<?php

namespace App\Domain\Tenant\Support;

use App\Domain\Tenant\Tenant;

final class TenantContext
{
    private ?Tenant $current = null;

    public function set(Tenant $tenant): void
    {
        $this->current = $tenant;
    }

    public function clear(): void
    {
        $this->current = null;
    }

    public function current(): ?Tenant
    {
        return $this->current;
    }

    public function id(): ?string
    {
        return $this->current?->id;
    }
}
