<?php

namespace App\Jobs;

use App\Mail\SignInAlertMail;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;

/**
 * Sign-in confirmation e-mail (decided by the researcher, 18 Nov 2026): sent after every
 * successful sign-in, so the account holder notices a sign-in that was not theirs.
 * Not an in-app notification, so the notification list is not filled with sign-ins.
 */
class SendSignInAlert implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    /** @var list<int> seconds */
    public array $backoff = [60, 300];

    public function __construct(
        public readonly int $userId,
        public readonly string $signedInAt,
        public readonly string $ipAddress,
        public readonly string $device,
    ) {
    }

    public function handle(): void
    {
        $user = User::find($this->userId);

        // Same rule as notification e-mails: active accounts with a real address only.
        if ($user === null || ! SendNotificationEmail::mayReceive($user)) {
            return;
        }

        Mail::to($user->email, $user->fullName())->send(new SignInAlertMail(
            $user,
            Carbon::parse($this->signedInAt)->setTimezone(config('app.display_timezone')),
            $this->ipAddress,
            $this->device,
        ));
    }
}
