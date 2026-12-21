<?php

namespace App\Domain\Ledger\Exceptions;

use RuntimeException;

/**
 * Domain rejection for invalid ledger/account input. The message is a Thai
 * sentence safe to show as inline form feedback.
 */
final class LedgerRejectedException extends RuntimeException
{
    public function __construct(public readonly string $reason, string $message, ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
