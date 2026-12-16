<?php

namespace App\Http\Controllers;

use App\Enums\CollectionType;
use App\Enums\PermissionKey;
use App\Http\Requests\UpdateBukuRequest;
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
        $jenis = trim((string) $request->query('jenis', ''));
        $query = Buku::filterKatalog($request->q, $request->kategori)
            ->when(in_array($jenis, CollectionType::values(), true), fn ($q) => $q->where('buku.collection_type', $jenis));

        $total_buku = (clone $query)->count();

        $buku = $query->with('kategori')
            ->denganPengadaanTerakhir()
            ->orderBy('buku.id', 'desc')
            ->paginate(25);

        // agar parameter pencarian ikut di pagination
        $buku->appends($request->only('q', 'kategori', 'jenis'));

        // tab faktur: halaman sendiri (faktur_page) supaya tidak bentrok dengan katalog
        $faktur = FakturPembelian::withCount('details')
            ->with('details.buku')
            ->orderByDesc('tanggal')->orderByDesc('id')
            ->paginate(10, ['*'], 'faktur_page')
            ->withQueryString()
            ->fragment('faktur');

        return view('buku.buku', [
            'buku'                 => $buku,
            'jenis'                => $jenis,
            'total_buku'           => $total_buku,
            'total_eksemplar'      => Buku::sum('stok'),
            'total_bacaan'         => Buku::bacaan()->sum('stok'),
            'total_paket'          => Buku::paket()->sum('stok'),
            'kategori_list'        => KategoriBuku::orderBy('nama')->get(),
            'kode_buku_berikutnya' => Buku::kodeBerikutnya(),
            'faktur'               => $faktur,
            'total_faktur'         => $faktur->total(),
        ]);
    }


    public function simpan_buku(Request $request, PengadaanBukuService $service)
    {
        $validator = Validator::make($request->all(), [
            'kode_buku'         => 'nullable|string|max:30|unique:buku,kode_buku',
            'isbn'              => 'nullable|string|unique:buku,isbn',
            'judul'             => 'required|string',
            'pengarang'         => 'required|string',
            'penerbit'          => 'nullable|string',
            'tahun_terbit'      => 'nullable|digits:4',
            'lokasi_rak'        => 'required|string',
            'kategori_id'       => 'nullable|exists:kategori_buku,id',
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
        $collectionType = $request->input('collection_type') ?: CollectionType::BACAAN;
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

            $buku->update([
                'isbn'            => $validated['isbn'] ?? null,
                'judul'           => $validated['judul'],
                'pengarang'       => $validated['pengarang'],
                'penerbit'        => $validated['penerbit'] ?? null,
                'tahun_terbit'    => $validated['tahun_terbit'] ?? null,
                'lokasi_rak'      => $validated['lokasi_rak'] ?? null,
                'kategori_id'     => $validated['kategori_id'] ?? null,
                'collection_type' => $validated['collection_type'] ?? $buku->collection_type,
                'mapel'           => $validated['mapel'] ?? null,
                'kelas_sasaran'   => $validated['kelas_sasaran'] ?? null,
                // stok & status sengaja tidak diubah langsung di sini: dikelola oleh StockLedgerService
            ]);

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

        try {
            Excel::import(new BukuImport, $request->file('file'));

            return redirect()->route($this->routePrefix() . '.buku')
                ->with('toast_success', 'Import buku berhasil!');

        } catch (\Maatwebsite\Excel\Validators\ValidationException $e) {
            $failures = $e->failures();
            return redirect()->route($this->routePrefix() . '.buku')
                ->with('toast_error', 'Import gagal pada baris: ' .
                    $failures[0]->row() . ' - ' . $failures[0]->errors()[0]);
        } catch (Exception $e) {
            return redirect()->route($this->routePrefix() . '.buku')
                ->with('toast_error', 'Kesalahan: ' . $e->getMessage());
        }
    }



    // Download katalog ke Excel (ikut filter pencarian & kategori yang sedang aktif)
    public function export_excel(Request $request)
    {
        return Excel::download(
            new BukuKatalogExport($request->q, $request->kategori, $request->jenis),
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

        // Ambil barcode PNG dalam base64
        $barcodePng = $barcode->getBarcodePNG($no_barcode, 'EAN13', 2, 50, [0,0,0], true);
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