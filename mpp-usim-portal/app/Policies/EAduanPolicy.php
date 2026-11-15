<?php

namespace App\Policies;

use App\Models\EAduan;
use App\Models\User;

/**
 * Private reports: only the submitting student and active MPP administrators.
 * The System Owner is deliberately excluded (audit metadata only).
 */
class EAduanPolicy
{
    public function view(User $user, EAduan $report): bool
    {
        return $user->isActiveAdmin()
            || ($user->isActiveStudent() && $report->user_id === $user->getKey());
    }

    public function create(User $user): bool
    {
        return $user->isActiveStudent();
    }

    public function updateStatus(User $user, EAduan $report): bool
    {
        return $user->isActiveAdmin();
    }
}
