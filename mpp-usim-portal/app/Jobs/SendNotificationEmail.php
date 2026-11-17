<?php

namespace App\Jobs;

use App\Mail\NotificationMail;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Mail;

/**
 * E-mail copy of one in-app notification (thesis: SMTP mail service for e-mail notifications).
 *
 * Carries only the notification ID. The notification and recipient are loaded again when the
 * job runs, so an account suspended or released in the meantime gets no e-mail.
 */
class SendNotificationEmail implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    /** A mail server that is briefly unavailable gets two more tries. */
    public int $tries = 3;

    /** @var list<int> seconds */
    public array $backoff = [60, 300];

    public function __construct(public readonly string $notificationId)
    {
    }

    public function handle(): void
    {
        $notification = UserNotification::find($this->notificationId);
        $recipient = $notification ? User::find($notification->user_id) : null;

        if ($recipient === null || ! self::mayReceive($recipient)) {
            return;
        }

        Mail::to($recipient->email, $recipient->fullName())->send(new NotificationMail($notification, $recipient));
    }

    /** Active accounts with a real address only (released placeholders end in .invalid). */
    public static function mayReceive(User $user): bool
    {
        return $user->isActive()
            && ! $user->identifiersReleased()
            && filter_var($user->email, FILTER_VALIDATE_EMAIL) !== false;
    }
}
