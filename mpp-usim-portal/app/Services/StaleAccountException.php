<?php

namespace App\Services;

use App\Models\User;
use RuntimeException;

/** The account was changed by another action after the page was loaded. */
class StaleAccountException extends RuntimeException
{
    public function __construct(public readonly User $user)
    {
        parent::__construct('Account was already updated.');
    }
}
