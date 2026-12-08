<?php

namespace App\Imports;

use App\Models\Siswa;
use Carbon\Carbon;
use Illuminate\Support\Facades\Validator;
use Maatwebsite\Excel\Concerns\Importable;
use Maatwebsite\Excel\Concerns\OnEachRow;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Row;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

/**
 * Import data siswa secara idempoten (upsert berdasarkan NISN / NIS),
 * membaca per chunk agar hemat memori, dan mencatat detail error per baris.
 */
class SiswaImport implements OnEachRow, WithHeadingRow, WithChunkReading
{
    use Importable;

    public int $insertedCount = 0;
    public int $updatedCount  = 0;
    public int $failedCount   = 0;

    /** @var array<int, string> */
    public array $rowErrors = [];

    public function chunkSize(): int
    {
        return 250;
    }

    public function onRow(Row $row): void
    {
        $this->processRowArray((int) $row->getIndex(), $row->toArray());
    }

    /**
     * Streaming reader untuk file .csv (mendukung delimiter ',' maupun ';' serta UTF-8 BOM).
     */
    public function importCsvFile(string $filePath): void
    {
        $handle = fopen($filePath, 'rb');
        if ($handle === false) {
            throw new \RuntimeException('Tidak dapat membaca file CSV yang diunggah.');
        }

        try {
            $firstLine = fgets($handle);
            if ($firstLine === false) {
                return;
            }

            // Bersihkan UTF-8 BOM bila ada
            $firstLine = preg_replace('/^\xEF\xBB\xBF/', '', $firstLine);
            $delimiter = (substr_count($firstLine, ';') > substr_count($firstLine, ',')) ? ';' : ',';

            $rawHeaders = str_getcsv($firstLine, $delimiter);
            $headers = array_map(function ($h) {
                return strtolower(trim(preg_replace('/[^a-zA-Z0-9]+/', '_', (string) $h), '_'));
            }, $rawHeaders);

            $rowIndex = 1;
            while (($cols = fgetcsv($handle, 0, $delimiter)) !== false) {
                $rowIndex++;
                if ($cols === [null]) {
                    continue;
                }
                $assoc = [];
                foreach ($headers as $i => $key) {
                    if ($key !== '') {
                        $assoc[$key] = $cols[$i] ?? null;
                    }
                }
                $this->processRowArray($rowIndex, $assoc);
            }
        } finally {
            fclose($handle);
        }
    }

    /**
     * Pembaca chunk hemat memori untuk file .xlsx / .xls (250 baris per chunk)
     * agar penghitung hasil impor & daftar error baris tetap akurat dalam satu instance.
     */
    /**
     * Entry point aman lintas OS (termasuk Windows UploadedFile / Testing\File) untuk .csv, .xlsx, dan .xls.
     */
    public function importUploadedFile(\Illuminate\Http\UploadedFile $file): void
    {
        $ext = strtolower((string) $file->getClientOriginalExtension());
        $tmpDir = storage_path('framework/cache/laravel-excel');
        if (!is_dir($tmpDir)) {
            @mkdir($tmpDir, 0775, true);
        }

        $cleanExt = in_array($ext, ['csv', 'xls', 'xlsx'], true) ? $ext : 'xlsx';
        $workPath = $tmpDir . DIRECTORY_SEPARATOR . 'siswa_import_' . uniqid('', true) . '.' . $cleanExt;

        if (property_exists($file, 'tempFile') && is_resource($file->tempFile)) {
            rewind($file->tempFile);
            $bytes = stream_get_contents($file->tempFile);
            file_put_contents($workPath, $bytes === false ? '' : $bytes);
        } else {
            copy($file->getRealPath(), $workPath);
        }

        try {
            if ($cleanExt === 'csv') {
                $this->importCsvFile($workPath);
            } else {
                $this->readSpreadsheetChunks($workPath, $cleanExt);
            }
        } finally {
            @unlink($workPath);
        }
    }

    public function importSpreadsheetFile(string $filePath, string $ext = 'xlsx'): void
    {
        $tmpDir = storage_path('framework/cache/laravel-excel');
        if (!is_dir($tmpDir)) {
            @mkdir($tmpDir, 0775, true);
        }
        $cleanExt = strtolower($ext) === 'xls' ? 'xls' : 'xlsx';
        $workPath = $tmpDir . '/siswa_import_' . uniqid('', true) . '.' . $cleanExt;
        file_put_contents($workPath, file_get_contents($filePath));

        try {
            $this->readSpreadsheetChunks($workPath, $cleanExt);
        } finally {
            @unlink($workPath);
        }
    }

