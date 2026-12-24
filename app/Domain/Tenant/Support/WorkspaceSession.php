<?php

namespace App\Domain\Tenant\Support;

use Illuminate\Contracts\Session\Session;
use Illuminate\Http\Request;

/**
 * Reads the verified active workspace switch epoch of the current request's
 * session. Without a request (CLI / queue) epoch() returns 0, and LedgerContext
 * can override it. A request whose session holds no valid epoch returns -1,
 * which no binding ever carries, so it can never match a stale tab.
 *
 * The epoch is monotonic (ADR-0002, E01-REQ-34): fail-closed recovery keeps
 * it, and every new binding advances it. A fresh session starts from the
 * current time in milliseconds, never from 0, so a tab from an earlier session
 * cannot match it. A malformed stored value is never treated as a reset point.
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

        $epoch = $request->session()->get('tenant_switch_epoch');

        return is_int($epoch) && $epoch >= 0 ? $epoch : -1;
    }

    /**
     * True when a stored epoch is not a non-negative integer, or when a
     * workspace is bound without any epoch. Callers must fail closed instead
     * of binding or resetting the session.
     */
    public static function isMalformed(Session $session): bool
    {
        // exists(), not has(): a stored null is a malformed value, not an absent one.
        if (! $session->exists('tenant_switch_epoch')) {
            // A binding always carries its epoch, so a binding without one is damaged.
            return $session->exists('tenant_id') || $session->exists('tenant_owner_id');
        }

        $epoch = $session->get('tenant_switch_epoch');

        return ! is_int($epoch) || $epoch < 0;
    }

    /**
     * The epoch for the next binding: one above a valid stored value. A session
     * with no valid epoch starts from the current time in milliseconds, so a
     * tab from an earlier session cannot match it (E01-REQ-34). This is the
     * only place that issues an epoch, and every binding path calls it.
     * Callers check isMalformed() first.
     */
    public static function nextEpoch(Session $session): int
    {
        $epoch = $session->get('tenant_switch_epoch');

        return is_int($epoch) && $epoch >= 0 ? $epoch + 1 : (int) floor(microtime(true) * 1000);
    }
}
