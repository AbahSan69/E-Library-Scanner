<?php

namespace App\Exports;

use App\Enums\CollectionType;
use App\Models\Buku;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithHeadings;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

/** Katalog buku ke Excel. Mengikuti filter pencarian & kategori yang sedang aktif di halaman. */
class BukuKatalogExport implements FromCollection, WithHeadings, WithColumnFormatting, ShouldAutoSize
{
    public function __construct(private ?string $q = null, private ?string $kategori = null, private ?string $jenis = null)
    {
    }

    public function headings(): array
    {
        return [
            'No', 'Kode Buku', 'No Barcode', 'ISBN', 'Judul', 'Jenis Koleksi', 'Mapel', 'Kelas Sasaran',
            'Pengarang', 'Penerbit', 'Tahun Terbit', 'Kategori', 'Lokasi Rak', 'Stok', 'Status',
            'Harga Beli Terakhir', 'Sumber Dana Terakhir',
        ];
    }

    public function collection()
    {
        return Buku::with('kategori')
            ->denganPengadaanTerakhir()
            ->filterKatalog($this->q, $this->kategori)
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
                CollectionType::label($b->collection_type),
                $b->mapel,
                $b->kelas_sasaran,
                $b->pengarang,
                $b->penerbit,
                $b->tahun_terbit,
                optional($b->kategori)->nama ?: 'Belum dikategorikan',
                $b->lokasi_rak,
                $b->stok,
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