<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;

/** Values must match the ENUM column in schema.mysql.sql. */
enum LetterheadStatus: string
{
    use EnumHelpers;

    case Pending = 'pending';
    case Issued = 'issued';
    case Rejected = 'rejected';
}
