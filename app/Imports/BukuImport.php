<?php

namespace App\Imports;

use App\Models\Buku;
use App\Services\StockLedgerService;
use Illuminate\Support\Facades\Validator;
use Maatwebsite\Excel\Concerns\ToModel;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\SkipsOnFailure;
use Maatwebsite\Excel\Concerns\SkipsOnError;
use Maatwebsite\Excel\Concerns\SkipsEmptyRows;
use Maatwebsite\Excel\Concerns\WithValidation;
use Maatwebsite\Excel\Concerns\Importable;
use Maatwebsite\Excel\Validators\Failure;
use Maatwebsite\Excel\Concerns\WithCalculatedFormulas;
use Throwable;

class BukuImport implements ToModel, WithHeadingRow, WithValidation,  WithCalculatedFormulas, SkipsOnFailure
{
    use Importable;

    public function model(array $row)
    {
        $exists = Buku::where('judul', $row['judul'] ?? null)
            ->where('pengarang', $row['pengarang'] ?? null)
            ->exists();

        if ($exists) {
            // Lewati baris ini, jangan return model
            return null;
        }

        $stokAwal = max(0, (int) ($row['stok'] ?? 1));
        $rawJenis = strtolower(trim((string) ($row['collection_type'] ?? $row['jenis'] ?? 'bacaan')));
        $collectionType = $rawJenis === 'paket' ? \App\Enums\CollectionType::PAKET : \App\Enums\CollectionType::BACAAN;

        $buku = Buku::create([
            'isbn'            => $row['isbn'] ?? null,
            'judul'           => $row['judul'],
            'pengarang'       => $row['pengarang'] ?? '-',
            'penerbit'        => $row['penerbit'] ?? null,
            'tahun_terbit'    => $row['tahun_terbit'] ?? null,
            'lokasi_rak'      => $row['lokasi_rak'] ?? null,
            'collection_type' => $collectionType,
            'mapel'           => $row['mapel'] ?? null,
            'kelas_sasaran'   => $row['kelas_sasaran'] ?? null,
            'stok'            => 0,
            'stok_tercatat'   => 0,
            'status'          => 'Tersedia',
        ]);

        if ($stokAwal > 0) {
            app(StockLedgerService::class)->recordInitialStock(
                $buku,
                $stokAwal,
                auth()->id(),
                'Import Excel katalog buku'
            );
        }

        return null;
    }

    public function rules(): array
    {
        return [
            '*.isbn'  => 'nullable|distinct|unique:buku,isbn',
            '*.judul' => 'required|string',
        ];
    }

    public function onFailure(Failure ...$failures)
    {
        // Kalau mau simpan error ke log atau tampilkan ke user
        // dd($failures);
    }

    public function onError(Throwable $e)
    {
        // Bisa tulis ke log
    }
}
