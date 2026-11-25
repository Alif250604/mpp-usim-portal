<?php

namespace App\Policies;

use App\Enums\ProposalStatus;
use App\Models\Proposal;
use App\Models\User;

/** Student owns; MPP administrators review; the System Owner has no proposal access. */
class ProposalPolicy
{
    public function view(User $user, Proposal $proposal): bool
    {
        return $user->isActiveAdmin()
            || ($user->isActiveStudent() && $proposal->user_id === $user->getKey());
    }

    public function create(User $user): bool
    {
        return $user->isActiveStudent();
    }

    public function review(User $user, Proposal $proposal): bool
    {
        return $user->isActiveAdmin();
    }

    /**
     * Post-program report (decision 34): only the organising student, once the approved programme has
     * finished, and only once. MPP administrators read it on their proposal page but do not write it.
     */
    public function submitReport(User $user, Proposal $proposal): bool
    {
        return $user->isActiveStudent()
            && $proposal->user_id === $user->getKey()
            && $proposal->reportIsDue()
            && ! $proposal->report()->exists();
    }

    public function resubmit(User $user, Proposal $proposal): bool
    {
        return $user->isActiveStudent()
            && $proposal->user_id === $user->getKey()
            && $proposal->status === ProposalStatus::RevisionRequested;
    }
}
