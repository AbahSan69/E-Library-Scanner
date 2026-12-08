<?php

namespace App\Http\Controllers;

use App\Models\Buku;
use App\Models\Peminjaman;
use App\Models\Siswa;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $request->validate([
            'dari'   => 'nullable|date',
            'sampai' => 'nullable|date|after_or_equal:dari',
            'kelas'  => 'nullable|string|max:50',
        ]);

        $dari = $request->filled('dari')
            ? Carbon::parse($request->dari)->startOfDay()
            : Carbon::today()->subDays(29)->startOfDay();
        $sampai = $request->filled('sampai')
            ? Carbon::parse($request->sampai)->endOfDay()
            : Carbon::today()->endOfDay();
        $kelas = $request->kelas;

        $periode = fn ($q) => $q->whereBetween('created_at', [$dari, $sampai])
            ->when($kelas, fn ($q) => $q->whereHas('siswa', fn ($s) => $s->where('kelas', $kelas)));

        $total_hari_ini   = Peminjaman::whereDate('created_at', Carbon::today())->count();
        $total_periode    = Peminjaman::where($periode)->count();
        $total_peminjaman = Peminjaman::count();
        $total_buku       = Buku::count();
        $total_siswa      = Siswa::count();

        $jumlah_hari   = $dari->diffInDays($sampai) + 1;
        $rata_per_hari = round($total_periode / max($jumlah_hari, 1), 1);

        $perHari = Peminjaman::where($periode)
            ->selectRaw('DATE(created_at) as tanggal, COUNT(*) as total')
            ->groupBy('tanggal')
            ->pluck('total', 'tanggal');

        $chart_labels = [];
        $chart_data   = [];
        foreach (CarbonPeriod::create($dari, $sampai) as $tgl) {
            $chart_labels[] = $tgl->format('d M');
            $chart_data[]   = (int) ($perHari[$tgl->toDateString()] ?? 0);
        }

        $perKelas = Siswa::query()
            ->when($kelas, fn ($q) => $q->where('kelas', $kelas))
            ->withCount(['peminjaman as total' => fn ($q) => $q->whereBetween('created_at', [$dari, $sampai])])
            ->get()
            ->groupBy('kelas')
            ->map(fn ($g) => (int) $g->sum('total'))
            ->sortDesc();

        $kelas_labels = $perKelas->keys()->values();
        $kelas_data   = $perKelas->values();

        $top_buku = Buku::withCount([
                'peminjaman' => fn ($q) => $q->whereHas('peminjaman', $periode),
            ])
            ->orderByDesc('peminjaman_count')
            ->take(10)
            ->get();

        $top_siswa = Siswa::query()
            ->when($kelas, fn ($q) => $q->where('kelas', $kelas))
            ->withCount(['peminjaman' => fn ($q) => $q->whereBetween('created_at', [$dari, $sampai])])
            ->orderByDesc('peminjaman_count')
            ->take(10)
            ->get();

        $daftar_kelas = Siswa::select('kelas')->distinct()->orderBy('kelas')->pluck('kelas');

        return view('dashboard.index', [
            'dari'             => $dari->toDateString(),
            'sampai'           => $sampai->toDateString(),
            'kelas'            => $kelas,
            'daftar_kelas'     => $daftar_kelas,
            'total_hari_ini'   => $total_hari_ini,
            'total_periode'    => $total_periode,
            'total_peminjaman' => $total_peminjaman,
            'total_buku'       => $total_buku,
            'total_siswa'      => $total_siswa,
            'rata_per_hari'    => $rata_per_hari,
            'chart_labels'     => $chart_labels,
            'chart_data'       => $chart_data,
            'kelas_labels'     => $kelas_labels,
            'kelas_data'       => $kelas_data,
            'top_buku'         => $top_buku,
            'top_siswa'        => $top_siswa,
        ]);
    }
}
