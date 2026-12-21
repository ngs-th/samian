<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Defence in depth: state-changing requests that carry a browser Origin or
 * Referer must originate from this host (scheme + host + port). Missing
 * headers stay allowed so CLI/Livewire clients without Origin still hit
 * standard CSRF token verification.
 */
final class RejectCrossOriginWrites
{
    public function handle(Request $request, Closure $next): Response
    {
        if (in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true)) {
            return $next($request);
        }

        $origin = $request->headers->get('Origin');
        $source = $origin ?: $request->headers->get('Referer');

        if ($source !== null && $source !== '') {
            $host = parse_url($source, PHP_URL_HOST);
            $port = parse_url($source, PHP_URL_PORT);
            $scheme = parse_url($source, PHP_URL_SCHEME);

            $expectedHost = $request->getHost();
            $expectedScheme = $request->getScheme();
            $expectedPort = $request->getPort();

            $sourcePort = $port ?? ($scheme === 'https' ? 443 : 80);
            $targetPort = $expectedPort ?? ($expectedScheme === 'https' ? 443 : 80);

            $same = $host !== null
                && strcasecmp($host, $expectedHost) === 0
                && $sourcePort === $targetPort
                && ($scheme === null || $scheme === $expectedScheme);

            if (! $same) {
                abort(403, 'Origin ไม่ถูกต้อง');
            }
        }

        return $next($request);
    }
}
