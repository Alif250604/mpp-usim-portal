<?php

namespace App\Jobs;

use App\Mail\AccountMail;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use InvalidArgumentException;

/**
 * Account e-mails (decided by the researcher, 18 Nov 2026): the e-mail verification link,
 * the password reset link and the "your password was changed" notice.
 *
 * The account is loaded again when the job runs, so an account suspended, released or already
 * verified in the meantime gets nothing. The reset token travels only in this job and the
 * e-mail; the database keeps a hash of it (password_reset_tokens).
 */
class SendAccountEmail implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public const VERIFY = 'verify';
    public const RESET = 'reset';
    public const PASSWORD_CHANGED = 'password_changed';

    /** Minutes the verification link works (the reset link uses auth.passwords.users.expire). */
    public const VERIFY_MINUTES = 1440;

    public int $tries = 3;

    /** @var list<int> seconds */
    public array $backoff = [60, 300];

    public function __construct(
        public readonly int $userId,
        public readonly string $kind,
        public readonly ?string $token = null,
    ) {
        if (! in_array($kind, [self::VERIFY, self::RESET, self::PASSWORD_CHANGED], true)) {
            throw new InvalidArgumentException("Unknown account e-mail [{$kind}].");
        }
    }

    public function handle(): void
    {
        $user = User::find($this->userId);

        if ($user === null || ! self::mayReceive($user, $this->kind)) {
            return;
        }

        Mail::to($user->email, $user->fullName())->send($this->mail($user));
    }

    /**
     * Verification: active students and pending administrator requests that have not verified.
     * Reset and password-changed: active accounts only (same rule as notification e-mails).
     */
    public static function mayReceive(User $user, string $kind): bool
    {
        if ($kind !== self::VERIFY) {
            return SendNotificationEmail::mayReceive($user);
        }

        return ! $user->hasVerifiedEmail()
            && in_array($user->status, [User::STATUS_ACTIVE, User::STATUS_PENDING], true)
            && ! $user->identifiersReleased()
            && filter_var($user->email, FILTER_VALIDATE_EMAIL) !== false;
    }

    /** The signed link that confirms this address (tied to the current e-mail by its hash). */
    public static function verificationUrl(User $user): string
    {
        return URL::temporarySignedRoute('verification.verify', now()->addMinutes(self::VERIFY_MINUTES), [
            'user' => $user->getKey(),
            'hash' => sha1($user->email),
        ]);
    }

    private function mail(User $user): AccountMail
    {
        return match ($this->kind) {
            self::VERIFY => new AccountMail(
                $user,
                subjectLine: 'MPP USIM Portal: confirm your e-mail address',
                heading: 'Confirm your e-mail address',
                lines: [
                    'Thank you for registering with the MPP USIM Portal. Please confirm that this e-mail address is yours.',
                    $user->role === User::ROLE_ADMIN
                        ? 'After you confirm, your MPP Administrator request goes to the System Owner for approval.'
                        : 'After you confirm, you can use every part of the portal.',
                ],
                buttonLabel: 'Confirm my e-mail',
                url: self::verificationUrl($user),
                note: 'This link works for 24 hours. If you did not register, you can ignore this e-mail.',
            ),
            self::RESET => new AccountMail(
                $user,
                subjectLine: 'MPP USIM Portal: reset your password',
                heading: 'Reset your password',
                lines: ['Someone asked to reset the password for your MPP USIM Portal account. Use the button below to choose a new password.'],
                buttonLabel: 'Choose a new password',
                url: route('password.reset', ['token' => $this->token]),
                note: 'This link works for '.config('auth.passwords.users.expire').' minutes and only once. If you did not ask for this, ignore this e-mail: your password stays the same.',
            ),
            self::PASSWORD_CHANGED => new AccountMail(
                $user,
                subjectLine: 'MPP USIM Portal: your password was changed',
                heading: 'Your password was changed',
                lines: [
                    'The password for your MPP USIM Portal account was just changed, and every device that was signed in has been signed out.',
                    'If you did this, you do not need to do anything.',
                ],
                buttonLabel: 'Sign in',
                url: route('login'),
                note: 'If you did not change it, use "Forgot password?" on the sign-in page straight away and tell the MPP.',
            ),
        };
    }
}
