<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Browser security headers on every response (thesis 3.5.2 / 4.2.2 hardening before the Nikto scan).
 *
 * The CSP matches how the portal is built: every script and stylesheet is served from the portal
 * itself (public/vendor, public/js, public/css), and no view has inline script or inline style
 * (layout helpers live in public/css/app.css). Neither scripts nor styles allow 'unsafe-inline'.
 */
class SecurityHeaders
{
    public const CONTENT_SECURITY_POLICY = "default-src 'self'; "
        ."script-src 'self'; "
        ."style-src 'self'; "
        ."img-src 'self' data:; "
        ."font-src 'self'; "
        ."connect-src 'self'; "
        ."object-src 'none'; "
        ."base-uri 'self'; "
        ."form-action 'self'; "
        ."frame-ancestors 'none'";

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $headers = $response->headers;

        // Development only: Laravel's debug error page is built from inline script and style.
        // With APP_DEBUG=false (any test or live server) every response gets the policy.
        $isDebugErrorPage = config('app.debug') && $response->getStatusCode() >= 500;
        if (! $isDebugErrorPage) {
            $headers->set('Content-Security-Policy', self::CONTENT_SECURITY_POLICY);
        }
        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('X-Frame-Options', 'DENY');
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=()');
        $headers->set('Cross-Origin-Opener-Policy', 'same-origin');

        // HSTS only means something over HTTPS; sending it on plain HTTP is ignored by browsers.
        if ($request->isSecure()) {
            $headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        // Do not advertise the PHP version.
        $headers->remove('X-Powered-By');
        if (! headers_sent()) {
            header_remove('X-Powered-By');
        }

        return $response;
    }
}
