<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Jobs\SendAccountEmail;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Throwable;

/**
 * Required e-mail verification at registration (decided by the researcher, 18 Nov 2026).
 *
 * A new student is signed in but sees only the "Check your e-mail" page until they open the
 * link; a new MPP Administrator request cannot be approved by the System Owner until then.
 * The link is signed, expires after 24 hours and is tied to the address it was sent to.
 * It works whether or not the person is signed in on that device.
 */
class EmailVerificationController extends Controller
{
    public const RESENT_MESSAGE = 'If an account with that address is waiting for e-mail confirmation, we have sent a new link. Check your inbox and junk folder.';

    /** Signed-in student who has not confirmed yet. */
    public function notice(Request $request): View|RedirectResponse
    {
        $user = $request->user();

        if ($user->hasVerifiedEmail()) {
            return redirect()->route('home');
        }

        return view('auth.verify-email', ['email' => $user->email]);
    }

    /** Signed-out form (for example an administrator request, which cannot sign in yet). */
    public function resendForm(): View
    {
        return view('auth.resend-verification');
    }

    public function resend(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user === null) {
            $request->validate(['login' => ['required', 'string', 'max:254']], [], ['login' => 'matric number or email']);
            $user = User::findByLoginIdentifier((string) $request->input('login'));
        }

        if ($user !== null && SendAccountEmail::mayReceive($user, SendAccountEmail::VERIFY)) {
            self::queue($user, 'resend');
        }

        return back()->with('status', $request->user()
            ? 'We have sent a new confirmation link to '.$request->user()->email.'.'
            : self::RESENT_MESSAGE);
    }

    public function verify(Request $request, User $user, string $hash): RedirectResponse
    {
        if (! $request->hasValidSignature()) {
            return $this->failed($request, 'This confirmation link has expired or is not complete. Ask for a new one below.');
        }
        if (! hash_equals(sha1($user->email), $hash) || $user->identifiersReleased()) {
            return $this->failed($request, 'This confirmation link is no longer valid for this account. Ask for a new one below.');
        }

        DB::transaction(function () use ($user) {
            $locked = User::whereKey($user->getKey())->lockForUpdate()->firstOrFail();

            if (! $locked->hasVerifiedEmail()) {
                $locked->markEmailVerified();
                $locked->save();
                AuditLogger::log($locked, 'email_verified', $locked, ['role' => $locked->role]);
            }
        });

        $user->refresh();

        if ($request->user()?->is($user)) {
            return redirect()->route('home')->with('success', 'Thank you. Your e-mail address is confirmed and you can now use the portal.');
        }

        $message = match (true) {
            $user->status === User::STATUS_PENDING => 'Your e-mail address is confirmed. Your MPP Administrator request is now waiting for the System Owner. You can sign in once it is approved.',
            $user->isActive() => 'Your e-mail address is confirmed. You can now sign in.',
            default => 'Your e-mail address is confirmed.',
        };

        // Signed in as someone else on this device: keep their session, just report it.
        if ($request->user()) {
            return redirect()->route('home')->with('success', $message);
        }

        return redirect()->route('login')->with('status', $message);
    }

    /** Queue the confirmation e-mail after the surrounding transaction commits. */
    public static function queue(User $user, string $via): void
    {
        DB::afterCommit(function () use ($user, $via) {
            try {
                SendAccountEmail::dispatch($user->getKey(), SendAccountEmail::VERIFY);
                AuditLogger::log($user, 'email_verification_sent', $user, ['role' => $user->role, 'via' => $via]);
            } catch (Throwable $e) {
                Log::error('Verification e-mail could not be sent or queued.', [
                    'user_id' => $user->getKey(),
                    'error' => $e->getMessage(),
                ]);
            }
        });
    }

    private function failed(Request $request, string $message): RedirectResponse
    {
        return $request->user()
            ? redirect()->route('verification.notice')->withErrors(['link' => $message])
            : redirect()->route('verification.resend-form')->withErrors(['link' => $message]);
    }
}
