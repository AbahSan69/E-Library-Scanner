<?php

namespace App\Enums;

final class InvoiceStatus
{
    public const DRAFT         = 'draft';
    public const TERKONFIRMASI = 'terkonfirmasi';
    public const DIBATALKAN    = 'dibatalkan';

    public static function values(): array
    {
        return [
            self::DRAFT,
            self::TERKONFIRMASI,
            self::DIBATALKAN,
        ];
    }

    public static function labels(): array
    {
        return [
            self::DRAFT         => 'Draft (Belum Masuk Stok)',
            self::TERKONFIRMASI => 'Terkonfirmasi',
            self::DIBATALKAN    => 'Dibatalkan',
        ];
    }
}
