<?php

namespace App\Domain\Tenant\Support;

use Illuminate\Contracts\Session\Session;
use Illuminate\Http\Request;

/**
 * Reads the verified active workspace switch epoch of the current request's
 * session. CLI / queue contexts without a session fall back to epoch 0.
 *
 * The epoch is monotonic (ADR-0002, E01-REQ-34): fail-closed recovery keeps
 * it, and every new binding advances it. A malformed stored value is never
 * treated as a reset point.
 */
final class WorkspaceSession
{
    public static function epoch(): int
    {
        if (! app()->bound('request')) {
            return 0;
        }

        $request = request();

        if (! $request instanceof Request || ! $request->hasSession()) {
            return 0;
        }

        $epoch = $request->session()->get('tenant_switch_epoch', 0);

        return is_int($epoch) && $epoch >= 0 ? $epoch : 0;
    }

    /**
     * True when a stored epoch exists but is not a non-negative integer.
     * Callers must fail closed instead of binding or resetting the session.
     */
    public static function isMalformed(Session $session): bool
    {
        // exists(), not has(): a stored null is a malformed value, not an absent one.
        if (! $session->exists('tenant_switch_epoch')) {
            return false;
        }

        $epoch = $session->get('tenant_switch_epoch');

        return ! is_int($epoch) || $epoch < 0;
    }

    /**
     * The epoch to bind next: one above the stored value, or 0 when the
     * session has never bound a workspace. Callers check isMalformed() first.
     */
    public static function nextEpoch(Session $session): int
    {
        $epoch = $session->get('tenant_switch_epoch');

        return is_int($epoch) && $epoch >= 0 ? $epoch + 1 : 0;
    }
}
