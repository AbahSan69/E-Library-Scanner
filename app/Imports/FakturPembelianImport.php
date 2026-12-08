<?php

namespace App\Imports;

use App\Models\Buku;
use App\Models\FakturPembelian;
use App\Services\PengadaanBukuService;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

/**
 * Format: 1 baris = 1 item buku. Baris dengan no_faktur sama digabung jadi satu faktur.
 * Kolom: no_faktur, tanggal, supplier, sumber_dana, catatan, kode_buku, qty, harga
 *
 * All-or-nothing: kalau ada satu error, TIDAK ADA faktur yang disimpan.
 */
class FakturPembelianImport implements ToCollection, WithHeadingRow
{
    public array $errors = [];
    public int $jumlahFaktur = 0;
    public int $jumlahItem = 0;

    public function __construct(private PengadaanBukuService $service)
    {
    }

    public function collection(Collection $rows)
    {
        $grup = [];

        foreach ($rows as $i => $row) {
            $baris = $i + 2; // baris 1 = heading

            if ($row->filter(fn ($v) => filled($v))->isEmpty()) {
                continue; // baris kosong
            }

            $no = $this->teks($row['no_faktur'] ?? null);
            if ($no === '') {
                $this->errors[] = "Baris {$baris}: no_faktur kosong.";
                continue;
            }
            if (stripos($no, 'CONTOH') === 0) {
                continue; // baris contoh dari template dilewati
            }

            $tanggal  = $this->tanggal($row['tanggal'] ?? null);
            $supplier = $this->teks($row['supplier'] ?? null);
            $sumber   = $this->sumberDana($row['sumber_dana'] ?? null);
            $kode     = $this->teks($row['kode_buku'] ?? null);
            $qty      = $this->angka($row['qty'] ?? null);
            $harga    = $this->angka($row['harga'] ?? null);

            $salah = [];
            if (!$tanggal)             $salah[] = 'tanggal tidak valid (pakai YYYY-MM-DD atau DD/MM/YYYY)';
            if ($supplier === '')      $salah[] = 'supplier kosong';
            if (!$sumber)              $salah[] = 'sumber_dana harus salah satu dari: ' . implode(', ', FakturPembelian::SUMBER_DANA);
            if ($kode === '')          $salah[] = 'kode_buku kosong';
            if ($qty === null || $qty < 1)     $salah[] = 'qty harus bilangan bulat >= 1';
            if ($harga === null || $harga < 0) $salah[] = 'harga harus bilangan bulat >= 0';

            if ($salah) {
                $this->errors[] = "Baris {$baris}: " . implode('; ', $salah) . '.';
                continue;
            }

            if (!isset($grup[$no])) {
                $grup[$no] = [
                    'header' => [
                        'no_faktur'   => $no,
                        'tanggal'     => $tanggal,
                        'supplier'    => $supplier,
                        'sumber_dana' => $sumber,
                        'catatan'     => $this->teks($row['catatan'] ?? null) ?: null,
                    ],
                    'baris_awal' => $baris,
                    'items'      => [],
                ];
            } else {
                $h = $grup[$no]['header'];
                if ($h['tanggal'] !== $tanggal || $h['supplier'] !== $supplier || $h['sumber_dana'] !== $sumber) {
                    $this->errors[] = "Baris {$baris}: tanggal/supplier/sumber_dana berbeda dari baris {$grup[$no]['baris_awal']} untuk faktur {$no}.";
                    continue;
                }
            }

            $grup[$no]['items'][] = ['kode' => $kode, 'qty' => $qty, 'harga' => $harga, 'baris' => $baris];
        }

        if (empty($grup) && empty($this->errors)) {
            $this->errors[] = 'Tidak ada data faktur yang bisa diimpor (file kosong atau hanya baris contoh).';
        }

        // faktur yang sudah tercatat
        $nomor = collect($grup)->pluck('header.no_faktur')->map(fn ($n) => (string) $n)->all();
        $sudahAda = FakturPembelian::whereIn('no_faktur', $nomor)->pluck('no_faktur')->map(fn ($n) => (string) $n)->all();
        foreach ($grup as $g) {
            if (in_array((string) $g['header']['no_faktur'], $sudahAda, true)) {
                $this->errors[] = "Faktur {$g['header']['no_faktur']} sudah tercatat.";
            }
        }

        // cocokkan kode buku (kode_buku atau no_barcode)
        $kodeList = collect($grup)->pluck('items')->flatten(1)->pluck('kode')->unique()->values();
        $peta = [];
        if ($kodeList->isNotEmpty()) {
            Buku::whereIn('kode_buku', $kodeList)->orWhereIn('no_barcode', $kodeList)->get()
                ->each(function ($b) use (&$peta) {
                    if ($b->kode_buku)  $peta[(string) $b->kode_buku]  = $b;
                    if ($b->no_barcode) $peta[(string) $b->no_barcode] = $b;
                });
        }
        foreach ($grup as $g) {
            foreach ($g['items'] as $it) {
                if (!isset($peta[(string) $it['kode']])) {
                    $this->errors[] = "Baris {$it['baris']}: kode buku '{$it['kode']}' tidak ditemukan di katalog.";
                }
            }
        }

        if ($this->errors) {
            return; // batalkan semuanya
        }

        DB::transaction(function () use ($grup, $peta) {
            foreach ($grup as $g) {
                $items = array_map(fn ($it) => [
                    'buku'  => $peta[(string) $it['kode']],
                    'qty'   => $it['qty'],
                    'harga' => $it['harga'],
                ], $g['items']);

                $this->service->simpanFaktur($g['header'], $items);
                $this->jumlahFaktur++;
                $this->jumlahItem += count($items);
            }
        });
    }

    private function teks($v): string
    {
        if (is_float($v)) {
            $v = number_format($v, 0, '', ''); // hindari 9.78E+12 pada barcode angka
        }
        return trim((string) $v);
    }

    private function angka($v): ?int
    {
        if (is_string($v)) {
            $v = trim($v);
        }
        if ($v === null || $v === '' || !is_numeric($v)) {
            return null;
        }
        return floor((float) $v) == (float) $v ? (int) $v : null;
    }

    private function tanggal($v): ?string
    {
        if ($v === null || $v === '') {
            return null;
        }

        try {
            if (is_numeric($v)) { // serial tanggal Excel
                return Carbon::instance(ExcelDate::excelToDateTimeObject($v))->format('Y-m-d');
            }

            $v = trim((string) $v);

            if (preg_match('#^(\d{1,2})[/-](\d{1,2})[/-](\d{4})$#', $v, $m)) {
                return Carbon::createFromDate((int) $m[3], (int) $m[2], (int) $m[1])->format('Y-m-d');
            }

            $d = Carbon::createFromFormat('Y-m-d', $v);
            return $d->format('Y-m-d') === $v ? $v : null; // tolak 2026-02-31 dst.
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function sumberDana($v): ?string
    {
        $v = mb_strtolower($this->teks($v));
        foreach (FakturPembelian::SUMBER_DANA as $sd) {
            if (mb_strtolower($sd) === $v) {
                return $sd;
            }
        }
        return null;
    }
}