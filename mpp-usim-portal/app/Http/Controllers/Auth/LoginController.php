<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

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

        // Always run a hash check so response time does not reveal whether the account exists.
        $hash = $user?->password_hash ?? '$2y$12$'.str_repeat('a', 53);
        $passwordOk = Hash::check((string) $request->input('password'), $hash) && $user !== null;

        if (! $passwordOk) {
            RateLimiter::hit($throttleKey, self::DECAY_SECONDS);

            throw ValidationException::withMessages([
                'login' => 'Invalid credentials. Check your details and try again.',
            ]);
        }

        RateLimiter::clear($throttleKey);

        // Credentials are correct, but only active accounts may enter.
        if (! $user->isActive()) {
            return back()
                ->withInput($request->only('login'))
                ->with('account_status', $user->status);
        }

        Auth::login($user);
        $request->session()->regenerate();

        AuditLogger::log($user, 'login', $user);

        return redirect()->intended(route('home'));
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
