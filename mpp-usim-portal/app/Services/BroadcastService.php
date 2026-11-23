<?php

namespace App\Services;

use App\Exceptions\Domain\InvalidTransitionException;
use App\Exceptions\Domain\StaleRecordException;
use App\Jobs\SendBroadcastEmail;
use App\Models\EmailBroadcast;
use App\Models\EmailBroadcastRecipient;
use App\Models\User;
use App\Services\Concerns\ChecksActor;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * E-mails the MPP sends to students about an announcement or a volunteer program (decision 30,
 * 24 Nov 2026).
 *
 * - An MPP administrator schedules a send for now or a later time, and may change the time or
 *   cancel it until it starts. Only a published, current announcement or an open volunteer
 *   program can be sent; this is checked again when sending starts.
 * - processDue() runs every minute from the scheduler (portal:send-broadcasts). It starts due
 *   sends (the recipients are the students who qualify at that moment), hands at most the daily
 *   cap of e-mails to the queue per Malaysia day, and marks finished sends as sent.
 * - Every administrator action and every start and finish is audited.
 */
class BroadcastService
{
    use ChecksActor;

    public function schedule(User $admin, string $entityType, int $entityId, ?CarbonInterface $at = null): EmailBroadcast
    {
        return DB::transaction(function () use ($admin, $entityType, $entityId, $at) {
            $admin = $this->requireActive($admin, User::ROLE_ADMIN);
            $item = EmailBroadcast::findItem($entityType, $entityId);

            if (! EmailBroadcast::itemIsSendable($item)) {
                throw new InvalidTransitionException($entityType === 'announcement'
                    ? 'Only a published announcement that has not expired can be e-mailed.'
                    : 'Only an open volunteer program whose registration deadline has not passed can be e-mailed.');
            }

            $active = EmailBroadcast::query()->where('entity_type', $entityType)->where('entity_id', $entityId)
                ->whereIn('status', [EmailBroadcast::STATUS_SCHEDULED, EmailBroadcast::STATUS_SENDING])->lockForUpdate()->exists();
            if ($active) {
                throw new InvalidTransitionException('An e-mail about this item is already scheduled or being sent. Change or cancel that one instead.');
            }

            $broadcast = new EmailBroadcast;
            $broadcast->forceFill([
                'entity_type' => $entityType,
                'entity_id' => $entityId,
                'status' => EmailBroadcast::STATUS_SCHEDULED,
                'scheduled_at' => $this->notInPast($at),
                'created_by' => $admin->getKey(),
            ])->save();

            AuditLogger::log($admin, 'email_broadcast_scheduled', $broadcast, [
                'entity_type' => $entityType, 'entity_id' => $entityId, 'scheduled_at' => $broadcast->scheduled_at->toIso8601String(),
            ]);

            return $broadcast;
        });
    }

    public function reschedule(User $admin, int $broadcastId, ?CarbonInterface $at): EmailBroadcast
    {
        return DB::transaction(function () use ($admin, $broadcastId, $at) {
            $admin = $this->requireActive($admin, User::ROLE_ADMIN);
            $broadcast = EmailBroadcast::query()->whereKey($broadcastId)->lockForUpdate()->firstOrFail();
            if ($broadcast->status !== EmailBroadcast::STATUS_SCHEDULED) {
                throw new StaleRecordException;
            }

            $broadcast->forceFill(['scheduled_at' => $this->notInPast($at)])->save();
            AuditLogger::log($admin, 'email_broadcast_rescheduled', $broadcast, ['scheduled_at' => $broadcast->scheduled_at->toIso8601String()]);

            return $broadcast;
        });
    }

