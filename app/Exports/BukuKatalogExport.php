<?php

namespace App\Exports;

use App\Enums\CollectionType;
use App\Enums\CopyStatus;
use App\Models\Buku;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithHeadings;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

/** Katalog buku ke Excel. Mengikuti filter pencarian, kategori & kondisi yang sedang aktif di halaman. */
class BukuKatalogExport implements FromCollection, WithHeadings, WithColumnFormatting, ShouldAutoSize
{
    public function __construct(
        private ?string $q = null,
        private ?string $kategori = null,
        private ?string $jenis = null,
        private ?string $kondisi = null
    ) {
    }

    public function headings(): array
    {
        return [
            'No', 'Kode Buku', 'No Barcode', 'ISBN', 'Judul', 'Kategori', 'Sub-Kategori', 'Mapel', 'Kelas Sasaran',
            'Pengarang', 'Penerbit', 'Tahun Terbit', 'Lokasi Rak',
            'Stok Total (Tercatat)', 'Tersedia', 'Dipinjam', 'Rusak (Perbaikan)', 'Rusak Berat', 'Hilang',
            'Status', 'Harga Beli Terakhir', 'Sumber Dana Terakhir',
        ];
    }

    public function collection()
    {
        return Buku::with('kategori')
            ->denganPengadaanTerakhir()
            ->withCount([
                'copies as tersedia_count'        => fn ($q) => $q->where('status', CopyStatus::TERSEDIA),
                'copies as dipinjam_count'        => fn ($q) => $q->where('status', CopyStatus::DIPINJAM),
                'copies as rusak_perbaikan_count' => fn ($q) => $q->where('status', CopyStatus::RUSAK_PERBAIKAN),
                'copies as rusak_berat_count'     => fn ($q) => $q->where('status', CopyStatus::RUSAK_BERAT),
                'copies as hilang_count'          => fn ($q) => $q->where('status', CopyStatus::HILANG),
            ])
            ->filterKatalog($this->q, $this->kategori, $this->kondisi)
            ->when(in_array($this->jenis, CollectionType::values(), true), fn ($q) => $q->where('buku.collection_type', $this->jenis))
            ->orderBy('buku.id')
            ->get()
            ->values()
            ->map(fn ($b, $i) => [
                $i + 1,
                $b->kode_buku,
                $b->no_barcode,
                $b->isbn,
                $b->judul,
                optional($b->kategori)->nama ?: ($b->collection_type === CollectionType::PAKET ? 'Buku Paket' : 'Buku Bacaan'),
                $b->sub_kategori,
                $b->mapel,
                $b->kelas_sasaran,
                $b->pengarang,
                $b->penerbit,
                $b->tahun_terbit,
                $b->lokasi_rak,
                (int) $b->stok_tercatat,
                (int) $b->tersedia_count,
                (int) $b->dipinjam_count,
                (int) $b->rusak_perbaikan_count,
                (int) $b->rusak_berat_count,
                (int) $b->hilang_count,
                $b->status,
                $b->harga_beli_terakhir,
                $b->sumber_dana_terakhir,
            ]);
    }

    public function columnFormats(): array
    {
        // teks supaya barcode/ISBN tidak tampil 9.78E+12
        return [
            'B' => NumberFormat::FORMAT_TEXT,
            'C' => NumberFormat::FORMAT_TEXT,
            'D' => NumberFormat::FORMAT_TEXT,
        ];
    }
}
