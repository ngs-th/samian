<?php

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;

final class VerifyWriteToken extends PreventRequestForgery
{
    protected function hasValidOrigin($request): bool
    {
        // Laravel 13 otherwise accepts same-origin fetches without a session token.
        return ! $request->routeIs('write-requests.*') && parent::hasValidOrigin($request);
    }
}
