<?php

namespace App\Http\Controllers;
use App\Http\Requests\StorePengembalianRequest;
use App\Models\Buku;
use App\Models\Peminjaman;
use App\Models\DetailPeminjaman;
use App\Models\Siswa;
use App\Services\FineCalculator;
use App\Services\SirkulasiService;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Exception;

class PengembalianController extends Controller
{
    public function index()
    {
        return view('pengembalian.index');
    }

    public function cariBarcode($barcode)
    {
        $peminjaman = Peminjaman::with(['siswa', 'detail.buku'])
            ->whereHas('detail.buku', function ($q) use ($barcode) {
                $q->where('no_barcode', $barcode)->orWhere('kode_buku', $barcode);
            })
            ->where('status', 'Dipinjam')
            ->first();

        if (!$peminjaman) {
            return response()->json(['success' => false, 'message' => 'Data tidak ditemukan atau sudah dikembalikan']);
        }

        $firstDetail = $peminjaman->detail->first(function ($d) use ($barcode) {
            return optional($d->buku)->no_barcode === $barcode;
        }) ?? $peminjaman->detail->first();
        $buku = optional($firstDetail)->buku;

        return response()->json([
            'success' => true,
            'data' => [
                'id'              => $peminjaman->id,
                'nisn'            => optional($peminjaman->siswa)->nisn,
                'nama'            => optional($peminjaman->siswa)->nama,
                'isbn'            => optional($buku)->isbn,
                'judul'           => optional($buku)->judul,
                'tanggal_pinjam'  => $peminjaman->tanggal_pinjam,
                'tanggal_kembali' => $peminjaman->tanggal_kembali,
                'status'          => $peminjaman->status,
            ],
        ]);
    }

    public function simpan_pengembalian(StorePengembalianRequest $request, SirkulasiService $sirkulasi)
    {
        try {
            $hasil = $sirkulasi->kembali(
                (int) $request->validated()['siswa_id'],
                $request->parsedItems(),
                auth()->id()
            );

            Log::info('SIMPAN PENGEMBALIAN MASUK', ['siswa_id' => $request->siswa_id, 'user_id' => auth()->id()]);

            $gagal = $hasil['gagal'];
            $infoDenda = $hasil['info_denda'];
            $totalDenda = $hasil['total_denda'];

            $catatan = $gagal;
            if ($totalDenda > 0) {
                $catatan[] = '<b>Denda keterlambatan: Rp ' . number_format($totalDenda, 0, ',', '.') . '</b><br>'
                    . implode('<br>', $infoDenda)
                    . '<br>Silakan proses pembayaran di menu Denda.';
            }

            $route = ((int) optional(auth()->user())->role_id === 2) ? 'petugas.peminjaman' : 'admin.peminjaman';

            if (count($gagal) > 0) {
                return redirect()->route($route)
                    ->with('toast_success', 'Sebagian pengembalian berhasil')
                    ->with('toast_warning', implode('<br>', $catatan));
            }

            $redirect = redirect()->route($route)
                ->with('toast_success', 'Semua buku berhasil dikembalikan');

            if ($totalDenda > 0) {
                $redirect->with('toast_warning', implode('<br>', $catatan));
            }

            return $redirect;
        } catch (Exception $e) {
            return redirect()->back()->with('toast_error', 'Terjadi kesalahan: ' . $e->getMessage());
        }
    }


    public function show($kode)
    {
        $buku = Buku::where('no_barcode', $kode)->orWhere('kode_buku', $kode)->first();

        if ($buku) {
            return response()->json([
                'judul' => $buku->judul,
                'pengarang' => $buku->pengarang ?? null,
                'tahun' => $buku->tahun_terbit ?? null,
            ]);
        }

        return response()->json([
            'error' => 'Buku tidak ditemukan'
        ], 404);
    }

    public function show_siswa_by_buku($kodeBuku)
    {
        // 1️⃣ Cari buku berdasarkan BARCODE / KODE BUKU
        $buku = Buku::where('no_barcode', $kodeBuku)->orWhere('kode_buku', $kodeBuku)->first();

        // ❌ Barcode tidak ditemukan
        if (!$buku) {
            return response()->json([], 200);
        }

        // 2️⃣ Cari siswa yang sedang meminjam buku tsb
        $siswa = Siswa::whereHas('peminjaman.detail', function ($q) use ($buku) {
            $q->where('buku_id', $buku->id)
            ->whereNull('tanggal_kembali'); // hanya yg belum kembali
        })->get();

        // ❌ Tidak ada peminjam aktif
        if ($siswa->isEmpty()) {
            return response()->json([], 200);
        }

        // 3️⃣ Kirim ARRAY (sesuai JS)
        return response()->json(
            $siswa->map(fn ($s) => [
                'id'    => $s->id,
                'nisn'  => $s->nisn,
                'nama'  => $s->nama,
                'kelas' => $s->kelas ?? '-',
            ]),
            200
        );
    }



}
