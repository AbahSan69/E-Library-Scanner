<?php

namespace App\Enums;

final class CollectionType
{
    public const BACAAN = 'bacaan';
    public const PAKET  = 'paket';

    public static function values(): array
    {
        return [
            self::BACAAN,
            self::PAKET,
        ];
    }

    public static function labels(): array
    {
        return [
            self::BACAAN => 'Buku Bacaan',
            self::PAKET  => 'Buku Paket (Teks/BOS)',
        ];
    }

    public static function label(?string $value): string
    {
        $labels = self::labels();
        return $labels[$value] ?? (string) $value;
    }
}
