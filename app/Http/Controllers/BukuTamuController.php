<?php

namespace App\Http\Controllers;

use App\Exports\BukuTamuExport;
use App\Models\BukuTamu;
use App\Models\Siswa;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Facades\Excel;

class BukuTamuController extends Controller
{
    public const KAPASITAS = 80;

    /* ---------- Kios presensi mandiri ---------- */

    public function kiosk()
    {
        return view('buku-tamu.index', [
            'keperluan' => BukuTamu::KEPERLUAN,
            'stats'     => $this->stats(),
        ]);
    }

    public function scan(Request $request)
    {
        $data = $request->validate([
            'nis'       => 'required|string|max:30',
            'keperluan' => ['required', Rule::in(BukuTamu::KEPERLUAN)],
            'metode'    => ['nullable', Rule::in(BukuTamu::METODE)],
        ]);

        $siswa = Siswa::findByIdentity(trim($data['nis']));
        if (!$siswa) {
            return response()->json(['ok' => false, 'message' => 'Kartu / NIS / NISN tidak ditemukan di database siswa.'], 404);
        }

        if (!$siswa->bolehMeminjam()) {
            return response()->json(['ok' => false, 'message' => 'Akses ditolak: status anggota tidak aktif / telah lulus.'], 422);
        }

        // Masih tercatat di dalam hari ini? -> scan kedua dianggap check-out
        $aktif = BukuTamu::where('siswa_id', $siswa->id)
            ->whereDate('tanggal', today())
            ->whereNull('jam_keluar')
            ->latest('id')
            ->first();

        if ($aktif) {
            // Cegah double-scan beruntun (mis. kamera membaca kartu yang sama berkali-kali)
            if (now()->diffInSeconds(today()->setTimeFromTimeString($aktif->jam_masuk)) < 60) {
                return response()->json(['ok' => false, 'message' => 'Kehadiran sudah tercatat barusan.'], 429);
            }
            $aktif->update(['jam_keluar' => now()->format('H:i:s')]);
            $tipe = 'keluar';
            $jam  = $aktif->jam_keluar;
        } else {
            if ($this->stats()['didalam'] >= self::KAPASITAS) {
                return response()->json(['ok' => false, 'message' => 'Ruang baca penuh (' . self::KAPASITAS . ' kursi).'], 422);
            }
            $row = BukuTamu::create([
                'siswa_id'  => $siswa->id,
                'tanggal'   => today(),
                'jam_masuk' => now()->format('H:i:s'),
                'keperluan' => $data['keperluan'],
                'metode'    => $data['metode'] ?? BukuTamu::METODE_KETIK,
            ]);
            $tipe = 'masuk';
            $jam  = $row->jam_masuk;
        }

        return response()->json([
            'ok'    => true,
            'tipe'  => $tipe,
            'nama'  => $siswa->nama,
            'kelas' => $siswa->kelas,
            'jam'   => substr($jam, 0, 5),
            'stats' => $this->stats(),
        ]);
    }

    /* ---------- Log & rekap (CRUD) ---------- */

    public function log(Request $request)
    {
        $f = $this->filters($request);

        $rows = BukuTamu::with('siswa')
            ->filter($f)
            ->orderByDesc('tanggal')
            ->orderByDesc('jam_masuk')
            ->paginate(15)
            ->withQueryString();

        $rekap = BukuTamu::filter($f)
            ->selectRaw('keperluan, count(*) as total')
            ->groupBy('keperluan')
            ->pluck('total', 'keperluan');

        return view('buku-tamu.log', [
            'rows'      => $rows,
            'rekap'     => $rekap,
            'f'         => $f,
            'keperluan' => BukuTamu::KEPERLUAN,
            'jenjang'   => BukuTamu::JENJANG,
            'stats'     => $this->stats(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $data['siswa_id'] = optional(Siswa::findByIdentity($data['nisn']))->id;
        $data['metode']   = BukuTamu::METODE_MANUAL;
        unset($data['nisn']);

        BukuTamu::create($data);

        return back()->with('success', 'Data kunjungan berhasil ditambahkan.');
    }

    public function update(Request $request, BukuTamu $bukuTamu)
    {
        $data = $this->validated($request);
        $data['siswa_id'] = optional(Siswa::findByIdentity($data['nisn']))->id;
        unset($data['nisn']);

        $bukuTamu->update($data);

        return back()->with('success', 'Data kunjungan berhasil diperbarui.');
    }

    public function keluar(BukuTamu $bukuTamu)
    {
        $bukuTamu->update(['jam_keluar' => now()->format('H:i:s')]);

        return back()->with('success', 'Siswa dicatat keluar.');
    }

    public function destroy(BukuTamu $bukuTamu)
    {
        $bukuTamu->delete();

        return back()->with('success', 'Data kunjungan dihapus.');
    }

    public function bulkDestroy(Request $request)
    {
        $data = $request->validate([
            'selected'   => ['required', 'array', 'min:1'],
            'selected.*' => ['integer', 'exists:buku_tamu,id'],
        ]);

        $count = BukuTamu::whereIn('id', $data['selected'])->delete();

        return back()->with('success', "{$count} data kunjungan berhasil dihapus.");
    }

    public function export(Request $request)
    {
        $f = $this->filters($request);

        return Excel::download(new BukuTamuExport($f), 'buku-tamu-' . $f['tanggal'] . '.xlsx');
    }

    /* ---------- Helper ---------- */

    private function filters(Request $request): array
    {
        return [
            'tanggal' => $request->input('tanggal', today()->toDateString()),
            'jenjang' => $request->input('jenjang'),
            'q'       => $request->input('q'),
        ];
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'nisn'       => 'required|exists:siswa,nisn',
            'tanggal'    => 'required|date',
            'jam_masuk'  => 'required|date_format:H:i',
            'jam_keluar' => 'nullable|date_format:H:i|after_or_equal:jam_masuk',
            'keperluan'  => ['required', Rule::in(BukuTamu::KEPERLUAN)],
        ], [
            'nisn.exists' => 'NIS tidak ditemukan di data siswa.',
        ]);
    }

    private function stats(): array
    {
        $hariIni = BukuTamu::whereDate('tanggal', today());
        $total   = Siswa::count();
        $unik    = (clone $hariIni)->distinct()->count('siswa_id');

        return [
            'didalam'     => (clone $hariIni)->whereNull('jam_keluar')->count(),
            'logHariIni'  => (clone $hariIni)->count(),
            'unik'        => $unik,
            'totalSiswa'  => $total,
            'partisipasi' => $total ? round($unik / $total * 100) : 0,
            'kapasitas'   => self::KAPASITAS,
        ];
    }
}