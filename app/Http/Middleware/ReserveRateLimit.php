<?php

namespace App\Http\Middleware;

use App\Support\ThrottleReservation;
use Closure;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\RateLimiter;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Counts each request before the route runs (E01-REQ-35). The stock throttle
 * middleware checks the counter and then hits it, so parallel requests can all
 * pass. This middleware takes the slot first. A refused request raises the same
 * 429 exception the stock middleware raises, so the 429 page is unchanged.
 */
final class ReserveRateLimit
{
    public function handle(Request $request, Closure $next, string $name): Response
    {
        $limiter = RateLimiter::limiter($name);

        if ($limiter === null) {
            throw new RuntimeException("Rate limiter [{$name}] is not defined.");
        }

        foreach (Arr::wrap($limiter($request)) as $limit) {
            $slot = ThrottleReservation::reserve($limit->key, $limit->decaySeconds);

            if ($slot->exceeds($limit->maxAttempts)) {
                throw new ThrottleRequestsException('Too Many Attempts.', null, [
                    'Retry-After' => self::retryAfter($limit->key),
                ]);
            }
        }

        return $next($request);
    }

    /**
     * Seconds until the limit resets. A busy store cannot answer that read, so
     * the refusal still goes out as a 429 with a one-second wait, never a 500.
     */
    private static function retryAfter(string $key): int
    {
        try {
            return max(1, ThrottleReservation::availableIn($key));
        } catch (Throwable) {
            return 1;
        }
    }
}
