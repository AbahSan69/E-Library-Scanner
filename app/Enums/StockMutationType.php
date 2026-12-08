<?php

namespace App\Enums;

final class StockMutationType
{
    public const SALDO_AWAL            = 'saldo_awal';
    public const PENGADAAN             = 'pengadaan';
    public const PEMBATALAN_PENGADAAN  = 'pembatalan_pengadaan';
    public const PINJAM                = 'pinjam';
    public const KEMBALI               = 'kembali';
    public const HILANG                = 'hilang';
    public const RUSAK                 = 'rusak';
    public const PENYIANGAN            = 'penyiangan';
    public const KOREKSI               = 'koreksi';

    public static function values(): array
    {
        return [
            self::SALDO_AWAL,
            self::PENGADAAN,
            self::PEMBATALAN_PENGADAAN,
            self::PINJAM,
            self::KEMBALI,
            self::HILANG,
            self::RUSAK,
            self::PENYIANGAN,
            self::KOREKSI,
        ];
    }

    public static function labels(): array
    {
        return [
            self::SALDO_AWAL           => 'Saldo Awal',
            self::PENGADAAN            => 'Penerimaan Pengadaan (Faktur)',
            self::PEMBATALAN_PENGADAAN => 'Pembatalan Pengadaan (Pembalik)',
            self::PINJAM               => 'Peminjaman (Pindah Status)',
            self::KEMBALI              => 'Pengembalian (Pindah Status)',
            self::HILANG               => 'Buku Hilang (Keluar Permanen)',
            self::RUSAK                => 'Buku Rusak Permanen',
            self::PENYIANGAN           => 'Penyiangan Koleksi',
            self::KOREKSI              => 'Koreksi Audit / Rekonsiliasi',
        ];
    }

    /**
     * Tipe mutasi yang wajib menyertakan alasan tertulis (PRD 3.4a & 4.4).
     */
    public static function requiresReason(string $type): bool
    {
        return in_array($type, [
            self::PEMBATALAN_PENGADAAN,
            self::HILANG,
            self::RUSAK,
            self::PENYIANGAN,
            self::KOREKSI,
        ], true);
    }

    /**
     * Sirkulasi pinjam/kembali hanya memindahkan status eksemplar (qty_delta = 0).
     */
    public static function isCirculationMove(string $type): bool
    {
        return in_array($type, [self::PINJAM, self::KEMBALI], true);
    }

    public static function label(?string $type): string
    {
        $labels = self::labels();
        return $labels[$type] ?? (string) $type;
    }
}
