<?php

namespace App\Support\Session;

use RuntimeException;
use Throwable;

/**
 * The central store could not finish a request, so it is refused with a 503
 * that states the real result (E01-REQ-40). Rendered by bootstrap/app.php as
 * a page that reads no store and no session.
 */
final class StoreUnavailable extends RuntimeException
{
    public function __construct(public readonly StoreOutcome $outcome, ?Throwable $previous = null)
    {
        parent::__construct($outcome->value, 0, $previous);
    }

    public function userMessage(): string
    {
        return $this->outcome->message();
    }
}
