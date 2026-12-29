<?php

namespace App\Http\Controllers;
use App\Http\Requests\StorePeminjamanRequest;
use App\Models\Denda;
use App\Models\Siswa;
use App\Models\Buku;
use App\Models\Peminjaman;
use App\Models\DetailPeminjaman;
use App\Services\SirkulasiService;
use DomainException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use App\Exports\PinjamanExport;
use Maatwebsite\Excel\Facades\Excel;
use Carbon\Carbon;
use Exception;

class PeminjamanController extends Controller
{
    public function index(Request $request)
    {
        $siswa = Siswa::aktif()->get();
        $buku  = Buku::where('status', 'tersedia')->get();

        // ✅ Sesuaikan eager load relasi
        $query = Peminjaman::with(['siswa', 'detail.buku']);

        // 🔍 Filter pencarian (q)
        if ($request->has('q') && !empty($request->q)) {
            $q = $request->q;
            $query->where(function ($sub) use ($q) {
                // cari di siswa
                $sub->whereHas('siswa', function($s) use ($q) {
                    $s->where('nama', 'like', '%' . $q . '%')
                      ->orWhere('nisn', 'like', '%' . $q . '%');
                })
                // cari di detail -> buku
                ->orWhereHas('detail.buku', function($b) use ($q) {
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
                $request->end_date . ' 23:59:59'
            ]);
        }

        // 📌 Filter status
        if ($request->filled('status') && $request->status !== 'Semua') {
            $query->where('status', $request->status);
        }

        // 📄 Pagination & total
        $peminjaman = $query->orderBy('id', 'desc')->paginate(25);
        $total_peminjaman = $peminjaman->total();

        // agar query ikut terbawa di pagination
        $peminjaman->appends($request->only('q', 'today', 'start_date', 'end_date', 'status'));

        return view('peminjaman.index', compact('peminjaman', 'siswa', 'buku', 'total_peminjaman'));
    }

    public function simpan_peminjaman(StorePeminjamanRequest $request, SirkulasiService $sirkulasi)
    {
        try {
            $sirkulasi->pinjam(
                (int) $request->validated()['siswa_id'],
                $request->parsedItems(),
                $request->validated()['tanggal_kembali'],
                auth()->id()
            );

            $route = ((int) optional(auth()->user())->role_id === 2) ? 'petugas.peminjaman' : 'admin.peminjaman';

            return redirect()->route($route)
                ->with('toast_success', 'Peminjaman berhasil disimpan!');
        } catch (DomainException $e) {
            return back()->with('toast_error', $e->getMessage())->withInput();
        } catch (\Illuminate\Validation\ValidationException $e) {
            return back()->with('toast_error', collect($e->errors())->flatten()->first())->withInput();
        } catch (Exception $e) {
            return back()->with('toast_error', 'Terjadi kesalahan: ' . $e->getMessage())->withInput();
        }
    }

    public function perpanjang(Peminjaman $peminjaman, SirkulasiService $sirkulasi)
    {
        try {
            $sirkulasi->perpanjang($peminjaman, auth()->id());

            return back()->with('toast_success', 'Masa peminjaman berhasil diperpanjang!');
        } catch (DomainException $e) {
            return back()->with('toast_error', $e->getMessage());
        } catch (Exception $e) {
            return back()->with('toast_error', 'Gagal memperpanjang peminjaman: ' . $e->getMessage());
        }
    }

    public function edit_peminjaman(Request $request)
    {
        $id_peminjaman = $request->id;

        $validator = Validator::make($request->all(), [
            'tanggal_kembali'=> 'required|date',
        ]);

        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput();
        }

        DB::beginTransaction();

        try {
            $peminjaman = Peminjaman::findOrFail($id_peminjaman);

            $data = [
                'tanggal_kembali' => $request->tanggal_kembali
            ];

            $peminjaman->update($data);

            DB::commit();

            return redirect()->route('admin.peminjaman')
                         ->with('toast_success', 'Data peminjaman berhasil diperbarui!')
                         ->with('activeTab', 'akun');
        } catch (Exception $e) {
            DB::rollBack();
            return redirect()->back()
                         ->with('error', 'Terjadi kesalahan saat menyimpan data.')
                         ->with('activeTab', 'akun');
        }
    }

    public function hapus_peminjaman($id, SirkulasiService $sirkulasi)
    {
        $peminjaman = Peminjaman::find($id);

        if (!$peminjaman) {
            return redirect()->back()->with('toast_error', 'Data tidak ditemukan!');
        }

        try {
            $sirkulasi->batalkan($peminjaman, auth()->id());

            $route = ((int) optional(auth()->user())->role_id === 2) ? 'petugas.peminjaman' : 'admin.peminjaman';

            return redirect()->route($route)
                ->with('toast_success', 'Peminjaman berhasil dibatalkan dan stok dikembalikan!');
        } catch (DomainException $e) {
            return redirect()->back()->with('toast_error', $e->getMessage());
        } catch (Exception $e) {
            return redirect()->back()->with('toast_error', 'Gagal membatalkan peminjaman: ' . $e->getMessage());
        }
    }

    /** Hapus / batalkan massal peminjaman terpilih secara aman melalui SirkulasiService. */
    public function bulkHapus(Request $request, SirkulasiService $sirkulasi)
    {
        $data = $request->validate([
            'selected'   => ['required', 'array', 'min:1'],
            'selected.*' => ['integer', 'exists:peminjaman,id'],
        ]);

        $berhasil = 0;
        $gagal = [];

        foreach (Peminjaman::whereIn('id', $data['selected'])->get() as $peminjaman) {
            try {
                $sirkulasi->batalkan($peminjaman, auth()->id());
                $berhasil++;
            } catch (\Throwable $e) {
                $gagal[] = "#{$peminjaman->id}: " . $e->getMessage();
            }
        }

        $route = ((int) optional(auth()->user())->role_id === 2) ? 'petugas.peminjaman' : 'admin.peminjaman';
        if ($gagal) {
            return redirect()->route($route)
                ->with($berhasil > 0 ? 'toast_warning' : 'toast_error', "{$berhasil} peminjaman dibatalkan. Gagal: " . implode('; ', array_slice($gagal, 0, 5)));
        }

        return redirect()->route($route)
            ->with('toast_success', "{$berhasil} peminjaman berhasil dibatalkan dan stok dikembalikan.");
    }

    public function cariSiswa(Request $request)
    {
        $query = Siswa::query()->aktif();

        if ($request->has('q')) {
            $query->where(function ($q) use ($request) {
                $q->where('nama', 'like', '%' . $request->q . '%')
                ->orWhere('nisn', 'like', '%' . $request->q . '%');
            });
        }

        $perPage = 10;
        $page = $request->get('page', 1);

        $siswas = $query->paginate($perPage, ['*'], 'page', $page);

        $items = collect($siswas->items())->map(fn($s) => [
            'id' => $s->id,
            'text' => $s->nisn . ' - ' . $s->nama
        ]);

        return response()->json([
            'items' => $items,
            'more' => $siswas->hasMorePages()
        ]);
    }

    // SiswaController.php
    public function search(Request $request)
    {
        $query = $request->get('q');
       $siswa = Siswa::where(function ($w) use ($query) {
        $w->where('nama', 'like', "%$query%")
          ->orWhere('nisn', 'like', "%$query%");
    })
    ->limit(10)
    ->get(['id', 'nisn', 'nama', 'kelas', 'status']);

        return response()->json($siswa);
    }

    public function export_pinjaman(Request $request)
    {
        $query = Peminjaman::with(['detail.buku', 'siswa']);

        // Filter Hari Ini
        if ($request->has('todayCheck')) {
            $query->whereDate('created_at', Carbon::today());
        } 
        // Filter Range Tanggal
        elseif ($request->filled('start_date') && $request->filled('end_date')) {
            $query->whereBetween('created_at', [$request->start_date, $request->end_date]);
        }

        // Filter Status
        if ($request->filled('status') && $request->status !== 'Semua') {
            $query->where('status', $request->status);
        }

        $data = $query->get();

        if ($data->isEmpty()) {
            return back()->with('warning', 'Tidak ada data untuk tanggal yang dipilih.');
        }
        $filename = 'data_pinjaman_' . now()->format('Ymd_His') . '.xlsx';
        return Excel::download(new PinjamanExport($data), $filename);
    }

    public function show($kode)
    {
        $buku = Buku::where('no_barcode', $kode)->orWhere('kode_buku', $kode)->first();

        if ($buku) {
            return response()->json([
                'judul' => $buku->judul,
                'pengarang' => $buku->pengarang ?? null,
                'tahun' => $buku->tahun_terbit ?? null,
                'stok' => $buku->stok ?? null,
            ]);
        }

        return response()->json([
            'error' => 'Buku tidak ditemukan'
        ], 404);
    }

    // App/Http/Controllers/Admin/PeminjamanController.php

public function show_siswa($nisn)
{
    // Pastikan model Siswa sudah di-import: use App\Models\Siswa;
    $siswa = Siswa::where('nisn', trim($nisn))->first(); 

    if ($siswa) {
        return response()->json([
            'id'     => $siswa->id,
            'nisn'   => $siswa->nisn,
            'nama'   => $siswa->nama ?? null,
            'kelas'  => $siswa->kelas ?? null,
            'status' => $siswa->status ?: 'active',
            'aktif'  => $siswa->bolehMeminjam(),
            'pesan'  => $siswa->bolehMeminjam() ? null : 'Anggota sudah tidak aktif/lulus',
            ], 200);
    }

    // Jika siswa tidak ditemukan, kembalikan null dengan status 200
    return response()->json(null, 200);
}

    public function coba()
    {
        return view('peminjaman.tambah');
    }

}
