<?php

namespace App\Exceptions\Domain;

class ProgramFullException extends DomainException
{
    public function __construct(?string $message = null)
    {
        parent::__construct($message ?? 'This program is full.');
    }
}