    protected function readSpreadsheetChunks(string $filePath, string $ext): void
    {
        $readerType = $ext === 'xls' ? 'Xls' : 'Xlsx';
        $reader     = \PhpOffice\PhpSpreadsheet\IOFactory::createReader($readerType);
        $reader->setReadDataOnly(true);

        $info = $reader->listWorksheetInfo($filePath);
        if (empty($info)) {
            return;
        }

        $totalRows = (int) ($info[0]['totalRows'] ?? 0);
        if ($totalRows < 2) {
            return;
        }

        $chunkSize = $this->chunkSize();
        $headers   = [];

        for ($startRow = 1; $startRow <= $totalRows; $startRow += $chunkSize) {
            $endRow = min($totalRows, $startRow + $chunkSize - 1);

            $filter = new class($startRow, $endRow) implements \PhpOffice\PhpSpreadsheet\Reader\IReadFilter {
                public function __construct(private int $start, private int $end) {}
                public function readCell($columnAddress, $row, $worksheetName = ''): bool
                {
                    return $row === 1 || ($row >= $this->start && $row <= $this->end);
                }
            };

            $reader->setReadFilter($filter);
            $spreadsheet = $reader->load($filePath);
            $sheet       = $spreadsheet->getSheet(0);

            if (empty($headers)) {
                $headerRow = $sheet->rangeToArray('A1:' . $sheet->getHighestColumn() . '1', null, true, false)[0] ?? [];
                $headers = array_map(function ($h) {
                    return strtolower(trim(preg_replace('/[^a-zA-Z0-9]+/', '_', (string) $h), '_'));
                }, $headerRow);
            }

            $firstDataRow = max(2, $startRow);
            for ($r = $firstDataRow; $r <= $endRow; $r++) {
                $vals = $sheet->rangeToArray('A' . $r . ':' . $sheet->getHighestColumn() . $r, null, true, false)[0] ?? [];
                $assoc = [];
                foreach ($headers as $idx => $key) {
                    if ($key !== '') {
                        $assoc[$key] = $vals[$idx] ?? null;
                    }
                }
                $this->processRowArray($r, $assoc);
            }

            $spreadsheet->disconnectWorksheets();
            unset($spreadsheet);
        }
    }

    public function processRowArray(int $rowIndex, array $raw): void
    {

        // Lewati baris yang seluruhnya kosong
        $hasData = false;
        foreach ($raw as $val) {
            if ($val !== null && trim((string) $val) !== '') {
                $hasData = true;
                break;
            }
        }
        if (!$hasData) {
            return;
        }

        $nisn = $this->cleanCode($raw['nisn'] ?? null);
        $nis  = $this->cleanCode($raw['nis'] ?? null);

        // Lewati baris contoh template bila belum dihapus petugas ("1234567890" + "Budi Santoso")
        $nama = trim((string) ($raw['nama'] ?? $raw['nama_lengkap'] ?? ''));
        $kelas = trim((string) ($raw['kelas'] ?? $raw['rombel'] ?? ''));

        $jkRaw = strtolower(trim((string) ($raw['jenis_kelamin'] ?? $raw['jk'] ?? '')));
        $jk = match ($jkRaw) {
            'l', 'laki-laki', 'laki laki', 'pria', 'male' => 'L',
            'p', 'perempuan', 'wanita', 'female'          => 'P',
            default                                       => null,
        };

        $tglRaw = $raw['tanggal_lahir'] ?? null;
        $tglParsed = $this->parseDate($tglRaw);
        $tglInvalid = ($tglRaw !== null && trim((string) $tglRaw) !== '' && $tglParsed === null);

        if ($tglInvalid) {
            $this->failedCount++;
            $this->rowErrors[] = "Baris {$rowIndex}: Format tanggal_lahir '{$tglRaw}' tidak dikenali (gunakan YYYY-MM-DD atau DD/MM/YYYY).";
            return;
        }

        $payload = [
            'nis'           => $nis !== '' ? $nis : null,
            'nisn'          => $nisn,
            'nama'          => $nama,
            'kelas'         => $kelas,
            'jenis_kelamin' => $jk,
            'tanggal_lahir' => $tglParsed,
            'alamat'        => trim((string) ($raw['alamat'] ?? '')) ?: '-',
            'no_hp'         => $this->cleanCode($raw['no_hp'] ?? null) ?: '-',
            'status'        => Siswa::normalisasiStatus($raw['status'] ?? 'active'),
        ];

        $validator = Validator::make($payload, [
            'nis'           => 'nullable|string|max:25',
            'nisn'          => 'required|regex:/^[0-9A-Za-z\-]{4,12}$/',
            'nama'          => 'required|string|max:100',
            'kelas'         => 'required|string|max:100',
            'jenis_kelamin' => 'required|in:L,P',
            'tanggal_lahir' => 'nullable|date',
            'alamat'        => 'nullable|string|max:100',
            'no_hp'         => 'nullable|string|max:30',
        ], [
            'nisn.required'          => 'NISN wajib diisi.',
            'nisn.regex'             => 'NISN harus 4–12 karakter angka/huruf.',
            'nama.required'          => 'Nama siswa wajib diisi.',
            'kelas.required'         => 'Kelas/rombel wajib diisi.',
            'jenis_kelamin.required' => 'Jenis kelamin wajib L atau P.',
            'jenis_kelamin.in'       => 'Jenis kelamin harus L atau P.',
        ]);

        if ($validator->fails()) {
            $this->failedCount++;
            $this->rowErrors[] = "Baris {$rowIndex} (" . ($nama ?: ($nisn ?: 'Tanpa Nama')) . '): ' . implode(' ', $validator->errors()->all());
            return;
        }

        // Upsert idempoten berdasarkan NISN (prioritas utama) atau NIS
        $existing = Siswa::withTrashed()->where('nisn', $payload['nisn'])->first();
        if (!$existing && $payload['nis']) {
            $existing = Siswa::withTrashed()->where('nis', $payload['nis'])->first();
        }

        $barcodeInput = trim((string) ($raw['barcode'] ?? ''));

        if ($existing) {
            // Cek konflik nisn bila di-match lewat nis
            $conflictNisn = Siswa::withTrashed()
                ->where('nisn', $payload['nisn'])
                ->where('id', '!=', $existing->id)
                ->exists();

            if ($conflictNisn) {
                $this->failedCount++;
                $this->rowErrors[] = "Baris {$rowIndex}: NISN '{$payload['nisn']}' sudah dipakai siswa lain.";
                return;
            }

            if ($existing->trashed() && $payload['status'] === 'active') {
                $existing->restore();
            }

            $existing->fill($payload);
            if ($barcodeInput !== '' && $barcodeInput !== $existing->barcode) {
                $dupBc = Siswa::withTrashed()->where('barcode', $barcodeInput)->where('id', '!=', $existing->id)->exists();
                if (!$dupBc) {
                    $existing->barcode = $barcodeInput;
                }
            } elseif (empty($existing->barcode)) {
                $existing->barcode = Siswa::generateUniqueBarcode($payload['nis'], $payload['nisn'], $existing->id);
            }

            $existing->save();
            $this->updatedCount++;
            return;
        }

        $barcode = $barcodeInput !== '' && !Siswa::withTrashed()->where('barcode', $barcodeInput)->exists()
            ? $barcodeInput
            : Siswa::generateUniqueBarcode($payload['nis'], $payload['nisn']);

        Siswa::create(array_merge($payload, [
            'barcode' => $barcode,
        ]));

        $this->insertedCount++;
    }

