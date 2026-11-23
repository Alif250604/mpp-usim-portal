<?php

namespace App\Services;

use App\Jobs\SendNotificationEmail;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

/**
 * Custom in-app notifications for the blueprint `notifications` table
 * (notification_id CHAR(36), user_id, type, data JSON, read_at, created_at).
 *
 * - Call notify() inside the business transaction: a rollback removes it too.
 * - data holds minimal navigation metadata only (no complaint text, paths, secrets).
 * - The page that opens a notification must load the record's current status
 *   through its policy; the notification is not a source of truth.
 * - Each notification also gets an e-mail copy, queued after commit (queueEmail()).
 */
class NotificationService
{
    /** Allowlisted event codes. */
    public const TYPES = [
        'proposal_submitted',     // to administrators
        'proposal_resubmitted',   // to administrators
        'proposal_review_started', // to the submitting student
        'proposal_decided',       // to the submitting student
        'proposal_document_added', // to the submitting student (approval document attached later)
        'letterhead_requested',   // to administrators
        'letterhead_processed',   // to the requesting student
        'e_aduan_submitted',      // to administrators
        'e_aduan_status_changed', // to the submitting student
        'volunteer_registered',   // to the registering student
        'volunteer_cancelled',    // to the student who cancelled
        'volunteer_program_updated', // to the students still registered (message, group link or poster changed)
        'account_verified',       // to the verified user
        'account_reactivated',    // to the user whose suspended account is active again
        'account_role_changed',   // to the user whose role changed
        // Receipts to the student who submitted (decision 30, 24 Nov 2026).
        'proposal_received',      // proposal submitted or resubmitted
        'letterhead_received',    // letterhead request submitted
        'e_aduan_received',       // E-Aduan report submitted
    ];

    private const ALLOWED_DATA_KEYS = ['event', 'entity_type', 'entity_id', 'submission_version', 'status'];

    public function notify(User|int $recipient, string $type, array $data): UserNotification
    {
        if (! in_array($type, self::TYPES, true)) {
            throw new InvalidArgumentException("Notification type [{$type}] is not allowlisted.");
        }

        $data = array_intersect_key(['event' => $type] + $data, array_flip(self::ALLOWED_DATA_KEYS));

        $notification = new UserNotification;
        $notification->forceFill([
            'notification_id' => (string) Str::uuid(),
            'user_id' => $recipient instanceof User ? $recipient->getKey() : $recipient,
            'type' => $type,
            'data' => $data,
            'created_at' => now(),
        ])->save();

        $this->queueEmail($notification->notification_id);

        return $notification;
    }

    /**
     * E-mail copy (thesis: SMTP mail service for e-mail notifications), queued only AFTER the
     * business transaction commits: a rolled-back action sends nothing. A mail or queue failure
     * is logged and never undoes or breaks the action that was already saved.
     */
    private function queueEmail(string $notificationId): void
    {
        if (! config('portal.email_notifications')) {
            return;
        }

        DB::afterCommit(function () use ($notificationId) {
            try {
                SendNotificationEmail::dispatch($notificationId);
            } catch (Throwable $e) {
                Log::error('Notification e-mail could not be sent or queued.', [
                    'notification_id' => $notificationId,
                    'error' => $e->getMessage(),
                ]);
            }
        });
    }

    /** One row per active MPP administrator. */
    public function notifyActiveAdmins(string $type, array $data): void
    {
        User::query()
            ->where('role', User::ROLE_ADMIN)
            ->where('status', User::STATUS_ACTIVE)
            ->pluck('user_id')
            ->each(fn (int $adminId) => $this->notify($adminId, $type, $data));
    }

    /** Read/unread changes are recipient-only. Returns false if not the recipient. */
    public function markRead(User $user, string $notificationId): bool
    {
        return DB::table('notifications')
            ->where('notification_id', $notificationId)
            ->where('user_id', $user->getKey())
            ->whereNull('read_at')
            ->update(['read_at' => now()]) === 1;
    }

    public function unreadCount(User $user): int
    {
        return UserNotification::where('user_id', $user->getKey())->whereNull('read_at')->count();
    }
}
