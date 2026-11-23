<?php

namespace App\Models;

use App\Enums\AnnouncementStatus;
use App\Enums\ProgramStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One e-mail send about an announcement or a volunteer program (decision 30, 24 Nov 2026).
 * Written only by App\Services\BroadcastService.
 */
class EmailBroadcast extends Model
{
    protected $table = 'email_broadcasts';

    protected $primaryKey = 'broadcast_id';

    protected $guarded = ['*'];

    public const STATUS_SCHEDULED = 'scheduled';

    public const STATUS_SENDING = 'sending';

    public const STATUS_SENT = 'sent';

    public const STATUS_CANCELLED = 'cancelled';

    public const ENTITY_TYPES = [
        'announcement' => 'Announcement',
        'volunteer_program' => 'Volunteer program',
    ];

    protected function casts(): array
    {
        return [
            'scheduled_at' => 'datetime',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'recipients_total' => 'integer',
            'sent_count' => 'integer',
            'failed_count' => 'integer',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by', 'user_id');
    }

    public function recipients(): HasMany
    {
        return $this->hasMany(EmailBroadcastRecipient::class, 'broadcast_id', 'broadcast_id');
    }

    /** The announcement or volunteer program this e-mail is about (may have been archived since). */
    public function item(): Announcement|VolunteerProgram|null
    {
        return self::findItem($this->entity_type, (int) $this->entity_id);
    }

    public static function findItem(string $type, int $id): Announcement|VolunteerProgram|null
    {
        return match ($type) {
            'announcement' => Announcement::find($id),
            'volunteer_program' => VolunteerProgram::find($id),
            default => null,
        };
    }

    /** Only a published, unexpired announcement or an open volunteer program may be e-mailed. */
    public static function itemIsSendable(Announcement|VolunteerProgram|null $item): bool
    {
        if ($item instanceof Announcement) {
            return $item->status === AnnouncementStatus::Published
                && $item->published_at !== null && $item->published_at->lte(now())
                && ($item->expires_at === null || $item->expires_at->gt(now()));
        }
        if ($item instanceof VolunteerProgram) {
            return $item->status === ProgramStatus::Open && ! $item->deadlineHasPassed();
        }

        return false;
    }

    public function itemTitle(): string
    {
        return $this->item()?->title ?? '(no longer available)';
    }

    public function typeLabel(): string
    {
        return self::ENTITY_TYPES[$this->entity_type] ?? $this->entity_type;
    }

    public function isEditable(): bool
    {
        return $this->status === self::STATUS_SCHEDULED;
    }

    /** Recipients not yet handed to the mail queue. */
    public function waitingCount(): int
    {
        return $this->recipients()->whereIn('status', [EmailBroadcastRecipient::STATUS_PENDING, EmailBroadcastRecipient::STATUS_QUEUED])->count();
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_SCHEDULED => 'Scheduled',
            self::STATUS_SENDING => 'Sending',
            self::STATUS_SENT => 'Sent',
            self::STATUS_CANCELLED => 'Cancelled',
            default => ucfirst($this->status),
        };
    }

    /** Status badge class (public/css/app.css). */
    public function statusClass(): string
    {
        return match ($this->status) {
            self::STATUS_SCHEDULED => 'status-waiting',
            self::STATUS_SENDING => 'status-progress',
            self::STATUS_SENT => 'status-done',
            default => 'status-closed',
        };
    }
}
