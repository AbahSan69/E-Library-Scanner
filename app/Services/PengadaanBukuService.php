<?php

namespace App\Services; // simpan sebagai app/Services/PengadaanBukuService.php

use App\Models\Buku;
use App\Models\FakturPembelian;
use Illuminate\Support\Facades\DB;

class PengadaanBukuService
{
    /**
     * Modal "Catat Pengadaan": 1 faktur, banyak item.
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
     * - no_faktur diisi  -> faktur dibuat/dipakai, stok masuk lewat faktur
     * - no_faktur kosong -> stok langsung diisi (buku lama / hibah tanpa faktur)
     * Judul + pengarang yang sudah ada akan ditolak oleh hook saving() di model Buku.
     */
    public function tambahJudulBaru(array $data): Buku
    {
        return DB::transaction(function () use ($data) {
            $pakaiFaktur = !empty($data['no_faktur']);

            $buku = Buku::create([
                'no_barcode'    => 'temp', // ditimpa EAN-13 oleh hook created() di model Buku
                'kode_buku'    => $data['kode_buku'] ?: Buku::kodeBerikutnya(),
                'isbn'         => $data['isbn'] ?? null,
                'judul'        => $data['judul'],
                'pengarang'    => $data['pengarang'] ?? null,
                'penerbit'     => $data['penerbit'] ?? null,
                'tahun_terbit' => $data['tahun_terbit'] ?? null,
                'lokasi_rak'   => $data['lokasi_rak'],
                'kategori_id'  => $data['kategori_id'] ?: null,
                'stok'         => 0, // diisi di bawah (lewat faktur atau langsung)
                'status'       => 'Tersedia',
            ]);

            if ($pakaiFaktur) {
                // Kalau no_faktur sudah ada, item ditambahkan ke faktur itu
                $faktur = FakturPembelian::firstOrCreate(
                    ['no_faktur' => $data['no_faktur']],
                    [
                        'tanggal'     => $data['tanggal_pembelian'],
                        'sumber_dana' => $data['sumber_dana'],
                        'total'       => 0,
                    ]
                );

                $this->tambahItem($faktur, $buku, (int) $data['stok'], (int) $data['harga']);
                $this->hitungTotal($faktur);
            } else {
                Buku::whereKey($buku->id)->update(['stok' => (int) $data['stok']]);
            }

            return $buku->refresh();
        });
    }

    /** Hapus faktur + kembalikan stok (tidak sampai minus). */
    public function hapusFaktur(FakturPembelian $faktur): void
    {
        DB::transaction(function () use ($faktur) {
            foreach ($faktur->details as $d) {
                Buku::whereKey($d->buku_id)->update([
                    'stok' => DB::raw('GREATEST(stok - ' . (int) $d->qty . ', 0)'),
                ]);
            }
            $faktur->delete(); // detail ikut terhapus (cascade)
        });
    }

    private function tambahItem(FakturPembelian $faktur, Buku $buku, int $qty, int $harga): void
    {
        $faktur->details()->create([
            'buku_id'  => $buku->id,
            'qty'      => $qty,
            'harga'    => $harga,
            'subtotal' => $qty * $harga,
        ]);

        // increment() = UPDATE langsung, tidak memicu hook saving() (cek duplikat judul)
        Buku::whereKey($buku->id)->increment('stok', $qty);
    }

    private function hitungTotal(FakturPembelian $faktur): void
    {
        $faktur->update(['total' => $faktur->details()->sum('subtotal')]);
    }
}