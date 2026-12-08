<?php

namespace App\Enums;

final class PermissionKey
{
    public const ANGGOTA_KELOLA          = 'anggota.kelola';
    public const KARTU_CETAK             = 'kartu.cetak';
    public const BEBAS_PERPUS_TERBITKAN  = 'bebas_perpus.terbitkan';
    public const FAKTUR_KELOLA           = 'faktur.kelola';
    public const FAKTUR_BATALKAN         = 'faktur.batalkan';
    public const STOK_AUDIT              = 'stok.audit';
    public const STOK_KOREKSI            = 'stok.koreksi';
    public const SIRKULASI_PAKET_KELOLA  = 'sirkulasi_paket.kelola';
    public const SIRKULASI_BACAAN_KELOLA = 'sirkulasi_bacaan.kelola';
    public const BUKU_TAMU_LIHAT         = 'buku_tamu.lihat';
    public const BUKU_TAMU_KELOLA        = 'buku_tamu.kelola';
    public const LAPORAN_LIHAT           = 'laporan.lihat';
    public const LAPORAN_EKSPOR          = 'laporan.ekspor';
    public const PENGGUNA_KELOLA         = 'pengguna.kelola';
    public const PENGATURAN_KELOLA       = 'pengaturan.kelola';

    public static function definitions(): array
    {
        return [
            self::ANGGOTA_KELOLA          => ['name' => 'Kelola Keanggotaan Siswa',        'module' => 'Keanggotaan'],
            self::KARTU_CETAK             => ['name' => 'Cetak & Unduh Kartu Anggota',     'module' => 'Keanggotaan'],
            self::BEBAS_PERPUS_TERBITKAN  => ['name' => 'Terbitkan Kartu Bebas Perpus',    'module' => 'Keanggotaan'],
            self::FAKTUR_KELOLA           => ['name' => 'Kelola Buku Paket & Faktur',      'module' => 'Pengadaan & Stok'],
            self::FAKTUR_BATALKAN         => ['name' => 'Batalkan Faktur Pengadaan',       'module' => 'Pengadaan & Stok'],
            self::STOK_AUDIT              => ['name' => 'Lihat & Jalankan Audit Stok',     'module' => 'Pengadaan & Stok'],
            self::STOK_KOREKSI            => ['name' => 'Koreksi Rekonsiliasi Stok',       'module' => 'Pengadaan & Stok'],
            self::SIRKULASI_PAKET_KELOLA  => ['name' => 'Kelola Sirkulasi Buku Paket',     'module' => 'Sirkulasi'],
            self::SIRKULASI_BACAAN_KELOLA => ['name' => 'Kelola Sirkulasi Buku Bacaan',    'module' => 'Sirkulasi'],
            self::BUKU_TAMU_LIHAT         => ['name' => 'Lihat Riwayat & Rekap Buku Tamu', 'module' => 'Buku Tamu'],
            self::BUKU_TAMU_KELOLA        => ['name' => 'Kelola & Input Manual Buku Tamu', 'module' => 'Buku Tamu'],
            self::LAPORAN_LIHAT           => ['name' => 'Lihat Laporan & Arsip Bukti',     'module' => 'Laporan'],
            self::LAPORAN_EKSPOR          => ['name' => 'Ekspor Laporan & Paket Arsip',    'module' => 'Laporan'],
            self::PENGGUNA_KELOLA         => ['name' => 'Kelola Pengguna, Peran & Log',    'module' => 'Sistem'],
            self::PENGATURAN_KELOLA       => ['name' => 'Kelola Pengaturan & Cadangan',    'module' => 'Sistem'],
        ];
    }

    public static function values(): array
    {
        return array_keys(self::definitions());
    }

    /**
     * Matriks default izin per Role ID:
     * 1 = Admin / Kepala Perpustakaan (akses penuh)
     * 2 = Petugas Perpustakaan (harian; tanpa koreksi stok, pembatalan faktur, pengguna, pengaturan)
     * 3 = Kepala Sekolah / Auditor (read-only laporan & kunjungan)
     */
    public static function defaultPermissionsForRole(int $roleId): array
    {
        if ($roleId === 1) {
            return self::values();
        }

        if ($roleId === 2) {
            return [
                self::ANGGOTA_KELOLA,
                self::KARTU_CETAK,
                self::BEBAS_PERPUS_TERBITKAN,
                self::FAKTUR_KELOLA,
                self::STOK_AUDIT,
                self::SIRKULASI_PAKET_KELOLA,
                self::SIRKULASI_BACAAN_KELOLA,
                self::BUKU_TAMU_LIHAT,
                self::BUKU_TAMU_KELOLA,
                self::LAPORAN_LIHAT,
                self::LAPORAN_EKSPOR,
            ];
        }

        if ($roleId === 3) {
            return [
                self::BUKU_TAMU_LIHAT,
                self::LAPORAN_LIHAT,
                self::LAPORAN_EKSPOR,
            ];
        }

        return [];
    }
}
