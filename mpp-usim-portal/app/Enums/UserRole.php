<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;

/** Values must match the ENUM column in schema.mysql.sql. */
enum UserRole: string
{
    use EnumHelpers;

    case Student = 'student';
    case Admin = 'admin';
    case Owner = 'owner';
}
