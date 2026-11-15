<?php

namespace App\Policies;

use App\Models\LetterheadRequest;
use App\Models\User;

class LetterheadRequestPolicy
{
    public function view(User $user, LetterheadRequest $request): bool
    {
        return $user->isActiveAdmin()
            || ($user->isActiveStudent() && $request->user_id === $user->getKey());
    }

    public function create(User $user): bool
    {
        return $user->isActiveStudent();
    }

    public function process(User $user, LetterheadRequest $request): bool
    {
        return $user->isActiveAdmin();
    }

    /** Issued PDFs authorise against the request itself (canonical file_path). */
    public function downloadIssued(User $user, LetterheadRequest $request): bool
    {
        return $request->isIssued() && $this->view($user, $request);
    }
}
