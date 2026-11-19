<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A student with no faculty or phone number recorded (accounts made before 19 Nov 2026) must choose one
 * before using the portal (decided by the researcher, 19 Nov 2026). Account settings,
 * where the faculty is chosen, and signing out stay available.
 */
class EnsureStudentProfileIsComplete
{
    private const ALLOWED_ROUTES = ['logout', 'verification.*', 'account.*'];

    public function handle(Request $request, Closure $next): Response
    {
        /** @var User|null $user */
        $user = $request->user();

        if ($user && $user->profileIncomplete() && ! $request->routeIs(...self::ALLOWED_ROUTES)) {
            if ($request->expectsJson()) {
                abort(403, 'Complete your profile first.');
            }

            return redirect()->route('account.settings')
                ->with('warning', 'Please complete your profile (faculty and phone number) to continue using the portal.');
        }

        return $next($request);
    }
}
