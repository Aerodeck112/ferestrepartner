<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * One address per page, as on the WordPress site: http → https, www.ferestrepartner.ro → ferestrepartner.ro, and any other
 * domain parked on the same hosting (ferestrepartner.eu, www.ferestrepartner.eu ...) → ferestrepartner.ro, all with a 301,
 * so that Google sees one site and no page links to a second domain. Subdomains of the site (a staging copy) are left alone.
 * Only in production and only towards the host/scheme of APP_URL; switch off with FP_CANONICAL_REDIRECT=false
 * (e.g. behind a proxy that terminates HTTPS without forwarding X-Forwarded-Proto).
 */
class CanonicalHost
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('fp.canonical_redirect') || ! app()->environment('production') || ! in_array($request->method(), ['GET', 'HEAD'], true)) {
            return $next($request);
        }
        $app = parse_url((string) config('app.url'));
        $host = strtolower($app['host'] ?? '');
        $scheme = $app['scheme'] ?? 'https';
        if ($host === '') {
            return $next($request);
        }
        $reqHost = strtolower($request->getHost());
        $ownSub = str_ends_with($reqHost, '.'.$host) && $reqHost !== 'www.'.$host;  // nou.ferestrepartner.ro: a staging copy
        $wrongHost = $reqHost !== $host && ! $ownSub;      // www twin, or another domain pointing at the same site
        $wrongScheme = $scheme === 'https' && ! $request->secure() && ($reqHost === $host || $wrongHost);
        if ($wrongHost || $wrongScheme) {
            return redirect()->away($scheme.'://'.$host.(isset($app['port']) ? ':'.$app['port'] : '').$request->getRequestUri(), 301);
        }

        return $next($request);
    }
}
