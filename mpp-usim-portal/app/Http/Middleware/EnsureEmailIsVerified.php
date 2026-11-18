<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A signed-in account that has not confirmed its e-mail address sees only the
 * "Check your e-mail" page (decided by the researcher, 18 Nov 2026). Signing out
 * and asking for a new link stay available.
 */
class EnsureEmailIsVerified
{
    /** Routes an unconfirmed account may still use. */
    private const ALLOWED_ROUTES = ['logout', 'verification.notice', 'verification.resend'];

    public function handle(Request $request, Closure $next): Response
    {
        /** @var User|null $user */
        $user = $request->user();

        if ($user && ! $user->hasVerifiedEmail() && ! $request->routeIs(...self::ALLOWED_ROUTES)) {
            if ($request->expectsJson()) {
                abort(403, 'Confirm your e-mail address first.');
            }

            return redirect()->route('verification.notice');
        }

        return $next($request);
    }
}
