<?php

namespace App\Models;

use App\Enums\ReviewDecision;
use App\Models\Concerns\AppendOnly;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One decision about one submitted proposal version, with an immutable
 * snapshot of what was reviewed. Append-only.
 */
class ProposalReview extends Model
{
    use AppendOnly, HasFactory;

    protected $primaryKey = 'review_id';

    /** created_at only: set by the database default / service. */
    public $timestamps = false;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'decision' => ReviewDecision::class,
            'submission_version' => 'integer',
            'submission_snapshot' => 'array',
            'reviewed_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    public function proposal(): BelongsTo
    {
        return $this->belongsTo(Proposal::class, 'proposal_id', 'proposal_id');
    }

    /** Approval document(s) the MPP attached to this decision, oldest first. */
    public function documents(): \Illuminate\Database\Eloquent\Relations\MorphMany
    {
        return $this->morphMany(Attachment::class, 'entity', 'entity_type', 'entity_id', 'review_id')->orderBy('attachment_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id', 'user_id');
    }
}
