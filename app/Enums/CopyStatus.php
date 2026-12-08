<?php

namespace App\Enums;

final class CopyStatus
{
    // Status yang termasuk dalam stok_tercatat (masih menjadi aset perpustakaan)
    public const TERSEDIA        = 'tersedia';
    public const DIPINJAM        = 'dipinjam';
    public const RUSAK_PERBAIKAN = 'rusak_perbaikan';
    public const REFERENSI       = 'referensi';

    // Status pengeluaran permanen (mengurangi stok_tercatat)
    public const HILANG      = 'hilang';
    public const RUSAK_BERAT = 'rusak_berat';
    public const DISIANGI    = 'disiangi';

    public static function values(): array
    {
        return array_merge(self::recordedStatuses(), self::retiredStatuses());
    }

    /**
     * Status eksemplar yang saling terpisah dan dijumlahkan sebagai stok_tercatat (PRD 3.4).
     */
    public static function recordedStatuses(): array
    {
        return [
            self::TERSEDIA,
            self::DIPINJAM,
            self::RUSAK_PERBAIKAN,
            self::REFERENSI,
        ];
    }

    /**
     * Status pengeluaran permanen yang wajib memiliki alasan dan mengurangi stok_tercatat.
     */
    public static function retiredStatuses(): array
    {
        return [
            self::HILANG,
            self::RUSAK_BERAT,
            self::DISIANGI,
        ];
    }

    public static function isRecorded(?string $status): bool
    {
        return in_array($status, self::recordedStatuses(), true);
    }

    public static function isRetired(?string $status): bool
    {
        return in_array($status, self::retiredStatuses(), true);
    }

    public static function isBorrowable(?string $status): bool
    {
        return $status === self::TERSEDIA;
    }

    public static function labels(): array
    {
        return [
            self::TERSEDIA        => 'Tersedia',
            self::DIPINJAM        => 'Dipinjam',
            self::RUSAK_PERBAIKAN => 'Rusak (Dalam Perbaikan)',
            self::REFERENSI       => 'Koleksi Referensi (Baca di Tempat)',
            self::HILANG          => 'Hilang',
            self::RUSAK_BERAT     => 'Rusak Permanen',
            self::DISIANGI        => 'Disiangi (Dikeluarkan Permanen)',
        ];
    }

    public static function badgeClasses(): array
    {
        return [
            self::TERSEDIA        => 'bg-success-light text-success',
            self::DIPINJAM        => 'bg-info-light text-info',
            self::RUSAK_PERBAIKAN => 'bg-warning-light text-warning',
            self::REFERENSI       => 'bg-primary-light text-primary',
            self::HILANG          => 'bg-danger-light text-danger',
            self::RUSAK_BERAT     => 'bg-danger-light text-danger',
            self::DISIANGI        => 'bg-secondary text-white',
        ];
    }

    public static function label(?string $status): string
    {
        $labels = self::labels();
        return $labels[$status] ?? (string) $status;
    }
}
