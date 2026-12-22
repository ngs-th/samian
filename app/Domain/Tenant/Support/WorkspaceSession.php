<?php

namespace App\Domain\Tenant\Support;

use Illuminate\Http\Request;

/**
 * Reads the verified active workspace switch epoch of the current request's
 * session. CLI / queue contexts without a session fall back to epoch 0.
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
}
