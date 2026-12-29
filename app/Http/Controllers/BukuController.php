<?php

namespace App\Http\Controllers;

use App\Enums\CollectionType;
use App\Enums\CopyStatus;
use App\Enums\PermissionKey;
use App\Enums\StockMutationType;
use App\Http\Requests\UpdateBukuRequest;
use App\Models\BookCopy;
use App\Models\BookDamageLog;
use App\Models\Buku;
use App\Models\FakturPembelian;
use App\Models\KategoriBuku;
use App\Models\StokPenyesuaian;
use App\Services\PengadaanBukuService;
use App\Services\StockLedgerService;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Response;
use Illuminate\Validation\Rule;
use Barryvdh\DomPDF\Facade\Pdf;
use Maatwebsite\Excel\Facades\Excel;
use App\Imports\BukuImport;
use Intervention\Image\ImageManagerStatic as Image;
use Milon\Barcode\DNS1D;
use App\Exports\BukuFormatExport;
use App\Exports\BukuKatalogExport;
use Exception;


class BukuController extends Controller
{
    public function index(Request $request)
    {
        $jenis   = trim((string) $request->query('jenis', ''));
        $kondisi = trim((string) $request->query('kondisi', ''));
        $query = Buku::filterKatalog($request->q, $request->kategori, $kondisi)
            ->when(in_array($jenis, CollectionType::values(), true), fn ($q) => $q->where('buku.collection_type', $jenis));

        $total_buku = (clone $query)->count();

        $buku = $query->with(['kategori', 'damageLogs' => fn ($q) => $q->with('siswa')->latest('id')->limit(5)])
            ->denganPengadaanTerakhir()
            ->withCount([
                'copies as tersedia_count'        => fn ($q) => $q->where('status', CopyStatus::TERSEDIA),
                'copies as dipinjam_count'        => fn ($q) => $q->where('status', CopyStatus::DIPINJAM),
                'copies as rusak_perbaikan_count' => fn ($q) => $q->where('status', CopyStatus::RUSAK_PERBAIKAN),
                'copies as rusak_berat_count'     => fn ($q) => $q->where('status', CopyStatus::RUSAK_BERAT),
                'copies as hilang_count'          => fn ($q) => $q->where('status', CopyStatus::HILANG),
                'copies as rusak_count'           => fn ($q) => $q->whereIn('status', [CopyStatus::RUSAK_PERBAIKAN, CopyStatus::RUSAK_BERAT]),
            ])
            ->orderBy('buku.id', 'desc')
            ->paginate(25);

        // agar parameter pencarian ikut di pagination
        $buku->appends($request->only('q', 'kategori', 'jenis', 'kondisi'));

        // tab faktur: halaman sendiri (faktur_page) supaya tidak bentrok dengan katalog
        $fakturQ = trim((string) $request->query('faktur_q', ''));
        $faktur = FakturPembelian::withCount('details')
            ->with('details.buku')
            ->when($fakturQ !== '', function ($q) use ($fakturQ) {
                $q->where(function ($w) use ($fakturQ) {
                    $w->where('no_faktur', 'like', "%{$fakturQ}%")
                      ->orWhere('supplier', 'like', "%{$fakturQ}%")
                      ->orWhere('sumber_dana', 'like', "%{$fakturQ}%")
                      ->orWhere('catatan', 'like', "%{$fakturQ}%")
                      ->orWhereHas('details.buku', fn ($b) => $b->where('judul', 'like', "%{$fakturQ}%")->orWhere('no_barcode', 'like', "%{$fakturQ}%"));
                });
            })
            ->orderByDesc('tanggal')->orderByDesc('id')
            ->paginate(10, ['*'], 'faktur_page')
            ->withQueryString()
            ->fragment('faktur');

        $jumlahKodeKosong = Buku::where(function ($q) {
            $q->whereNull('kode_buku')->orWhere('kode_buku', '')
              ->orWhereNull('no_barcode')->orWhere('no_barcode', '');
        })->count();

        return view('buku.buku', [
            'buku'                 => $buku,
            'jenis'                => $jenis,
            'kondisi'              => $kondisi,
            'total_buku'           => $total_buku,
            'total_eksemplar'      => Buku::sum('stok'),
            'total_bacaan'         => Buku::bacaan()->sum('stok'),
            'total_paket'          => Buku::paket()->sum('stok'),
            'total_rusak'          => BookCopy::whereIn('status', [CopyStatus::RUSAK_PERBAIKAN, CopyStatus::RUSAK_BERAT])->count(),
            'jumlah_kode_kosong'   => $jumlahKodeKosong,
            'kategori_list'        => KategoriBuku::orderBy('nama')->get(),
            'kode_buku_berikutnya' => Buku::kodeBerikutnya(),
            'faktur'               => $faktur,
            'total_faktur'         => $faktur->total(),
        ]);
    }


