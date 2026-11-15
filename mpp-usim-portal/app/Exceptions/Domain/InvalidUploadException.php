<?php

namespace App\Exceptions\Domain;

class InvalidUploadException extends DomainException
{
    public function __construct(?string $message = null)
    {
        parent::__construct($message ?? 'The uploaded file is not allowed.');
    }
}