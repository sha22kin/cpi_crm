<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/** Basic browser security headers for every page and API response. */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        // Inline scripts run only with this one-time value, so injected ones do not.
        $nonce = Str::random(32);
        app()->instance('csp.nonce', $nonce);

        $response = $next($request);
        $h = $response->headers;

        // (Laravel's own debug page needs inline scripts; it only exists with APP_DEBUG on.)
        if (! $h->has('Content-Security-Policy') && ! ($response->getStatusCode() >= 500 && config('app.debug'))) {
            $h->set('Content-Security-Policy', implode('; ', [
                "default-src 'self'",
                "script-src 'self' 'nonce-$nonce'",
                "style-src 'self' 'unsafe-inline'",
                "img-src 'self' data: blob:",
                "font-src 'self' data:",
                "connect-src 'self'",
                "object-src 'none'",
                "base-uri 'self'",
                "form-action 'self'",
                "frame-ancestors 'self'",
            ]));
        }

        header_remove('X-Powered-By');               // the PHP version is nobody's business
        $h->set('X-Frame-Options', 'SAMEORIGIN');
        $h->set('X-Content-Type-Options', 'nosniff');
        $h->set('Referrer-Policy', 'same-origin');
        $h->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=()');
        if ($request->isSecure() && app()->isProduction()) {
            $h->set('Strict-Transport-Security', 'max-age=31536000');
        }
        // Signed-in pages hold personal data: never keep them in shared caches.
        // (Student files carry a content hash in their address and may stay in the browser's own cache.)
        $signedIn = $request->user() || Auth::guard('student')->hasUser();
        if ($signedIn && ! str_contains((string) $h->get('Cache-Control'), 'immutable')) {
            $h->set('Cache-Control', 'no-store, private');
        }

        return $response;
    }
}
