<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;

/** Values must match the ENUM column in schema.mysql.sql. */
enum AduanStatus: string
{
    use EnumHelpers;

    case Open = 'open';
    case InProgress = 'in_progress';
    case Resolved = 'resolved';
    case Closed = 'closed';
}
