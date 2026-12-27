<?php

namespace App\Support\Session;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Renders a refused request as the 503 page that states its outcome (E01-REQ-40).
 *
 * The route pipeline turns an exception into a response before the session
 * middleware sees it. The REFUSED mark tells that middleware not to save the
 * session of a refused request.
 */
final class StoreRefusal
{
    public static function respond(Request $request, StoreOutcome $outcome, ?Throwable $cause = null): Response
    {
        $request->attributes->set(StoreOutcome::REFUSED, true);

        // A refused logout left the stored session as it was, at whatever step it stopped (E01-REQ-50).
        if ($request->routeIs('logout') && $request->attributes->get(StoreOutcome::SIGNED_OUT) !== true) {
            $outcome = StoreOutcome::StillSignedIn;
        }

        // Only the class is logged. The cause's message can carry SQL with session values.
        Log::warning('store refused a request', [
            'outcome' => $outcome->value,
            'cause' => $cause === null ? null : $cause::class,
        ]);

        $data = ['message' => $outcome->message(), 'outcome' => $outcome->value];

        if ($request->expectsJson()) {
            return response()->json($data, 503)->header('Retry-After', 1);
        }

        // The page reads no store and no session, like the 429 page. Retry-After tells the browser when to try again.
        return response()->view('errors.store-busy', $data, 503)->header('Retry-After', 1);
    }
}
