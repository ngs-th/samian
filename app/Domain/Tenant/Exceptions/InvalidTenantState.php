<?php

namespace App\Domain\Tenant\Exceptions;

use RuntimeException;

final class InvalidTenantState extends RuntimeException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct($reason);
    }
}
