<?php

namespace App\Enums;

final class MemberStatus
{
    public const ACTIVE      = 'active';
    public const GRADUATED   = 'graduated';
    public const TRANSFERRED = 'transferred';
    public const INACTIVE    = 'inactive';

    public static function values(): array
    {
        return [
            self::ACTIVE,
            self::GRADUATED,
            self::TRANSFERRED,
            self::INACTIVE,
        ];
    }

    public static function labels(): array
    {
        return [
            self::ACTIVE      => 'Aktif',
            self::GRADUATED   => 'Lulus / Alumni',
            self::TRANSFERRED => 'Pindah / Mutasi Keluar',
            self::INACTIVE    => 'Nonaktif',
        ];
    }
}
