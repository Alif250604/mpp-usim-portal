<?php

namespace App\Exceptions\Domain;

class AlreadyRegisteredException extends DomainException
{
    public function __construct(?string $message = null)
    {
        parent::__construct($message ?? 'You are already registered for this program.');
    }
}