<?php

namespace App\Support;

/**
 * One attempt's hold on a throttle counter, as returned by
 * ThrottleReservation::reserve(). It keeps the window the slot was taken in, so
 * release() can give the slot back only to that window (E01-REQ-35).
 */
final readonly class ThrottleSlot
{
    public function __construct(
        public string $key,
        public int $hits,
        public ?string $window,
    ) {}

    /** A slot that was not taken because the store was busy, so the caller refuses. */
    public static function refused(string $key): self
    {
        return new self($key, PHP_INT_MAX, null);
    }

    /** True when the counter, with this slot included, is over the limit. */
    public function exceeds(int $maxAttempts): bool
    {
        return $this->hits > $maxAttempts;
    }

    /** True when the slot's window is known, so the slot can be given back. */
    public function taken(): bool
    {
        return $this->window !== null;
    }
}