    public function cancel(User $admin, int $broadcastId): EmailBroadcast
    {
        return DB::transaction(function () use ($admin, $broadcastId) {
            $admin = $this->requireActive($admin, User::ROLE_ADMIN);
            $broadcast = EmailBroadcast::query()->whereKey($broadcastId)->lockForUpdate()->firstOrFail();
            if ($broadcast->status !== EmailBroadcast::STATUS_SCHEDULED) {
                throw new StaleRecordException;
            }

            $broadcast->forceFill([
                'status' => EmailBroadcast::STATUS_CANCELLED, 'cancelled_at' => now(),
                'cancelled_by' => $admin->getKey(), 'cancel_reason' => 'by_admin',
            ])->save();
            AuditLogger::log($admin, 'email_broadcast_cancelled', $broadcast, ['from_status' => EmailBroadcast::STATUS_SCHEDULED, 'to_status' => EmailBroadcast::STATUS_CANCELLED]);

            return $broadcast;
        });
    }

    /** Students who receive MPP e-mails right now (same rule when a send starts). */
    public static function eligibleStudents(): \Illuminate\Database\Eloquent\Builder
    {
        return User::query()
            ->where('role', User::ROLE_STUDENT)
            ->where('status', User::STATUS_ACTIVE)
            ->whereNotNull('email_verified_at')
            ->whereNull('closed_at')
            ->where('broadcast_emails', true);
    }

    /** E-mails handed to the queue since the start of today, Malaysia time. */
    public static function queuedToday(): int
    {
        $dayStart = now()->setTimezone(config('app.display_timezone'))->startOfDay()->utc();

        return EmailBroadcastRecipient::query()->whereNotNull('queued_at')->where('queued_at', '>=', $dayStart)->count();
    }

    /** @return array{started:int, cancelled:int, queued:int, finished:int} */
    public function processDue(): array
    {
        $summary = ['started' => 0, 'cancelled' => 0, 'queued' => 0, 'finished' => 0];

        // 1. Start sends whose time has come.
        $dueIds = EmailBroadcast::query()->where('status', EmailBroadcast::STATUS_SCHEDULED)
            ->where('scheduled_at', '<=', now())->orderBy('scheduled_at')->pluck('broadcast_id');
        foreach ($dueIds as $id) {
            $result = $this->start((int) $id);
            if ($result !== null) {
                $summary[$result]++;
            }
        }

        // 2. Hand e-mails to the queue, within today's cap.
        $room = max(0, (int) config('portal.broadcast.daily_cap', 400) - self::queuedToday());
        if ($room > 0) {
            $queuedIds = DB::transaction(function () use ($room) {
                $ids = EmailBroadcastRecipient::query()
                    ->join('email_broadcasts', 'email_broadcasts.broadcast_id', '=', 'email_broadcast_recipients.broadcast_id')
                    ->where('email_broadcasts.status', EmailBroadcast::STATUS_SENDING)
                    ->where('email_broadcast_recipients.status', EmailBroadcastRecipient::STATUS_PENDING)
                    ->orderBy('email_broadcasts.scheduled_at')->orderBy('email_broadcast_recipients.recipient_id')
                    ->limit($room)->lockForUpdate()
                    ->pluck('email_broadcast_recipients.recipient_id')->all();

                if ($ids !== []) {
                    EmailBroadcastRecipient::query()->whereIn('recipient_id', $ids)
                        ->update(['status' => EmailBroadcastRecipient::STATUS_QUEUED, 'queued_at' => now()]);
                }

                return $ids;
            });

            foreach ($queuedIds as $recipientId) {
                try {
                    SendBroadcastEmail::dispatch((int) $recipientId);
                } catch (Throwable $e) {
                    Log::error('Broadcast e-mail could not be queued.', ['recipient_id' => $recipientId, 'error' => $e->getMessage()]);
                    self::recordResult((int) $recipientId, EmailBroadcastRecipient::STATUS_FAILED);
                }
            }
            $summary['queued'] = count($queuedIds);
        }

        // 3. Finish sends with nothing left to send.
        $sendingIds = EmailBroadcast::query()->where('status', EmailBroadcast::STATUS_SENDING)->pluck('broadcast_id');
        foreach ($sendingIds as $id) {
            if ($this->finishIfDone((int) $id)) {
                $summary['finished']++;
            }
        }

        return $summary;
    }

