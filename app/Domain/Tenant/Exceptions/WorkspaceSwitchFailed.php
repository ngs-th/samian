<?php

namespace App\Domain\Tenant\Exceptions;

use RuntimeException;

final class WorkspaceSwitchFailed extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('WORKSPACE_SWITCH_FAILED');
    }
}
