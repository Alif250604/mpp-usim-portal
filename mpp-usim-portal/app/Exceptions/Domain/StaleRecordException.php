<?php

namespace App\Exceptions\Domain;

class StaleRecordException extends DomainException
{
    public function __construct(?string $message = null)
    {
        parent::__construct($message ?? 'The record changed after you opened it (status, version or a decision by someone else). Refresh and review the latest state; nothing was saved.');
    }
}