<?php

namespace App\Exports;

use App\Models\TextbookLoan;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithHeadings;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

class SirkulasiPaketExport implements FromCollection, WithHeadings, WithColumnFormatting, ShouldAutoSize
{
    public function __construct(
        private ?string $q = null,
        private ?string $status = null,
        private ?string $dari = null,
        private ?string $sampai = null
    ) {
    }

    public function headings(): array
    {
        return [
            'No',
            'NISN',
            'Nama Siswa',
            'Kelas',
            'No Barcode Buku',
            'Barcode Eksemplar',
            'Judul Buku Paket',
            'Mapel',
            'Kelas Sasaran',
            'Tgl Pinjam',
            'Jatuh Tempo',
            'Tgl Kembali',
            'Status',
        ];
    }

    public function collection()
    {
        return TextbookLoan::with(['siswa', 'buku', 'bookCopy'])
            ->when($this->q !== null && trim($this->q) !== '', function ($q) {
                $term = trim((string) $this->q);
                $q->where(function ($w) use ($term) {
                    $w->whereHas('siswa', fn ($s) => $s->where('nama', 'like', "%{$term}%")->orWhere('nisn', 'like', "%{$term}%"))
                      ->orWhereHas('buku', fn ($b) => $b->where('judul', 'like', "%{$term}%"));
                });
            })
            ->when($this->status !== null && trim($this->status) !== '', fn ($q) => $q->where('status', trim((string) $this->status)))
            ->when($this->dari !== null && trim($this->dari) !== '', fn ($q) => $q->whereDate('borrowed_at', '>=', trim((string) $this->dari)))
            ->when($this->sampai !== null && trim($this->sampai) !== '', fn ($q) => $q->whereDate('borrowed_at', '<=', trim((string) $this->sampai)))
            ->orderByDesc('id')
            ->get()
            ->values()
            ->map(fn (TextbookLoan $l, int $i) => [
                $i + 1,
                optional($l->siswa)->nisn,
                optional($l->siswa)->nama ?: '-',
                optional($l->siswa)->kelas ?: '-',
                optional($l->buku)->no_barcode,
                optional($l->bookCopy)->barcode ?: '-',
                optional($l->buku)->judul ?: '-',
                optional($l->buku)->mapel,
                optional($l->buku)->kelas_sasaran,
                optional($l->borrowed_at)->format('Y-m-d'),
                optional($l->due_date)->format('Y-m-d'),
                optional($l->returned_at)->format('Y-m-d'),
                ucfirst((string) $l->status),
            ]);
    }

    public function columnFormats(): array
    {
        return [
            'B' => NumberFormat::FORMAT_TEXT,
            'E' => NumberFormat::FORMAT_TEXT,
            'F' => NumberFormat::FORMAT_TEXT,
        ];
    }
}
