<?php

namespace App\Exceptions\Domain;

class InvalidTransitionException extends DomainException
{
    public function __construct(?string $message = null)
    {
        parent::__construct($message ?? 'This action is not allowed in the record\'s current state.');
    }
}