    public function simpan_buku(Request $request, PengadaanBukuService $service)
    {
        $validator = Validator::make($request->all(), [
            'kode_buku'         => 'nullable|string|max:50|unique:buku,kode_buku|unique:buku,no_barcode',
            'isbn'              => 'nullable|string|unique:buku,isbn',
            'judul'             => 'required|string',
            'pengarang'         => 'required|string',
            'penerbit'          => 'nullable|string',
            'tahun_terbit'      => 'nullable|digits:4',
            'lokasi_rak'        => 'required|string',
            'kategori_id'       => 'nullable|exists:kategori_buku,id',
            'sub_kategori'      => 'nullable|string|max:100',
            'collection_type'   => ['nullable', Rule::in(CollectionType::values())],
            'mapel'             => 'nullable|string|max:100',
            'kelas_sasaran'     => 'nullable|string|max:30',
            'stok'              => 'required|integer|min:1',
            // data pengadaan: wajib lengkap kalau no_faktur diisi
            'no_faktur'         => 'nullable|string|max:100',
            'harga'             => 'nullable|integer|min:0|required_with:no_faktur',
            'sumber_dana'       => ['nullable', Rule::in(FakturPembelian::SUMBER_DANA), 'required_with:no_faktur'],
            'tanggal_pembelian' => 'nullable|date|required_with:no_faktur',
        ]);

        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput();
        }

        // 🔎 Cek kombinasi judul + pengarang + jenis koleksi unik
        $synced = Buku::resolveCategorySync(
            $request->filled('kategori_id') ? (int) $request->input('kategori_id') : null,
            $request->input('collection_type')
        );
        $collectionType = $synced['collection_type'];
        $exists = Buku::where('judul', $request->judul)
            ->where('pengarang', $request->pengarang)
            ->where('collection_type', $collectionType)
            ->exists();

        if ($exists) {
            return back()
                ->with('toast_error', "Buku '{$request->judul}' oleh '{$request->pengarang}' sudah ada. Untuk menambah stok, catat lewat Faktur Pembelian.")
                ->withInput();
        }

