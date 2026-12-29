<?php

namespace App\Imports;

use App\Enums\CollectionType;
use App\Models\Buku;
use App\Services\StockLedgerService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\Importable;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithCalculatedFormulas;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

class BukuImport implements ToCollection, WithHeadingRow, WithCalculatedFormulas
{
    use Importable;

    public array $errors = [];
    public array $warnings = [];
    public int $jumlahMasuk = 0;

    public function collection(Collection $rows)
    {
        $validRows = [];
        $seenKeys  = [];
        $seenCodes = [];
        $seenIsbns = [];

        foreach ($rows as $i => $row) {
            $baris = $i + 2; // baris 1 = heading

            if ($row->filter(fn ($v) => filled($v))->isEmpty()) {
                continue;
            }

            $kodeBuku = $this->teks($row['kode_buku'] ?? ($row['no_barcode'] ?? null));
            $isbn     = $this->teks($row['isbn'] ?? null);
            $judul    = $this->teks($row['judul'] ?? null);
            $pengarang = $this->teks($row['pengarang'] ?? null) ?: '-';
            $penerbit = $this->teks($row['penerbit'] ?? null) ?: null;
            $tahun    = $this->teks($row['tahun_terbit'] ?? null) ?: null;
            $rawKat   = $this->teks($row['kategori'] ?? ($row['collection_type'] ?? ($row['jenis'] ?? null)));
            $subKat   = $this->teks($row['sub_kategori'] ?? null) ?: null;
            $mapel    = $this->teks($row['mapel'] ?? null) ?: null;
            $kelas    = $this->teks($row['kelas_sasaran'] ?? null) ?: null;
            $rak      = $this->teks($row['lokasi_rak'] ?? null) ?: '-';
            $stokRaw  = $row['stok'] ?? 1;

            $rowErrors = [];
            if ($judul === '') {
                $rowErrors[] = 'judul wajib diisi';
            }

            $collectionType = $this->parseKategori($rawKat);
            if ($collectionType === null) {
                $rowErrors[] = "kategori '{$rawKat}' tidak valid (wajib 'Buku Bacaan' atau 'Buku Paket')";
            }

            $stok = is_numeric($stokRaw) && floor((float) $stokRaw) == (float) $stokRaw ? (int) $stokRaw : null;
            if ($stok === null || $stok < 1) {
                $rowErrors[] = 'stok harus bilangan bulat >= 1';
            }

            if ($tahun !== null && !preg_match('/^\d{4}$/', $tahun)) {
                $rowErrors[] = 'tahun_terbit harus 4 digit angka';
            }

            if ($kodeBuku !== '') {
                if (isset($seenCodes[$kodeBuku])) {
                    $rowErrors[] = "kode_buku '{$kodeBuku}' duplikat dengan baris {$seenCodes[$kodeBuku]}";
                }
                $seenCodes[$kodeBuku] = $baris;
            }

            if ($isbn !== '') {
                if (isset($seenIsbns[$isbn])) {
                    $rowErrors[] = "isbn '{$isbn}' duplikat dengan baris {$seenIsbns[$isbn]}";
                }
                $seenIsbns[$isbn] = $baris;
            }

            if ($rowErrors) {
                $this->errors[] = "Baris {$baris}: " . implode('; ', $rowErrors) . '.';
                continue;
            }

            $comboKey = mb_strtolower($judul) . '|' . mb_strtolower($pengarang) . '|' . $collectionType;
            if (isset($seenKeys[$comboKey])) {
                $this->errors[] = "Baris {$baris}: buku '{$judul}' duplikat di dalam file (sama dengan baris {$seenKeys[$comboKey]}).";
                continue;
            }
            $seenKeys[$comboKey] = $baris;

            // Cek duplikat di database (mencegah import ulang file yang sama menduplikasi buku/stok)
            if ($kodeBuku !== '' && Buku::where('kode_buku', $kodeBuku)->orWhere('no_barcode', $kodeBuku)->exists()) {
                $this->warnings[] = "Baris {$baris}: kode buku '{$kodeBuku}' sudah ada di katalog (dilewati).";
                continue;
            }

            if ($isbn !== '' && Buku::where('isbn', $isbn)->exists()) {
                $this->warnings[] = "Baris {$baris}: ISBN '{$isbn}' sudah ada di katalog (dilewati).";
                continue;
            }

            $dupTitle = Buku::where('judul', $judul)
                ->where('pengarang', $pengarang)
                ->where('collection_type', $collectionType)
                ->exists();

            if ($dupTitle) {
                $katLabel = $collectionType === CollectionType::PAKET ? 'Buku Paket' : 'Buku Bacaan';
                $this->warnings[] = "Baris {$baris}: '{$judul}' ({$katLabel}) sudah ada di katalog (dilewati agar stok tidak dobel).";
                continue;
            }

            $validRows[] = [
                'kode_buku'       => $kodeBuku !== '' ? $kodeBuku : null,
                'no_barcode'      => 'temp',
                'isbn'            => $isbn !== '' ? $isbn : null,
                'judul'           => $judul,
                'pengarang'       => $pengarang,
                'penerbit'        => $penerbit,
                'tahun_terbit'    => $tahun,
                'lokasi_rak'      => $rak,
                'collection_type' => $collectionType,
                'sub_kategori'    => $subKat,
                'mapel'           => $mapel,
                'kelas_sasaran'   => $kelas,
                'stok_awal'       => $stok,
            ];
        }

        if ($this->errors) {
            return; // all-or-nothing jika ada baris yang error
        }

        if (empty($validRows) && empty($this->warnings)) {
            $this->errors[] = 'File import kosong atau tidak memiliki baris data.';
            return;
        }

        $ledger = app(StockLedgerService::class);
        DB::transaction(function () use ($validRows, $ledger) {
            foreach ($validRows as $data) {
                $stokAwal = $data['stok_awal'];
                unset($data['stok_awal']);

                $synced = Buku::resolveCategorySync(null, $data['collection_type']);
                $data['kategori_id']     = $synced['kategori_id'];
                $data['collection_type'] = $synced['collection_type'];
                $data['stok']            = 0;
                $data['stok_tercatat']   = 0;
                $data['status']          = 'Tersedia';

                $buku = Buku::create($data);

                if ($stokAwal > 0) {
                    $ledger->recordInitialStock(
                        $buku,
                        $stokAwal,
                        auth()->id(),
                        'Import Excel katalog buku',
                        "import:title:{$buku->id}"
                    );
                }

                $this->jumlahMasuk++;
            }
        });
    }

    private function parseKategori(string $raw): ?string
    {
        $norm = mb_strtolower(trim($raw));
        if (in_array($norm, ['buku bacaan', 'bacaan'], true)) {
            return CollectionType::BACAAN;
        }
        if (in_array($norm, ['buku paket', 'paket'], true)) {
            return CollectionType::PAKET;
        }
        return null;
    }

    private function teks($v): string
    {
        if (is_float($v)) {
            $v = number_format($v, 0, '', '');
        }
        return trim((string) $v);
    }
}
