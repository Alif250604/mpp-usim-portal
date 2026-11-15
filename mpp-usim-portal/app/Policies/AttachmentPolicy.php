<?php

namespace App\Policies;

use App\Models\Attachment;
use App\Models\User;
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

        return $parent !== null && Gate::forUser($user)->allows('view', $parent);
    }
}
