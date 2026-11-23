<?php

namespace App\Jobs;

use App\Mail\BroadcastMail;
use App\Models\EmailBroadcast;
use App\Models\EmailBroadcastRecipient;
use App\Models\User;
use App\Services\BroadcastService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * One announcement or volunteer-program e-mail to one student (decision 30, 24 Nov 2026).
 * Everything is loaded again when the job runs: a student who turned the e-mails off, closed
 * their account or was suspended in the meantime is skipped, and so is an item that was
 * withdrawn (unpublished, expired, closed) after the send started.
 */
class SendBroadcastEmail implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    /** @var list<int> seconds */
    public array $backoff = [60, 300];

    public function __construct(public readonly int $recipientId)
    {
    }

    public function handle(): void
    {
        $recipient = EmailBroadcastRecipient::find($this->recipientId);
        if ($recipient === null || $recipient->status !== EmailBroadcastRecipient::STATUS_QUEUED) {
            return;
        }

        $broadcast = EmailBroadcast::find($recipient->broadcast_id);
        $student = User::find($recipient->user_id);
        $item = $broadcast?->item();

        if ($broadcast === null || $student === null || $student->role !== User::ROLE_STUDENT || ! $student->broadcast_emails
            || ! SendNotificationEmail::mayReceive($student) || ! EmailBroadcast::itemIsSendable($item)) {
            BroadcastService::recordResult($this->recipientId, EmailBroadcastRecipient::STATUS_SKIPPED);

            return;
        }

        Mail::to($student->email, $student->fullName())->send(new BroadcastMail($broadcast, $item, $student));
        BroadcastService::recordResult($this->recipientId, EmailBroadcastRecipient::STATUS_SENT);
    }

    /** All tries used up: record the failure so the send can finish and the MPP can see it. */
    public function failed(?Throwable $e): void
    {
        BroadcastService::recordResult($this->recipientId, EmailBroadcastRecipient::STATUS_FAILED);
    }
}
