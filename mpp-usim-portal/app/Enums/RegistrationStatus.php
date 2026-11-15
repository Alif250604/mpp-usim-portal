<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;

/** Values must match the ENUM column in schema.mysql.sql. */
enum RegistrationStatus: string
{
    use EnumHelpers;

    case Registered = 'registered';
    case Cancelled = 'cancelled';
    case Attended = 'attended';
}
