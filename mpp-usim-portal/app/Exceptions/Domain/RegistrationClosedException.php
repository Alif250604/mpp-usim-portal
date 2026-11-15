<?php

namespace App\Exceptions\Domain;

class RegistrationClosedException extends DomainException
{
    public function __construct(?string $message = null)
    {
        parent::__construct($message ?? 'Registration for this program is closed.');
    }
}