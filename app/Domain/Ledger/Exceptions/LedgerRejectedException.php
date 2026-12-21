<?php

namespace App\Domain\Ledger\Exceptions;

use RuntimeException;

/**
 * Domain rejection for invalid ledger/account input. The message is a Thai
 * sentence safe to show as inline form feedback.
 */
final class LedgerRejectedException extends RuntimeException
{
    public function __construct(public readonly string $reason, string $message)
    {
        parent::__construct($message);
    }
}
