<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Jobs\SendAccountEmail;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password as PasswordBroker;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;
use Throwable;

/**
 * Forgot password (decided by the researcher, 18 Nov 2026).
 *
 * - The page always gives the same answer, so it never reveals whether an account exists.
 * - Links go only to active accounts, by e-mail, through the queue. Tokens are stored hashed
 *   (password_reset_tokens), work for auth.passwords.users.expire minutes and only once.
 * - The link carries only the token: the person types their matric number or e-mail again on
 *   the reset page, so no address appears in the URL.
 * - A successful reset ends every open session, confirms the e-mail address (the person proved
 *   they can read it) and sends a "password changed" e-mail.
 */
class PasswordResetController extends Controller
{
    /** Per identifier and IP, on top of the route throttle. */
    public const MAX_REQUESTS = 3;
    public const DECAY_SECONDS = 900;

    public const SENT_MESSAGE = 'If an active account matches, we have sent a password reset link to its USIM e-mail address. The link works for 60 minutes. Check your inbox and junk folder.';

    public function create(): View
    {
        return view('auth.forgot-password');
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate(['login' => ['required', 'string', 'max:254']], [], ['login' => 'matric number or email']);

        $identifier = trim((string) $request->input('login'));
        $key = 'password-reset|'.Str::lower($identifier).'|'.$request->ip();

        if (! RateLimiter::tooManyAttempts($key, self::MAX_REQUESTS)) {
            RateLimiter::hit($key, self::DECAY_SECONDS);
            $this->sendLink(User::findByLoginIdentifier($identifier));
        }

        return back()->with('status', self::SENT_MESSAGE);
    }

    private function sendLink(?User $user): void
    {
        if ($user === null || ! SendAccountEmail::mayReceive($user, SendAccountEmail::RESET)) {
            // About the same work as storing a hashed token, so timing does not reveal accounts.
            Hash::make(Str::random(40));

            return;
        }

        try {
            // The broker stores a hashed token and calls User::sendPasswordResetNotification().
            // Its own 60-second throttle returns RESET_THROTTLED; the answer shown stays the same.
            $result = PasswordBroker::broker()->sendResetLink(['email' => $user->email]);

            if ($result === PasswordBroker::RESET_LINK_SENT) {
                AuditLogger::log(null, 'password_reset_requested', $user, ['role' => $user->role]);
            }
        } catch (Throwable $e) {
            Log::error('Password reset e-mail could not be sent or queued.', [
                'user_id' => $user->getKey(),
                'error' => $e->getMessage(),
            ]);
        }
    }

    public function edit(string $token): View
    {
        return view('auth.reset-password', ['token' => $token]);
    }

    public function update(Request $request): RedirectResponse
    {
        $request->validate([
            'token' => ['required', 'string', 'max:255'],
            'login' => ['required', 'string', 'max:254'],
            'password' => ['required', 'confirmed', Password::min(8)->letters()->numbers()],
        ], [], ['login' => 'matric number or email']);

        $invalid = fn () => back()->withInput($request->only('login'))->withErrors([
            'login' => 'This reset link is not valid for that account, or it has expired or been used. Ask for a new link.',
        ]);

        $user = User::findByLoginIdentifier(trim((string) $request->input('login')));

        if ($user === null || ! SendAccountEmail::mayReceive($user, SendAccountEmail::RESET)) {
            return $invalid();
        }

        $result = PasswordBroker::broker()->reset([
            'email' => $user->email,
            'token' => (string) $request->input('token'),
            'password' => (string) $request->input('password'),
        ], function (User $user, string $password) {
            DB::transaction(function () use ($user, $password) {
                $user->password_hash = $password;
                // A reset also unlocks an account locked after 3 wrong passwords (20 Nov 2026).
                $user->forceFill(['remember_token' => Str::random(60), 'failed_login_attempts' => 0]);
                $firstVerification = ! $user->hasVerifiedEmail();
                if ($firstVerification) {
                    $user->markEmailVerified();
                }
                $user->save();

                // Sign out every device, including whoever may have taken over the account.
                DB::table('sessions')->where('user_id', $user->getKey())->delete();

                AuditLogger::log($user, 'password_reset', $user, array_filter([
                    'role' => $user->role,
                    'via' => $firstVerification ? 'reset_link_verified_email' : null,
                ]));
            });

            try {
                SendAccountEmail::dispatch($user->getKey(), SendAccountEmail::PASSWORD_CHANGED);
            } catch (Throwable $e) {
                Log::error('Password-changed e-mail could not be sent or queued.', [
                    'user_id' => $user->getKey(),
                    'error' => $e->getMessage(),
                ]);
            }
        });

        if ($result !== PasswordBroker::PASSWORD_RESET) {
            return $invalid();
        }

        // A fresh password clears earlier failed sign-in attempts for this identifier.
        RateLimiter::clear(Str::lower(trim((string) $request->input('login'))).'|'.$request->ip());

        return redirect()->route('login')->with('status', 'Your password was changed. Sign in with your new password.');
    }
}
