<?php

namespace App\Http\Middleware;

use App\Support\Tracking;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/** Security headers + nonce-based Content Security Policy for the public site. */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $public = ! $request->is('admin*', 'livewire*', 'install*', 'filament/*');
        if ($public) {
            Vite::useCspNonce();
        }
        $response = $next($request);
        $h = $response->headers;
        $h->set('X-Content-Type-Options', 'nosniff');
        $h->set('X-Frame-Options', 'SAMEORIGIN');
        $h->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $h->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=()');
        $h->set('Cross-Origin-Opener-Policy', 'same-origin');
        if ($request->isSecure()) {
            $h->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }
        if ($public && ! $h->has('Content-Security-Policy')) {
            $nonce = Vite::cspNonce();
            $extra = Tracking::cspSources(); // empty unless a measurement tool is configured
            $src = fn (string $d, string $base) => trim($base.' '.implode(' ', $extra[$d] ?? []));
            $h->set('Content-Security-Policy', implode('; ', [
                "default-src 'self'",
                $src('script-src', "script-src 'self' 'nonce-{$nonce}'"),
                "style-src 'self' 'nonce-{$nonce}'",
                $src('img-src', "img-src 'self' data:".($request->is('tableta', 'tableta/*') ? ' blob:' : '')), // the tablet draws PDF pages itself
                "font-src 'self'",
                $src('connect-src', "connect-src 'self'"),
                $src('frame-src', 'frame-src https://maps.google.com https://www.google.com https://www.youtube-nocookie.com'), // map + videos, only after a click
                "frame-ancestors 'self'",
                "base-uri 'self'",
                "form-action 'self'",
                "object-src 'none'",
            ]));
        }

        return $response;
    }
}
