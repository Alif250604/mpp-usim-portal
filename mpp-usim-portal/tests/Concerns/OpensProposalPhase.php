<?php

namespace Tests\Concerns;

use App\Models\ProposalPhase;

/** A new proposal needs an open phase (20 Nov 2026); tests that submit one open the first phase by hand. */
trait OpensProposalPhase
{
    protected function openProposalPhase(): ProposalPhase
    {
        $phase = ProposalPhase::query()->orderBy('phase_id')->firstOrFail();
        $phase->forceFill(['mode' => 'open'])->save();

        return $phase;
    }
}
