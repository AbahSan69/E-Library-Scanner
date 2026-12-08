<?php

namespace App\Enums;

final class VisitorType
{
    public const ANGGOTA     = 'anggota';
    public const NON_ANGGOTA = 'non_anggota';
    public const ROMBONGAN   = 'rombongan';

    public static function values(): array
    {
        return [
            self::ANGGOTA,
            self::NON_ANGGOTA,
            self::ROMBONGAN,
        ];
    }

    public static function labels(): array
    {
        return [
            self::ANGGOTA     => 'Anggota Siswa',
            self::NON_ANGGOTA => 'Tamu Non-Anggota',
            self::ROMBONGAN   => 'Rombongan / Kelas',
        ];
    }
}
