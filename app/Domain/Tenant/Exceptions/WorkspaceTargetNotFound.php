<?php

namespace App\Domain\Tenant\Exceptions;

use RuntimeException;

final class WorkspaceTargetNotFound extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('WORKSPACE_TARGET_NOT_FOUND');
    }
}
