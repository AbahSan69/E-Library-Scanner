<?php

namespace App\Services;

use App\Enums\CollectionType;
use App\Models\BookCopy;
use App\Models\Buku;
use App\Models\FakturPembelian;
use Illuminate\Support\Facades\DB;

class PengadaanBukuService
{
    public function __construct(protected StockLedgerService $ledger)
    {
    }

    /**
     * Modal "Catat Pengadaan": 1 faktur, banyak item (bisa campuran bacaan & paket).
     * $items = [['buku' => Buku, 'qty' => int, 'harga' => int], ...]
     */
    public function simpanFaktur(array $header, array $items): FakturPembelian
    {
        return DB::transaction(function () use ($header, $items) {
            $faktur = FakturPembelian::create([
                'no_faktur'   => $header['no_faktur'],
                'tanggal'     => $header['tanggal'],
                'supplier'    => $header['supplier'] ?? null,
                'sumber_dana' => $header['sumber_dana'],
                'catatan'     => $header['catatan'] ?? null,
                'total'       => 0,
            ]);

            foreach ($items as $item) {
                $this->tambahItem($faktur, $item['buku'], (int) $item['qty'], (int) $item['harga']);
            }

            $this->hitungTotal($faktur);

            return $faktur;
        });
    }

    /**
     * Modal "Tambah Judul Baru".
     * - no_faktur diisi  -> faktur dibuat/dipakai, stok masuk lewat faktur & StockLedgerService
     * - no_faktur kosong -> stok dicatat sebagai saldo awal lewat StockLedgerService
     */
    public function tambahJudulBaru(array $data): Buku
    {
        return DB::transaction(function () use ($data) {
            $pakaiFaktur = !empty($data['no_faktur']);
            $synced = Buku::resolveCategorySync(
                !empty($data['kategori_id']) ? (int) $data['kategori_id'] : null,
                $data['collection_type'] ?? null
            );
            $kodeInput = trim((string) ($data['kode_buku'] ?? ''));

            $buku = Buku::create([
                'no_barcode'      => 'temp', // barcode khusus EAN-13 oleh hook created()
                'kode_buku'       => $kodeInput !== '' ? $kodeInput : null,
                'isbn'            => $data['isbn'] ?? null,
                'judul'           => $data['judul'],
                'pengarang'       => $data['pengarang'] ?? null,
                'penerbit'        => $data['penerbit'] ?? null,
                'tahun_terbit'    => $data['tahun_terbit'] ?? null,
                'lokasi_rak'      => $data['lokasi_rak'],
                'kategori_id'     => $synced['kategori_id'],
                'sub_kategori'    => $data['sub_kategori'] ?? null,
                'collection_type' => $synced['collection_type'],
                'mapel'           => $data['mapel'] ?? null,
                'kelas_sasaran'   => $data['kelas_sasaran'] ?? null,
                'stok'            => 0,
                'stok_tercatat'   => 0,
                'status'          => 'Tersedia',
            ]);

            $qty = max(0, (int) ($data['stok'] ?? 0));

            if ($pakaiFaktur && $qty > 0) {
                $faktur = FakturPembelian::firstOrCreate(
                    ['no_faktur' => $data['no_faktur']],
                    [
                        'tanggal'     => $data['tanggal_pembelian'],
                        'sumber_dana' => $data['sumber_dana'],
                        'total'       => 0,
                    ]
                );

                $this->tambahItem($faktur, $buku, $qty, (int) ($data['harga'] ?? 0));
                $this->hitungTotal($faktur);
            } elseif ($qty > 0) {
                $this->ledger->recordInitialStock(
                    $buku,
                    $qty,
                    auth()->id(),
                    'Saldo awal judul baru',
                    "init:title:{$buku->id}"
                );
            }

            return $buku->refresh();
        });
    }

    /** Hapus faktur + kembalikan stok lewat StockLedgerService (atau fallback aman untuk data lama). */
    public function hapusFaktur(FakturPembelian $faktur): void
    {
        DB::transaction(function () use ($faktur) {
            $faktur->loadMissing('details.buku');

            foreach ($faktur->details as $d) {
                if ($d->buku && BookCopy::where('source_invoice_line_id', $d->id)->exists()) {
                    $this->ledger->reverseProcurementLine(
                        $d->buku,
                        (int) $faktur->id,
                        (int) $d->id,
                        "Pembatalan faktur {$faktur->no_faktur}",
                        auth()->id()
                    );
                } else {
                    Buku::whereKey($d->buku_id)->update([
                        'stok'          => DB::raw('GREATEST(stok - ' . (int) $d->qty . ', 0)'),
                        'stok_tercatat' => DB::raw('GREATEST(stok_tercatat - ' . (int) $d->qty . ', 0)'),
                    ]);
                }
            }

            $faktur->delete();
        });
    }

    private function tambahItem(FakturPembelian $faktur, Buku $buku, int $qty, int $harga): void
    {
        $detail = $faktur->details()->create([
            'buku_id'  => $buku->id,
            'qty'      => $qty,
            'harga'    => $harga,
            'subtotal' => $qty * $harga,
        ]);

        $this->ledger->receiveProcurementCopies(
            $buku,
            $qty,
            (int) $faktur->id,
            (int) $detail->id,
            auth()->id(),
            $faktur->tanggal ? $faktur->tanggal->toDateString() : now()->toDateString()
        );
    }

    private function hitungTotal(FakturPembelian $faktur): void
    {
        $faktur->update(['total' => $faktur->details()->sum('subtotal')]);
    }
}
