<?php

namespace App\Services\Concerns;

use App\Exceptions\Domain\NotPermittedException;
use App\Models\User;

/**
 * Re-reads the acting user inside the transaction. A foreign key proves only
 * that a user row exists; role and active status must be checked separately
 * (and freshly, since an account may have been suspended mid-session).
 */
trait ChecksActor
{
    protected function requireActive(User $actor, string $role): User
    {
        $fresh = User::query()->whereKey($actor->getKey())->sharedLock()->first();

        if (! $fresh || $fresh->status !== User::STATUS_ACTIVE || $fresh->role !== $role) {
            throw new NotPermittedException;
        }

        return $fresh;
    }
}
