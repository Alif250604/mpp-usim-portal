<?php

namespace App\Policies;

use App\Models\User;
use App\Models\VolunteerProgram;

class VolunteerProgramPolicy
{
    public function view(User $user, VolunteerProgram $program): bool
    {
        return $user->isActiveStudent() || $user->isActiveAdmin();
    }

    public function register(User $user, VolunteerProgram $program): bool
    {
        return $user->isActiveStudent();
    }

    public function manage(User $user, ?VolunteerProgram $program = null): bool
    {
        return $user->isActiveAdmin();
    }
}
