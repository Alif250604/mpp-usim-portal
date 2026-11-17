<?php

namespace App\Policies;

use App\Enums\ProgramStatus;
use App\Models\Announcement;
use App\Models\Attachment;
use App\Models\ProposalReview;
use App\Models\User;
use App\Models\VolunteerProgram;
use Illuminate\Support\Facades\Gate;

/**
 * An attachment is readable exactly when its parent record is readable.
 * Guessing an attachment ID therefore gives nothing extra.
 */
class AttachmentPolicy
{
    public function download(User $user, Attachment $attachment): bool
    {
        $parent = $attachment->parent; // resolved through the fixed morph map

        return match (true) {
            $parent === null => false,
            $parent instanceof VolunteerProgram => $this->mayViewProgramPoster($user, $parent, $attachment),
            $parent instanceof Announcement => $this->mayViewAnnouncementPoster($user, $parent, $attachment),
            // Approval document of a decision: readable by whoever may read the proposal.
            $parent instanceof ProposalReview => $parent->proposal !== null && Gate::forUser($user)->allows('view', $parent->proposal),
            default => Gate::forUser($user)->allows('view', $parent),
        };
    }

    /** Same visibility as the program page; students only ever get the current poster. */
    private function mayViewProgramPoster(User $user, VolunteerProgram $program, Attachment $attachment): bool
    {
        if ($user->isActiveAdmin()) {
            return true;
        }
        if (! $user->isActiveStudent() || $program->poster_attachment_id !== $attachment->getKey()) {
            return false;
        }

        return $program->status !== ProgramStatus::Completed
            || $program->registrations()->where('user_id', $user->getKey())->exists();
    }

    /** Same visibility as the feed (published, not expired); administrators also see drafts. */
    private function mayViewAnnouncementPoster(User $user, Announcement $announcement, Attachment $attachment): bool
    {
        if ($user->isActiveAdmin()) {
            return true;
        }

        return $user->isActive()
            && $announcement->poster_attachment_id === $attachment->getKey()
            && Announcement::query()->activeFeed()->whereKey($announcement->getKey())->exists();
    }
}