        try {
            // transaksi + pembuatan faktur (kalau no_faktur diisi) ada di service;
            // barcode EAN13 dibuat oleh hook created() di model Buku
            $service->tambahJudulBaru($validator->validated());

            $route = ((int) optional(auth()->user())->role_id === 2) ? 'petugas.buku' : 'admin.buku';

            return redirect()->route($route)
                ->with('toast_success', 'Data berhasil ditambahkan!');
        } catch (Exception $e) {
            return redirect()->back()
                ->with('toast_error', 'Terjadi kesalahan: ' . $e->getMessage())
                ->withInput();
        }
    }


    public function edit_buku(UpdateBukuRequest $request)
    {
        $validated = $request->validated();

        DB::beginTransaction();

        try {
            $buku = Buku::findOrFail($validated['id']);

            $synced = Buku::resolveCategorySync(
                !empty($validated['kategori_id']) ? (int) $validated['kategori_id'] : null,
                $validated['collection_type'] ?? null
            );

            $updateData = [
                'kode_buku'       => !empty($validated['kode_buku']) ? trim((string) $validated['kode_buku']) : null,
                'isbn'            => $validated['isbn'] ?? null,
                'judul'           => $validated['judul'],
                'pengarang'       => $validated['pengarang'],
                'penerbit'        => $validated['penerbit'] ?? null,
                'tahun_terbit'    => $validated['tahun_terbit'] ?? null,
                'lokasi_rak'      => $validated['lokasi_rak'] ?? null,
                'kategori_id'     => $synced['kategori_id'],
                'sub_kategori'    => $validated['sub_kategori'] ?? null,
                'collection_type' => $synced['collection_type'],
                'mapel'           => $validated['mapel'] ?? null,
                'kelas_sasaran'   => $validated['kelas_sasaran'] ?? null,
                // stok & status sengaja tidak diubah langsung di sini: dikelola oleh StockLedgerService
            ];

            $buku->update($updateData);

            DB::commit();

            $route = ((int) optional(auth()->user())->role_id === 2) ? 'petugas.buku' : 'admin.buku';

            return redirect()->route($route)
                         ->with('toast_success', 'Data buku berhasil diperbarui!')
                         ->with('activeTab', 'akun');
        } catch (Exception $e) {
            DB::rollBack();
            return redirect()->back()
                         ->with('toast_error', 'Terjadi kesalahan saat menyimpan data: ' . $e->getMessage())
                         ->with('activeTab', 'akun');
        }
    }

    /** Aksi massal ubah kategori (sinkron kategori_id & collection_type dua arah). */
    public function bulkKategori(Request $request)
    {
        $data = $request->validate([
            'kategori_id' => ['required', 'exists:kategori_buku,id'],
            'selected'    => ['required', 'array', 'min:1'],
            'selected.*'  => ['integer', 'exists:buku,id'],
        ]);

        $synced = Buku::resolveCategorySync((int) $data['kategori_id'], null);

        $updated = 0;
        $skipped = [];

        foreach (Buku::whereIn('id', $data['selected'])->get() as $buku) {
            $dup = Buku::where('judul', $buku->judul)
                ->where('pengarang', $buku->pengarang)
                ->where('collection_type', $synced['collection_type'])
                ->where('id', '!=', $buku->id)
                ->exists();
            if ($dup) {
                $skipped[] = $buku->judul;
                continue;
            }
            $buku->update([
                'kategori_id'     => $synced['kategori_id'],
                'collection_type' => $synced['collection_type'],
            ]);
            $updated++;
        }

        $msg = "{$updated} buku berhasil dipindahkan ke kategori baru.";
        if ($skipped) {
            $msg .= ' Dilewati karena duplikat judul+pengarang di kategori tujuan: ' . implode(', ', $skipped);
        }

        return back()->with($skipped ? 'toast_warning' : 'toast_success', $msg);
    }

    /** Isi otomatis kode_buku = no_barcode (atau EAN-13 baru) untuk buku lama yang kode-nya masih kosong. */
    public function generateKodeKosong()
    {
        $count = 0;
        Buku::where(function ($q) {
            $q->whereNull('kode_buku')->orWhere('kode_buku', '')
              ->orWhereNull('no_barcode')->orWhere('no_barcode', '');
        })->chunkById(100, function ($books) use (&$count) {
            foreach ($books as $b) {
                $kode = trim((string) ($b->no_barcode ?: $b->kode_buku));
                if ($kode === '') {
                    $kode = generateEAN13($b->id);
                }
                Buku::whereKey($b->id)->update([
                    'kode_buku'  => $kode,
                    'no_barcode' => $kode,
                ]);
                $count++;
            }
        });

        return back()->with('toast_success', "{$count} buku lama berhasil dilengkapi kode buku / barcode-nya.");
    }

    /** Catat buku rusak dari halaman Katalog Buku (mengurangi stok tersedia via StockLedgerService). */
    public function catatRusak(Request $request, StockLedgerService $ledger)
    {
        $data = $request->validate([
            'buku_id'         => ['required', 'exists:buku,id'],
            'qty'             => ['required', 'integer', 'min:1'],
            'tanggal'         => ['required', 'date'],
            'jenis_kerusakan' => ['required', Rule::in([BookDamageLog::RINGAN_PERBAIKAN, BookDamageLog::BERAT_PERMANEN])],
            'siswa_id'        => ['nullable', 'exists:siswa,id'],
            'keterangan'      => ['required', 'string', 'max:255'],
        ]);

        try {
            DB::transaction(function () use ($data, $ledger) {
                $buku = Buku::whereKey($data['buku_id'])->lockForUpdate()->firstOrFail();
                $copies = BookCopy::where('title_id', $buku->id)
                    ->where('status', CopyStatus::TERSEDIA)
                    ->lockForUpdate()
                    ->orderBy('copy_number')
                    ->limit((int) $data['qty'])
                    ->get();

                if ($copies->count() < (int) $data['qty']) {
                    throw new \DomainException("Stok tersedia '{$buku->judul}' hanya {$copies->count()} eksemplar.");
                }

                foreach ($copies as $copy) {
                    if ($data['jenis_kerusakan'] === BookDamageLog::BERAT_PERMANEN) {
                        $ledger->retireCopy(
                            $copy,
                            StockMutationType::RUSAK,
                            $data['keterangan'],
                            'damage_log',
                            $buku->id,
                            auth()->id()
                        );
                    } else {
                        $copy->update(['condition' => 'rusak_ringan']);
                        $ledger->changeNonLoanStatus(
                            $copy,
                            CopyStatus::RUSAK_PERBAIKAN,
                            auth()->id(),
                            $data['keterangan']
                        );
                    }

                    BookDamageLog::create([
                        'buku_id'         => $buku->id,
                        'book_copy_id'    => $copy->id,
                        'siswa_id'        => $data['siswa_id'] ?? null,
                        'qty'             => 1,
                        'tanggal'         => $data['tanggal'],
                        'jenis_kerusakan' => $data['jenis_kerusakan'],
                        'sumber'          => 'manual',
                        'keterangan'      => $data['keterangan'],
                        'user_id'         => auth()->id(),
                    ]);
                }
            });

            return back()->with('toast_success', "{$data['qty']} eksemplar buku rusak berhasil dicatat dan stok tersedia otomatis disesuaikan.");
        } catch (\Throwable $e) {
            return back()->with('toast_error', 'Gagal mencatat buku rusak: ' . $e->getMessage());
        }
    }

    /**
     * Koreksi stok manual (buku hilang/rusak/hasil stock opname).
     * Wajib pakai alasan, berotorisasi stok.koreksi, dan tercatat di ledger stock_mutations + stok_penyesuaian.
     */
    public function sesuaikan_stok(Request $request, StockLedgerService $ledger)
    {
        $this->authorize(PermissionKey::STOK_KOREKSI);

        $data = $request->validate([
            'id'        => 'required|exists:buku,id',
            'stok_baru' => 'required|integer|min:0',
            'alasan'    => 'required|string|max:255',
        ]);

        try {
            $buku = Buku::findOrFail($data['id']);
            $sebelum = (int) $buku->stok_tercatat;
            $sesudah = (int) $data['stok_baru'];

            if ($sebelum === $sesudah) {
                return back()->with('toast_error', 'Stok baru sama dengan stok tercatat saat ini, tidak ada yang diubah.');
            }

            $penyesuaian = StokPenyesuaian::create([
                'buku_id'      => $buku->id,
                'stok_sebelum' => $sebelum,
                'stok_sesudah' => $sesudah,
                'selisih'      => $sesudah - $sebelum,
                'alasan'       => $data['alasan'],
                'user_id'      => auth()->id(),
            ]);

            $ledger->reconcileStock(
                $buku,
                $sesudah,
                $data['alasan'],
                (int) $penyesuaian->id,
                (int) auth()->id()
            );
        } catch (\DomainException $e) {
            return back()->with('toast_error', $e->getMessage());
        } catch (Exception $e) {
            return back()->with('toast_error', 'Gagal menyesuaikan stok: ' . $e->getMessage());
        }

        return redirect()->route($this->routePrefix() . '.buku')->with('toast_success', 'Stok berhasil disesuaikan dan tercatat di ledger mutasi.');
    }

    public function hapus_buku($id)
    {
        $buku = Buku::find($id);

        if (!$buku) {
            return redirect()->back()->with('toast_error', 'Data tidak ditemukan!');
        }

        $buku->delete();
        $route = ((int) optional(auth()->user())->role_id === 2) ? 'petugas.buku' : 'admin.buku';
        return redirect()->route($route)
                         ->with('toast_success', 'Data Berhasil Dihapus!');
    }

    /** Hapus massal buku terpilih (soft delete). */
    public function bulkHapus(Request $request)
    {
        $data = $request->validate([
            'selected'   => ['required', 'array', 'min:1'],
            'selected.*' => ['integer', 'exists:buku,id'],
        ]);

        $count = Buku::whereIn('id', $data['selected'])->delete();

        return redirect()->route($this->routePrefix() . '.buku')
            ->with('toast_success', "{$count} buku berhasil dihapus.");
    }

    // Print langsung
    public function cetak($id)
    {
        $book = Buku::findOrFail($id);
        return view('buku.cetak', compact('book'));
    }

    // Download PDF
    public function cetakPdf($id)
    {
        $book = Buku::findOrFail($id);
        $pdf = Pdf::loadView('buku.cetak_pdf', compact('book'))
                  ->setPaper('A7', 'portrait'); // kertas kecil label
        return $pdf->download('label-'.$book->no_barcode.'.pdf');
    }

    public function import_excel(Request $request)
    {
        $request->validate([
            'file' => 'required|mimes:xlsx,xls,csv'
        ]);

        $import = new BukuImport;

        try {
            Excel::import($import, $request->file('file'));

            if ($import->errors) {
                $tampil = array_slice($import->errors, 0, 20);
                if (count($import->errors) > 20) {
                    $tampil[] = 'dan ' . (count($import->errors) - 20) . ' error lainnya.';
                }
                return redirect()->route($this->routePrefix() . '.buku')
                    ->with('toast_error', 'Import dibatalkan karena ada data yang salah. Periksa daftar error.')
                    ->withErrors(['import' => $tampil]);
            }

            $msg = "Import berhasil: {$import->jumlahMasuk} judul buku ditambahkan.";
            if ($import->warnings) {
                $msg .= ' (' . count($import->warnings) . ' baris duplikat dilewati)';
                return redirect()->route($this->routePrefix() . '.buku')
                    ->with('toast_warning', $msg)
                    ->withErrors(['import' => array_slice($import->warnings, 0, 20)]);
            }

            return redirect()->route($this->routePrefix() . '.buku')
                ->with('toast_success', $msg);

        } catch (Exception $e) {
            return redirect()->route($this->routePrefix() . '.buku')
                ->with('toast_error', 'Kesalahan: ' . $e->getMessage());
        }
    }



    // Download katalog ke Excel (ikut filter pencarian, kategori, jenis & kondisi yang sedang aktif)
    public function export_excel(Request $request)
    {
        return Excel::download(
            new BukuKatalogExport($request->q, $request->kategori, $request->jenis, $request->kondisi),
            'katalog_buku_' . now()->format('Ymd_His') . '.xlsx'
        );
    }

    // public function generate($code)
    // {
    //     $barcode = DNS1D::getBarcodePNG($code, 'EAN13', 2, 50, [0,0,0], true);

    //     // Buat image dari base64 barcode
    //     $barcodeImage = Image::make(base64_decode($barcode));

    //     // Tambah canvas untuk teks
    //     $canvas = Image::canvas($barcodeImage->width(), $barcodeImage->height() + 30, '#ffffff');

    //     // Teks header
    //     $canvas->text('SMAN 1 CITEUREUP', $canvas->width() / 2, 20, function($font) {
    //         $font->file(public_path('fonts/arial.ttf')); // pastikan font ada
    //         $font->size(18);
    //         $font->color('#000000');
    //         $font->align('center');
    //         $font->valign('top');
    //     });

    //     // Tempelkan barcode di bawah teks
    //     $canvas->insert($barcodeImage, 'bottom');

    //     // Response PNG agar bisa langsung download
    //     return $canvas->response('png');
    // }


    public function downloadBarcode($no_barcode)
    {
        $barcode = new DNS1D();
        $barcode->setStorPath(storage_path('barcodes/'));

        // Ambil barcode PNG dalam base64 (EAN13 jika 12-13 digit angka, selain itu C128)
        $barcodeType = preg_match('/^\d{12,13}$/', (string) $no_barcode) ? 'EAN13' : 'C128';
        $barcodePng = $barcode->getBarcodePNG($no_barcode, $barcodeType, 2, 50, [0,0,0], true);
        $barcodeImg = Image::make(base64_decode($barcodePng));

        // Tentukan ruang tambahan
        $labelHeight = 30; // ruang untuk teks di atas
        $paddingTopBottom = 10;
        $paddingLeftRight = 30; // ruang kiri kanan

        $canvasWidth  = $barcodeImg->width() + ($paddingLeftRight * 2);
        $canvasHeight = $labelHeight + $barcodeImg->height() + $paddingTopBottom;

        // Buat canvas putih
        $canvas = Image::canvas($canvasWidth, $canvasHeight, '#ffffff');

        // Tambahkan teks di atas (center)
        $canvas->text('SMAN 1 CITEUREUP', $canvasWidth / 2, $labelHeight / 2, function ($font) {
            $font->file(public_path('fonts/ARIAL.ttf'));
            $font->size(18);
            $font->color('#000000');
            $font->align('center');
            $font->valign('center');
        });

        // Tempel barcode di bawah teks dengan padding kiri
        $canvas->insert($barcodeImg, 'top-left', $paddingLeftRight, $labelHeight);

        // Kembalikan sebagai file download
        return $canvas->response('png')->withHeaders([
            'Content-Disposition' => 'attachment; filename="barcode_'.$no_barcode.'.png"'
        ]);
    }

    public function downloadBulkBarcode(Request $request)
    {
        $ids = $request->input('selected', []);

        if (empty($ids)) {
            return back()->with('error', 'Tidak ada buku dipilih');
        }

        $books = Buku::whereIn('id', $ids)->get();

        $pdf = PDF::loadView('buku.bulk_barcode', compact('books'))
            ->setPaper('a4', 'portrait'); // tetap A4 agar muat 3 label

        return $pdf->download('barcode_buku.pdf');
    }

    public function downloadBarcodeSatuan($id)
    {
        if (empty($id)) {
            return back()->with('error', 'Tidak ada buku dipilih');
        }

        $book = Buku::findOrFail($id);

        // Ukuran kertas custom 14x7 cm (dalam points)
        $customPaper = [0, 0, 14 * 28.35, 7 * 28.35];

        $pdf = PDF::loadView('buku.barcode', compact('book'))
            ->setPaper($customPaper, 'portrait');

        return $pdf->download('barcode_buku_' . $book->no_barcode . '.pdf');
    }



    public function download_format()
    {
        return Excel::download(new BukuFormatExport, 'format_import_buku.xlsx');
    }

}