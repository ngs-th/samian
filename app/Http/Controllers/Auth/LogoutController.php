<?php

namespace App\Http\Controllers\Auth;

use App\Support\Session\StoreOutcome;
use App\Support\StoreBusy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Throwable;

final class LogoutController
{
    public function __invoke(Request $request): RedirectResponse
    {
        // The stored session goes first. If the store refuses, nothing has changed and the user is still
        // signed in, which the 503 says (E01-REQ-50).
        $request->session()->invalidate();
        $request->attributes->set(StoreOutcome::SIGNED_OUT, true);

        try {
            Auth::logout();
        } catch (Throwable $e) {
            if (! StoreBusy::isBusy($e)) {
                throw $e;
            }

            // Only the remember token was left to change, and this application never issues a remember
            // cookie. The session is already gone, so the logout stands.
            report($e);
        }

        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
