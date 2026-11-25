<?php

namespace App\Models;

use App\Enums\AttachmentEntity;
use App\Enums\ProposalStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * One event proposal (Kertas Kerja) and its current submitted version.
 * Status/version/timestamps change only through App\Services\ProposalService.
 */
class Proposal extends Model
{
    use HasFactory;

    protected $primaryKey = 'proposal_id';

    protected $fillable = ['title', 'description', 'category', 'budget', 'event_date', 'venue'];

    /** Statuses an administrator may decide on. */
    public const REVIEWABLE = [ProposalStatus::Pending, ProposalStatus::UnderReview];

    protected function casts(): array
    {
        return [
            'status' => ProposalStatus::class,
            'budget' => 'decimal:2',
            'event_date' => 'date',
            'submission_version' => 'integer',
            'submitted_at' => 'datetime',
            'last_submitted_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'user_id');
    }

    /** Set only by an MPP administrator (phase_id is not mass assignable). */
    public function phase(): BelongsTo
    {
        return $this->belongsTo(ProposalPhase::class, 'phase_id', 'phase_id');
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(ProposalReview::class, 'proposal_id', 'proposal_id');
    }

    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'entity', 'entity_type', 'entity_id', 'proposal_id');
    }

    /** Files of the current submission version, in upload order. */
    public function currentAttachments(): MorphMany
    {
        return $this->attachments()
            ->where('submission_version', $this->submission_version)
            ->orderBy('attachment_id');
    }

    /** Post-program report (decision 34); at most one per proposal. */
    public function report(): HasOne
    {
        return $this->hasOne(ProposalReport::class, 'proposal_id', 'proposal_id');
    }

    /**
     * The programme has finished: its (single) event date is before today in Malaysia time.
     * Proposals have no separate end date or completion status, so the day after the event is the first
     * day a post-program report can be sent.
     */
    public function eventHasEnded(): bool
    {
        return $this->event_date !== null
            && $this->event_date->toDateString() < now()->setTimezone(config('app.display_timezone'))->toDateString();
    }

    /** An approved programme that has taken place: the post-program report is due or sent. */
    public function reportIsDue(): bool
    {
        return $this->status === ProposalStatus::Approved && $this->eventHasEnded();
    }

    public function isReviewable(): bool
    {
        return in_array($this->status, self::REVIEWABLE, true);
    }

    public function getMorphClass(): string
    {
        return AttachmentEntity::Proposal->value;
    }
}
