<?php

namespace App\Support;

use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

/**
 * Counts an attempt before it is checked (E01-REQ-35). Each reservation runs
 * under a short cache lock on its own key, so two parallel requests never read
 * the same counter value. The lock covers only the counter update and never a
 * password hash, so a busy address does not queue behind a slow check.
 *
 * The lock is needed because the database cache store runs its increment in a
 * transaction, and SQLite does not lock rows, so concurrent increments can
 * fail with a busy error instead of queuing.
 *
 * Each slot belongs to the window it was taken in. RateLimiter stores that
 * window's end time under "<key>:timer", so reserve() records it and release()
 * gives a slot back only while that same window is still open. A slot from an
 * expired window never lowers the counter of the window that replaced it.
 */
final class ThrottleReservation
{
    /**
     * Takes one slot. The returned slot carries the hit count that includes it.
     * A busy store returns a refused slot, so the caller refuses.
     */
    public static function reserve(string $key, int $decaySeconds): ThrottleSlot
    {
        try {
            return Cache::lock(self::lockName($key), 5)
                ->block(5, function () use ($key, $decaySeconds): ThrottleSlot {
                    $hits = RateLimiter::hit($key, $decaySeconds);

                    return new ThrottleSlot($key, $hits, self::windowOf($key));
                });
        } catch (Throwable $e) {
            if (! self::isBusy($e)) {
                throw $e;
            }

            // A busy database store (SQLite) is refused like a lock timeout: fail closed, never a 500.
            return ThrottleSlot::refused($key);
        }
    }

    /**
     * Gives back the slot taken by reserve(), for a request that did not reach a
     * credential check, or for a correct password. The slot is returned only if
     * its window is still the open one. Otherwise the window has ended, and the
     * slot stays counted in the window it belongs to. A missed release only
     * leaves the counter higher, which is the safe direction, so a busy store
     * never fails the request.
     */
    public static function release(ThrottleSlot $slot): void
    {
        if (! $slot->taken()) {
            return;
        }

        try {
            Cache::lock(self::lockName($slot->key), 5)->block(5, function () use ($slot): void {
                // Checked under the same lock as reserve(), so no new window can open between the check and the decrement.
                if (self::windowOf($slot->key) !== $slot->window) {
                    return;
                }

                // The limiter may use its own cache store (cache.limiter), so
                // decrement on that store, not the default one.
                if (RateLimiter::attempts($slot->key) > 0) {
                    Cache::store(config('cache.limiter'))->decrement($slot->key);
                }
            });
        } catch (Throwable $e) {
            // Stay counted: the safe direction. Keep the reason for operators.
            report($e);
        }
    }

    /**
     * The end time of the window that holds this key, or null when no window is open.
     */
    private static function windowOf(string $key): ?string
    {
        $timer = Cache::store(config('cache.limiter'))->get(RateLimiter::cleanRateLimiterKey($key).':timer');

        return $timer === null ? null : (string) $timer;
    }

    /**
     * True when the error is a busy or locked SQLite store. The driver raises
     * a raw PDOException from BEGIN IMMEDIATE, and Laravel wraps others in a
     * QueryException, so the message is checked along the whole chain.
     */
    private static function isBusy(Throwable $e): bool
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

    private static function lockName(string $key): string
    {
        return 'throttle-lock:'.sha1($key);
    }
}
