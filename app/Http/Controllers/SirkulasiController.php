<?php

namespace App\Http\Controllers;

use App\Models\Denda;
use App\Models\Peminjaman;
use Illuminate\Http\Request;

/**
 * Halaman gabungan "Sirkulasi Pinjam": Daftar Peminjaman, Peminjaman Baru,
 * Pengembalian, Denda, Export.
 *
 * Form (simpan peminjaman/pengembalian, edit, hapus, export, bayar & dispensasi denda)
 * tetap memakai controller & route lama; controller ini hanya menyiapkan data tampilan.
 *
 * queryPeminjaman() dan queryDenda() disalin dari PeminjamanController@index dan
 * DendaController@index, hanya nama parameter halaman/filter denda yang disesuaikan.
 */
class SirkulasiController extends Controller
{
    public function index(Request $request)
    {
        return view('sirkulasi.index', [
            'peminjaman'    => $this->queryPeminjaman($request),
            'denda'         => $this->queryDenda($request),
            // diisi lewat ->defaults('tab', '...') di route (lihat routes_tambahan.php)
            'tab_eksplisit' => $request->route('tab'),
        ]);
    }

    /** Disalin dari PeminjamanController@index (filter q, tanggal created_at, status). */
    private function queryPeminjaman(Request $request)
    {
        $query = Peminjaman::with(['siswa', 'detail.buku']);

        // 🔍 Filter pencarian (q)
        if ($request->has('q') && !empty($request->q)) {
            $q = $request->q;
            $query->where(function ($sub) use ($q) {
                // cari di siswa
                $sub->whereHas('siswa', function ($s) use ($q) {
                    $s->where('nama', 'like', '%' . $q . '%')
                      ->orWhere('nisn', 'like', '%' . $q . '%');
                })
                // cari di detail -> buku
                ->orWhereHas('detail.buku', function ($b) use ($q) {
                    $b->where('judul', 'like', '%' . $q . '%')
                      ->orWhere('id', 'like', '%' . $q . '%'); // sesuaikan kolom id buku
                })
                // cari di tanggal pinjam / kembali
                ->orWhere('tanggal_pinjam', 'like', '%' . $q . '%')
                ->orWhere('tanggal_kembali', 'like', '%' . $q . '%');
            });
        }

        // 📅 Filter tanggal created_at
        if ($request->has('today')) {
            $query->whereDate('created_at', now()->toDateString());
        } elseif ($request->filled('start_date') && $request->filled('end_date')) {
            $query->whereBetween('created_at', [
                $request->start_date . ' 00:00:00',
                $request->end_date . ' 23:59:59',
            ]);
        }

        // 📌 Filter status
        if ($request->filled('status') && $request->status !== 'Semua') {
            $query->where('status', $request->status);
        }

        // halaman & fragment sendiri supaya tidak bentrok dengan paginasi denda
        return $query->orderBy('id', 'desc')
            ->paginate(25, ['*'], 'pinjam_page')
            ->appends($request->query())
            ->fragment('daftar');
    }

    /** Disalin dari DendaController@index; parameter filter diganti denda_status (status dipakai tab Daftar). */
    private function queryDenda(Request $request)
    {
        $request->validate([
            'denda_status' => 'nullable|in:unpaid,' . Denda::PAID . ',' . Denda::WAIVED,
        ]);

        return Denda::with(['siswa', 'detail.buku', 'penerima'])
            ->when($request->denda_status, function ($q, $s) {
                return $q->where('status', $s);
            })
            ->latest()
            ->paginate(20, ['*'], 'denda_page')
            ->appends($request->query())
            ->fragment('denda');
    }
}