<?php

namespace App\Exports;

use App\Models\FakturPembelian;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithHeadings;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

/** Template import faktur. Baris yang no_faktur-nya diawali "CONTOH" dilewati saat import. */
class FakturFormatExport implements FromArray, WithHeadings, WithColumnFormatting, ShouldAutoSize
{
    public function headings(): array
    {
        return ['no_faktur', 'tanggal', 'supplier', 'sumber_dana', 'catatan', 'kode_buku', 'qty', 'harga'];
    }

    public function array(): array
    {
        $tgl = now()->format('Y-m-d');
        $sd  = FakturPembelian::SUMBER_DANA[0];

        return [
            ['CONTOH/001', $tgl, 'Penerbit Erlangga', $sd, 'Contoh: pengadaan buku teks', 'BK-2026-001', 10, 50000],
            ['CONTOH/001', $tgl, 'Penerbit Erlangga', $sd, 'Contoh: pengadaan buku teks', 'BK-2026-002', 5, 75000],
        ];
    }

    public function columnFormats(): array
    {
        // teks supaya tanggal & kode tidak diubah Excel
        return [
            'A' => NumberFormat::FORMAT_TEXT,
            'B' => NumberFormat::FORMAT_TEXT,
            'F' => NumberFormat::FORMAT_TEXT,
        ];
    }
}