<?php

namespace App\Exceptions\Domain;

class NotPermittedException extends DomainException
{
    public function __construct(?string $message = null)
    {
        parent::__construct($message ?? 'Your account is not allowed to perform this action.');
    }
}