<?php

namespace App\Policies;

use App\Models\Announcement;
use App\Models\User;

/** Everyone active reads the feed; only MPP administrators publish. */
class AnnouncementPolicy
{
    public function viewFeed(User $user): bool
    {
        return $user->isActive();
    }

    public function manage(User $user, ?Announcement $announcement = null): bool
    {
        return $user->isActiveAdmin();
    }
}
