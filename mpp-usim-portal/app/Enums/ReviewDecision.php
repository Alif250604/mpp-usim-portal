<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;

/** Values must match the ENUM column in schema.mysql.sql. */
enum ReviewDecision: string
{
    use EnumHelpers;

    case Approved = 'approved';
    case RevisionRequested = 'revision_requested';
    case Rejected = 'rejected';
}
