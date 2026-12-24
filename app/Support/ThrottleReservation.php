<?php

namespace App\Support;

use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Cache;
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
 * Each key keeps one cache row that holds both its window end time and its hit
 * count, written together under the lock. RateLimiter keeps the count and the
 * timer in two rows that can expire a second apart, which can record a slot in
 * the wrong window. With one row a slot always belongs to exactly one window,
 * and release() gives it back only to that window. A window that has ended
 * never lowers the window that replaced it.
 */
final class ThrottleReservation
{
    /**
     * How long a counter lock lives. It must outlast a stalled store for the
     * writes inside the lock, or a second writer can read the same counter and a
     * count is lost (E01-REQ-38). Each statement inside the lock waits at most
     * the SQLite busy timeout (5 s), so 15 s covers a stall of 4.2 to 4.95 s. A
     * stall that holds every statement at its full wait could still outlast it.
     * The cost: if an unlock fails, that key stays refused for up to this many
     * seconds.
     */
    private const LOCK_SECONDS = 15;

    /** How long a request waits for the counter lock before it is refused. */
    private const LOCK_WAIT_SECONDS = 5;

    /**
     * Takes one slot. The returned slot carries the hit count that includes it
     * and the id of the window it was taken in. A busy store returns a
     * refused slot, so the caller refuses.
     */
    public static function reserve(string $key, int $decaySeconds): ThrottleSlot
    {
        try {
            return Cache::lock(self::lockName($key), self::LOCK_SECONDS)
                ->block(self::LOCK_WAIT_SECONDS, function () use ($key, $decaySeconds): ThrottleSlot {
                    $now = time();
                    $state = self::openWindow($key, $now)
                        ?? ['id' => bin2hex(random_bytes(8)), 'until' => $now + $decaySeconds, 'hits' => 0];
                    $state['hits']++;

                    self::store()->put(self::counterName($key), $state, max(1, $state['until'] - $now));

                    return new ThrottleSlot($key, $state['hits'], $state['id']);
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
     * credential check, or for a correct password. The slot is returned only to
     * the window it was taken in. If that window has ended, the slot stays
     * counted there and never lowers the window that replaced it. A missed
     * release only leaves the counter higher, which is the safe direction, so a
     * busy store never fails the request.
     */
    public static function release(ThrottleSlot $slot): void
    {
        if (! $slot->taken()) {
            return;
        }

        try {
            Cache::lock(self::lockName($slot->key), self::LOCK_SECONDS)
                ->block(self::LOCK_WAIT_SECONDS, function () use ($slot): void {
                    // Checked under the same lock as reserve(), so the window cannot change between the check and the write.
                    $now = time();
                    $state = self::openWindow($slot->key, $now);

                    if ($state === null || $state['id'] !== $slot->window || $state['hits'] < 1) {
                        return;
                    }

                    $state['hits']--;
                    self::store()->put(self::counterName($slot->key), $state, max(1, $state['until'] - $now));
                });
        } catch (Throwable $e) {
            // Stay counted: the safe direction. Keep the reason for operators.
            report($e);
        }
    }

    /**
     * Seconds until the window that holds this key ends, or 0 when none is open.
     */
    public static function availableIn(string $key): int
    {
        $now = time();
        $state = self::openWindow($key, $now);

        return $state === null ? 0 : max(0, $state['until'] - $now);
    }

    /**
     * A plain read with no lock: true when the key's open window already holds
     * $maxAttempts, so the next attempt would exceed it. Login uses it to refuse
     * a locked email before the per-IP slot is taken (E01-REQ-39). A busy store
     * decides nothing and returns false, so the locked reserve() that follows
     * still has the final say.
     */
    public static function alreadyFull(string $key, int $maxAttempts): bool
    {
        try {
            $state = self::openWindow($key, time());
        } catch (Throwable $e) {
            if (! self::isBusy($e)) {
                throw $e;
            }

            // Decides nothing, but keeps the reason for operators, as release() does.
            report($e);

            return false;
        }

        return $state !== null && $state['hits'] >= $maxAttempts;
    }

    /**
     * The open window for a key at $now, or null when none is open.
     *
     * @return array{id: string, until: int, hits: int}|null
     */
    private static function openWindow(string $key, int $now): ?array
    {
        $state = self::store()->get(self::counterName($key));

        if (! is_array($state) || ! isset($state['id'], $state['until'], $state['hits']) || $state['until'] <= $now) {
            return null;
        }

        return ['id' => (string) $state['id'], 'until' => (int) $state['until'], 'hits' => (int) $state['hits']];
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

    /** The limiter may use its own cache store (cache.limiter). */
    private static function store(): Repository
    {
        return Cache::store(config('cache.limiter'));
    }

    private static function counterName(string $key): string
    {
        return 'throttle-window:'.sha1($key);
    }

    private static function lockName(string $key): string
    {
        return 'throttle-lock:'.sha1($key);
    }
}