    protected function cleanCode($value): string
    {
        if ($value === null) {
            return '';
        }
        if (is_float($value) || is_int($value)) {
            return number_format((float) $value, 0, '', '');
        }
        return trim((string) $value);
    }

    protected function parseDate($value): ?string
    {
        if ($value === null || trim((string) $value) === '' || trim((string) $value) === '-') {
            return null;
        }

        if (is_numeric($value)) {
            try {
                return Carbon::instance(ExcelDate::excelToDateTimeObject((float) $value))->format('Y-m-d');
            } catch (\Throwable $e) {
                return null;
            }
        }

        $text = trim((string) $value);

        // Format YYYY-MM-DD
        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $text, $m)) {
            if (checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
                return sprintf('%04d-%02d-%02d', (int) $m[1], (int) $m[2], (int) $m[3]);
            }
            return null;
        }

        // Format DD/MM/YYYY atau DD-MM-YYYY
        if (preg_match('#^(\d{1,2})[/-](\d{1,2})[/-](\d{4})$#', $text, $m)) {
            if (checkdate((int) $m[2], (int) $m[1], (int) $m[3])) {
                return sprintf('%04d-%02d-%02d', (int) $m[3], (int) $m[2], (int) $m[1]);
            }
            return null;
        }

        // Format teks Bahasa Indonesia (mis. "08 JUNI 2010" atau "Bandung, 08 Juni 2010")
        $upper = strtoupper($text);
        if (preg_match('/(\d{1,2})\s+(JANUARI|FEBRUARI|MARET|APRIL|MEI|JUNI|JULI|AGUSTUS|SEPTEMBER|OKTOBER|NOVEMBER|DESEMBER)\s+(\d{4})/', $upper, $match)) {
            $bulanMap = [
                'JANUARI' => 1, 'FEBRUARI' => 2, 'MARET' => 3, 'APRIL' => 4,
                'MEI' => 5, 'JUNI' => 6, 'JULI' => 7, 'AGUSTUS' => 8,
                'SEPTEMBER' => 9, 'OKTOBER' => 10, 'NOVEMBER' => 11, 'DESEMBER' => 12,
            ];
            $m = $bulanMap[$match[2]];
            $d = (int) $match[1];
            $y = (int) $match[3];
            return checkdate($m, $d, $y) ? sprintf('%04d-%02d-%02d', $y, $m, $d) : null;
        }

        return null;
    }
}
