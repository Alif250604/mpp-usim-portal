<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Post-program report on an approved event proposal (decision 34, 26 Nov 2026).
 * Written only through App\Services\ProposalService::submitReport(); one per proposal.
 */
class ProposalReport extends Model
{
    protected $primaryKey = 'report_id';

    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'participants' => 'integer',
            'submitted_at' => 'datetime',
        ];
    }

    public function proposal(): BelongsTo
    {
        return $this->belongsTo(Proposal::class, 'proposal_id', 'proposal_id');
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by', 'user_id');
    }
}
