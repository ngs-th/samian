<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class NoStoreWriteOutcome
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        if ($request->is('write-requests/*')) {
            $response->headers->set('Cache-Control', 'no-store');
        }

        return $response;
    }
}
