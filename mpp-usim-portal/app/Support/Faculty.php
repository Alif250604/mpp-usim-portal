<?php

namespace App\Support;

/**
 * USIM faculties and centres a student can belong to (decided by the researcher, 19 Nov 2026).
 * The code is stored in users.faculty; the name is shown. Change the list here only.
 */
final class Faculty
{
    public const ALL = [
        'FPQS' => 'Faculty of Quranic and Sunnah Studies (FPQS)',
        'FSU' => 'Faculty of Syariah and Law (FSU)',
        'FKP' => 'Faculty of Leadership and Management (FKP)',
        'FEM' => 'Faculty of Economics and Muamalat (FEM)',
        'FST' => 'Faculty of Science and Technology (FST)',
        'FPSK' => 'Faculty of Medicine and Health Sciences (FPSK)',
        'FPBU' => 'Faculty of Major Languages Studies (FPBU)',
        'FPg' => 'Faculty of Dentistry (FPg)',
        'FKAB' => 'Faculty of Engineering and Built Environment (FKAB)',
        'DQ' => 'Darul Quran (DQ)',
        'TAMHIDI' => 'Pusat Tamhidi',
    ];

    public static function codes(): array
    {
        return array_keys(self::ALL);
    }

    public static function name(?string $code): ?string
    {
        return $code === null ? null : (self::ALL[$code] ?? $code);
    }
}
