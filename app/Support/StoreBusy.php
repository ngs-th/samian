<?php

namespace App\Support;

use Illuminate\Contracts\Cache\LockTimeoutException;
use Throwable;

/**
 * True when an error means the SQLite store is busy or locked. The driver
 * raises a raw PDOException from BEGIN IMMEDIATE, and Laravel wraps others in
 * a QueryException, so the message is checked along the whole chain.
 */
final class StoreBusy
{
    public static function isBusy(Throwable $e): bool
    {
        for ($current = $e; $current !== null; $current = $current->getPrevious()) {
            if ($current instanceof LockTimeoutException) {
                return true;
            }

            $message = strtolower($current->getMessage());

            if (str_contains($message, 'database is locked')
                || str_contains($message, 'database table is locked')
                || str_contains($message, 'sqlite_busy')) {
                return true;
            }
        }

        return false;
    }
}
