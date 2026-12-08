<?php

namespace App\Exports;

use App\Models\BukuTamu;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;

class BukuTamuExport implements FromQuery, WithHeadings, WithMapping, ShouldAutoSize
{
    public function __construct(private array $filters = [])
    {
    }

    public function query()
    {
        return BukuTamu::with('siswa')
            ->filter($this->filters)
            ->orderBy('tanggal')
            ->orderBy('jam_masuk');
    }

    public function headings(): array
    {
        return ['Tanggal', 'NIS', 'Nama', 'Kelas', 'Keperluan', 'Metode Check-in', 'Jam Masuk', 'Jam Keluar', 'Durasi'];
    }

    public function map($row): array
    {
        return [
            $row->tanggal->format('d/m/Y'),
            $row->siswa->nisn ?? '-',
            $row->siswa->nama ?? '-',
            $row->siswa->kelas ?? '-',
            $row->keperluan,
            $row->metode,
            substr($row->jam_masuk, 0, 5),
            $row->jam_keluar ? substr($row->jam_keluar, 0, 5) : '-',
            $row->durasi ?? '-',
        ];
    }
}