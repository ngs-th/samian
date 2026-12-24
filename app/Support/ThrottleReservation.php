<?php

namespace App\Support;

use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Counts an attempt before it is checked (E01-REQ-35). Each reservation runs
 * under a short cache lock on its own key, so two parallel requests never read
 * the same counter value. The lock covers only the counter update and never a
 * password hash, so a busy address does not queue behind a slow check.
 *
 * The lock is needed because the database cache store runs its increment in a
 * transaction, and SQLite does not lock rows, so concurrent increments can
 * fail with a busy error instead of queuing.
 */
final class ThrottleReservation
{
    /**
     * Takes one slot and returns the counter value that includes it. Returns
     * PHP_INT_MAX when the lock cannot be taken, so the caller refuses.
     */
    public static function reserve(string $key, int $decaySeconds): int
    {
        try {
            return Cache::lock(self::lockName($key), 5)
                ->block(5, fn (): int => RateLimiter::hit($key, $decaySeconds));
        } catch (LockTimeoutException|QueryException) {
            // A busy database store (SQLite) is refused like a lock timeout: fail closed, never a 500.
            return PHP_INT_MAX;
        }
    }

    /**
     * Gives back one slot taken by reserve(), for a request that did not reach
     * a credential check. A missed release only leaves the counter higher,
     * which is the safe direction.
     */
    public static function release(string $key): void
    {
        try {
            Cache::lock(self::lockName($key), 5)->block(5, function () use ($key): void {
                // The limiter may use its own cache store (cache.limiter), so
                // decrement on that store, not the default one.
                if (RateLimiter::attempts($key) > 0) {
                    Cache::store(config('cache.limiter'))->decrement($key);
                }
            });
        } catch (LockTimeoutException|QueryException) {
            // Stay counted: the safe direction.
        }
    }

    private static function lockName(string $key): string
    {
        return 'throttle-lock:'.sha1($key);
    }
}
