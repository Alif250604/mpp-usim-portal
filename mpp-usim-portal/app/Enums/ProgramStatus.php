<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;

/** Values must match the ENUM column in schema.mysql.sql. */
enum ProgramStatus: string
{
    use EnumHelpers;

    case Open = 'open';
    case Closed = 'closed';
    case Completed = 'completed';
}
