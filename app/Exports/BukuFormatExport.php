<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

class BukuFormatExport implements FromArray, WithHeadings, WithColumnFormatting, WithEvents, ShouldAutoSize
{
    public function headings(): array
    {
        return [
            'kode_buku',
            'isbn',
            'judul',
            'pengarang',
            'penerbit',
            'tahun_terbit',
            'kategori',
            'sub_kategori',
            'mapel',
            'kelas_sasaran',
            'lokasi_rak',
            'stok',
        ];
    }

    public function array(): array
    {
        return [
            [
                '',
                '9786020321234',
                'Pemrograman Web Dasar',
                'Ahmad Fauzi',
                'Erlangga',
                '2020',
                'Buku Bacaan',
                'Non-Fiksi',
                '',
                '',
                'RAK-01',
                10,
            ],
            [
                'BK-PKT-001',
                '9786020329999',
                'Matematika Kelas X',
                'Tim Kemdikbud',
                'Kemdikbud',
                '2024',
                'Buku Paket',
                'Buku Teks',
                'Matematika',
                'X',
                'RAK-PAKET-01',
                40,
            ],
        ];
    }

    public function columnFormats(): array
    {
        return [
            'A' => NumberFormat::FORMAT_TEXT,
            'B' => NumberFormat::FORMAT_TEXT,
        ];
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();

                // Dropdown validasi kategori pada kolom G (baris 2 s.d. 500)
                $validation = new DataValidation();
                $validation->setType(DataValidation::TYPE_LIST);
                $validation->setErrorStyle(DataValidation::STYLE_STOP);
                $validation->setAllowBlank(false);
                $validation->setShowInputMessage(true);
                $validation->setShowErrorMessage(true);
                $validation->setShowDropDown(true);
                $validation->setErrorTitle('Kategori Tidak Valid');
                $validation->setError('Pilih hanya "Buku Bacaan" atau "Buku Paket".');
                $validation->setPromptTitle('Kategori Buku');
                $validation->setPrompt('Pilih "Buku Bacaan" atau "Buku Paket".');
                $validation->setFormula1('"Buku Bacaan,Buku Paket"');

                for ($row = 2; $row <= 500; $row++) {
                    $sheet->getCell("G{$row}")->setDataValidation(clone $validation);
                }
            },
        ];
    }
}
