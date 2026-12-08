<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithHeadings;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

class SiswaFormatExport implements FromCollection, WithHeadings, WithColumnFormatting, ShouldAutoSize
{
    public function collection()
    {
        return collect([
            [
                '240001',
                '0012345678',
                'Budi Santoso',
                'X IPA 1',
                'L',
                '2009-05-20',
                'Jl. Raya Citeureup No. 10',
                '081234567890',
                'Aktif',
            ],
        ]);
    }

    public function headings(): array
    {
        return [
            'nis',
            'nisn',
            'nama',
            'kelas',
            'jenis_kelamin',
            'tanggal_lahir',
            'alamat',
            'no_hp',
            'status',
        ];
    }

    public function columnFormats(): array
    {
        return [
            'A' => NumberFormat::FORMAT_TEXT,
            'B' => NumberFormat::FORMAT_TEXT,
            'F' => NumberFormat::FORMAT_TEXT,
            'H' => NumberFormat::FORMAT_TEXT,
        ];
    }
}
