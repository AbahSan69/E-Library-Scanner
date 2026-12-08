<?php

namespace App\Exports;

use App\Models\Siswa;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

class SiswaDirectoryExport implements FromQuery, WithHeadings, WithMapping, WithColumnFormatting, ShouldAutoSize
{
    protected int $rowNumber = 0;

    public function __construct(
        protected ?string $q = null,
        protected ?string $kelas = null,
        protected ?string $status = null,
        protected bool $includeArchived = false
    ) {
    }

    public function query()
    {
        $query = $this->includeArchived ? Siswa::withTrashed() : Siswa::query();

        if ($this->q !== null && trim($this->q) !== '') {
            $term = trim($this->q);
            $query->where(function ($w) use ($term) {
                $w->where('nama', 'like', "%{$term}%")
                  ->orWhere('nisn', 'like', "%{$term}%")
                  ->orWhere('nis', 'like', "%{$term}%")
                  ->orWhere('barcode', 'like', "%{$term}%")
                  ->orWhere('kelas', 'like', "%{$term}%");
            });
        }

        if ($this->kelas !== null && trim($this->kelas) !== '') {
            $query->where('kelas', trim($this->kelas));
        }

        if ($this->status !== null && isset(Siswa::statusList()[$this->status])) {
            $query->where('status', $this->status);
        }

        return $query->orderBy('kelas')->orderBy('nama');
    }

    public function headings(): array
    {
        return [
            'No',
            'NIS',
            'NISN',
            'Kode Barcode Kartu',
            'Nama Lengkap',
            'Kelas / Rombel',
            'Jenis Kelamin',
            'Tanggal Lahir',
            'No. HP',
            'Alamat',
            'Status Keanggotaan',
            'Tahun Lulus',
        ];
    }

    public function map($siswa): array
    {
        $this->rowNumber++;

        return [
            $this->rowNumber,
            $siswa->nis ?: '-',
            $siswa->nisn,
            $siswa->kode_kartu,
            $siswa->nama,
            $siswa->kelas,
            $siswa->jenis_kelamin === 'L' ? 'Laki-laki' : ($siswa->jenis_kelamin === 'P' ? 'Perempuan' : '-'),
            $siswa->tanggal_lahir ?: '-',
            $siswa->no_hp ?: '-',
            $siswa->alamat ?: '-',
            $siswa->status_label . ($siswa->trashed() ? ' (Diarsipkan)' : ''),
            $siswa->tahun_lulus ?: '-',
        ];
    }

    public function columnFormats(): array
    {
        return [
            'B' => NumberFormat::FORMAT_TEXT,
            'C' => NumberFormat::FORMAT_TEXT,
            'D' => NumberFormat::FORMAT_TEXT,
            'I' => NumberFormat::FORMAT_TEXT,
        ];
    }
}