    /** Record what happened to one e-mail (called by the mail job). */
    public static function recordResult(int $recipientId, string $status): void
    {
        DB::transaction(function () use ($recipientId, $status) {
            $recipient = EmailBroadcastRecipient::query()->whereKey($recipientId)->lockForUpdate()->first();
            if ($recipient === null || $recipient->status !== EmailBroadcastRecipient::STATUS_QUEUED) {
                return; // already recorded (a retried job)
            }

            $recipient->forceFill(['status' => $status, 'sent_at' => $status === EmailBroadcastRecipient::STATUS_SENT ? now() : null])->save();

            $column = match ($status) {
                EmailBroadcastRecipient::STATUS_SENT => 'sent_count',
                EmailBroadcastRecipient::STATUS_FAILED => 'failed_count',
                default => null,
            };
            if ($column !== null) {
                EmailBroadcast::query()->whereKey($recipient->broadcast_id)->increment($column);
            }
        });
    }

    /** @return 'started'|'cancelled'|null */
    private function start(int $broadcastId): ?string
    {
        return DB::transaction(function () use ($broadcastId) {
            $broadcast = EmailBroadcast::query()->whereKey($broadcastId)->lockForUpdate()->first();
            if ($broadcast === null || $broadcast->status !== EmailBroadcast::STATUS_SCHEDULED || $broadcast->scheduled_at->gt(now())) {
                return null;
            }

            if (! EmailBroadcast::itemIsSendable($broadcast->item())) {
                $broadcast->forceFill([
                    'status' => EmailBroadcast::STATUS_CANCELLED, 'cancelled_at' => now(), 'cancel_reason' => 'item_unavailable',
                ])->save();
                AuditLogger::log(null, 'email_broadcast_cancelled', $broadcast, [
                    'from_status' => EmailBroadcast::STATUS_SCHEDULED, 'to_status' => EmailBroadcast::STATUS_CANCELLED, 'via' => 'item_unavailable',
                ]);

                return 'cancelled';
            }

            $now = now();
            $rows = self::eligibleStudents()->orderBy('user_id')->pluck('user_id')
                ->map(fn ($userId) => ['broadcast_id' => $broadcast->broadcast_id, 'user_id' => $userId, 'status' => EmailBroadcastRecipient::STATUS_PENDING])
                ->all();
            foreach (array_chunk($rows, 500) as $chunk) {
                EmailBroadcastRecipient::query()->insert($chunk);
            }

            $broadcast->forceFill([
                'status' => EmailBroadcast::STATUS_SENDING, 'started_at' => $now, 'recipients_total' => count($rows),
            ])->save();
            AuditLogger::log(null, 'email_broadcast_started', $broadcast, [
                'from_status' => EmailBroadcast::STATUS_SCHEDULED, 'to_status' => EmailBroadcast::STATUS_SENDING, 'recipients' => count($rows),
            ]);

            return 'started';
        });
    }

    private function finishIfDone(int $broadcastId): bool
    {
        return DB::transaction(function () use ($broadcastId) {
            $broadcast = EmailBroadcast::query()->whereKey($broadcastId)->lockForUpdate()->first();
            if ($broadcast === null || $broadcast->status !== EmailBroadcast::STATUS_SENDING || $broadcast->waitingCount() > 0) {
                return false;
            }

            $broadcast->forceFill(['status' => EmailBroadcast::STATUS_SENT, 'finished_at' => now()])->save();
            AuditLogger::log(null, 'email_broadcast_finished', $broadcast, [
                'from_status' => EmailBroadcast::STATUS_SENDING, 'to_status' => EmailBroadcast::STATUS_SENT,
                'recipients' => $broadcast->recipients_total, 'sent' => $broadcast->sent_count, 'failed' => $broadcast->failed_count,
            ]);

            return true;
        });
    }

    private function notInPast(?CarbonInterface $at): Carbon
    {
        $at = $at ? Carbon::instance($at)->utc() : now();

        return $at->lt(now()) ? now() : $at;
    }
}
