<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Jobs\SendSignInAlert;
use App\Models\User;
use App\Services\AuditLogger;
use App\Support\DeviceSummary;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

class LoginController extends Controller
{
    public const MAX_ATTEMPTS = 5;
    public const DECAY_SECONDS = 60;

    /** AUTH-01 / AUTH-05 Sign in */
    public function create(): View
    {
        return view('auth.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'login' => ['required', 'string', 'max:254'],
            'password' => ['required', 'string'],
        ], [], ['login' => 'matric number or email']);

        $identifier = trim((string) $request->input('login'));
        $throttleKey = Str::lower($identifier).'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, self::MAX_ATTEMPTS)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            throw ValidationException::withMessages([
                'login' => "Too many sign-in attempts. Please wait {$seconds} seconds before trying again.",
            ]);
        }

        // One field accepts a normalised email OR a matric number (decision 16 Nov 2026,
        // database blueprint). Never matched by name. Admins without a matric use email.
        $user = str_contains($identifier, '@')
            ? User::query()->where('email', User::normaliseEmail($identifier))->first()
            : User::query()->where('matric_no', $identifier)->first();

        // An identifier with no account also shows "locked" after 3 wrong passwords, so the message
        // never tells a stranger whether a matric number or e-mail is registered (22 Nov 2026).
        // shortcut: the count for unknown identifiers is forgotten after 30 days; a real lock lasts until a reset.
        $unknownKey = 'unknown-login|'.Str::lower($identifier);
        $unknownLocked = fn () => $user === null && RateLimiter::attempts($unknownKey) >= User::MAX_FAILED_LOGINS;

        // Locked after 3 wrong passwords: refused even with the right one until the password is reset.
        if ($user?->isLockedOut() || $unknownLocked()) {
            RateLimiter::hit($throttleKey, self::DECAY_SECONDS);

            throw ValidationException::withMessages(['login' => User::LOCKED_MESSAGE]);
        }

        // Always run a hash check so response time does not reveal whether the account exists.
        $hash = $user?->password_hash ?? '$2y$12$'.str_repeat('a', 53);
        $passwordOk = Hash::check((string) $request->input('password'), $hash) && $user !== null;

        if (! $passwordOk) {
            RateLimiter::hit($throttleKey, self::DECAY_SECONDS);

            if ($user) {
                User::query()->whereKey($user->getKey())->increment('failed_login_attempts');
                if ($user->refresh()->isLockedOut()) {
                    AuditLogger::log(null, 'account_locked', $user);

                    throw ValidationException::withMessages(['login' => User::LOCKED_MESSAGE]);
                }
            } else {
                RateLimiter::hit($unknownKey, 30 * 24 * 3600);
                if ($unknownLocked()) {
                    throw ValidationException::withMessages(['login' => User::LOCKED_MESSAGE]);
                }
            }

            throw ValidationException::withMessages([
                'login' => 'Invalid credentials. Check your details and try again.',
            ]);
        }

        RateLimiter::clear($throttleKey);
        if ($user->failed_login_attempts > 0) {
            $user->forceFill(['failed_login_attempts' => 0])->save();
        }

        // Credentials are correct, but only active accounts may enter.
        if (! $user->isActive()) {
            return back()
                ->withInput($request->only('login'))
                ->with('account_status', $user->status);
        }

        Auth::login($user);
        $request->session()->regenerate();

        AuditLogger::log($user, 'login', $user);
        $this->queueSignInAlert($user, $request);

        // The remembered page may come from someone else who used this browser before
        // (found 17 Nov 2026: an Owner landed on an administrator page and saw "Access
        // denied"). Follow it only when this user's role may open it.
        $intended = $request->session()->pull('url.intended');

        return redirect()->to(
            is_string($intended) && $this->roleMayOpen($user, $intended) ? $intended : route('home')
        );
    }

    /** Sign-in confirmation e-mail. A mail or queue failure is logged and never blocks the sign-in. */
    private function queueSignInAlert(User $user, Request $request): void
    {
        if (! config('portal.sign_in_alerts')) {
            return;
        }

        try {
            SendSignInAlert::dispatch(
                $user->getKey(),
                now()->toIso8601String(),
                (string) $request->ip(),
                DeviceSummary::from($request->userAgent()),
            );
        } catch (Throwable $e) {
            Log::error('Sign-in e-mail could not be sent or queued.', [
                'user_id' => $user->getKey(),
                'error' => $e->getMessage(),
            ]);
        }
    }

    /** True when $url is a GET page in this portal whose role:… rules all allow $user. */
    private function roleMayOpen(User $user, string $url): bool
    {
        if (parse_url($url, PHP_URL_HOST) !== parse_url(url('/'), PHP_URL_HOST)) {
            return false;
        }

        try {
            $route = Route::getRoutes()->match(Request::create($url, 'GET'));
        } catch (\Throwable) {
            return false;
        }

        foreach ($route->gatherMiddleware() as $middleware) {
            if (is_string($middleware) && str_starts_with($middleware, 'role:')
                && ! $user->hasRole(...explode(',', substr($middleware, 5)))) {
                return false;
            }
        }

        return true;
    }

    public function destroy(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user) {
            AuditLogger::log($user, 'logout', $user);
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('status', 'You have signed out.');
    }
}
