<?php

namespace App\Http\Controllers;

use App\Enums\PermissionKey;
use App\Models\Siswa;
use App\Services\KartuPerpustakaanRenderer;
use App\Services\KeanggotaanService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use ZipStream\CompressionMethod;
use ZipStream\OperationMode;
use ZipStream\ZipStream;

class KartuKelasController extends Controller
{
    protected KeanggotaanService $svc;

    public function __construct(KeanggotaanService $svc)
    {
        $this->svc = $svc;
    }

    /* ---------- Halaman pilih kelas (Tab Kartu Perpustakaan) ---------- */
    public function index()
    {
        $this->authorize(PermissionKey::KARTU_CETAK);

        $kelasData = $this->siswaAktif()->get(['id', 'nama', 'nis', 'nisn', 'kelas'])
            ->groupBy('kelas')
            ->sortKeys(SORT_NATURAL)
            ->map(fn ($g, $kelas) => (object) [
                'kelas'  => $kelas,
                'total'  => $g->count(),
                'contoh' => $g->take(3)->map(fn ($s) => Str::upper(Str::limit($s->nama, 14, '')))->implode(', '),
            ])
            ->values();

        $routePrefix = auth()->user()->role_id == 2 ? 'petugas' : 'admin';

        return view('keanggotaan.kartu_kelas', [
            'kelasData'   => $kelasData,
            'totalKelas'  => $kelasData->count(),
            'totalSiswa'  => $kelasData->sum('total'),
            'routePrefix' => $routePrefix,
        ]);
    }

    /* ---------- Streaming ZIP kartu perpustakaan (?kelas= kosong = semua kelas) ---------- */
    public function zipKartu(Request $request)
    {
        $this->authorize(PermissionKey::KARTU_CETAK);

        $kelas = trim((string) $request->input('kelas'));
        $query = $this->siswaAktif($kelas !== '' ? $kelas : null);

        if ((clone $query)->count() === 0) {
            return back()->with('toast_error', 'Tidak ada siswa aktif untuk dibuat kartu.');
        }

        $zipName = $kelas !== ''
            ? 'Kartu_' . preg_replace('/[^A-Za-z0-9_\-]/', '_', $kelas) . '.zip'
            : 'Kartu_Semua_Kelas.zip';

        return $this->streamCardsZip($query, $zipName);
    }

    /* ---------- Cetak Lembar A4 per Kelas (10 kartu CR80 per halaman A4) ---------- */
    public function cetakLembarA4(Request $request)
    {
        $this->authorize(PermissionKey::KARTU_CETAK);

        $kelas = trim((string) $request->input('kelas'));
        $siswa = $this->siswaAktif($kelas !== '' ? $kelas : null)->limit(200)->get();

        if ($siswa->isEmpty()) {
            return back()->with('toast_error', 'Tidak ada siswa aktif untuk dicetak pada lembar A4.');
        }

        return $this->renderLembarA4($siswa, $kelas !== '' ? "Kelas_{$kelas}" : 'Semua_Kelas', $request->boolean('preview'));
    }

    /* ---------- Kartu satu siswa (PNG siap cetak) ---------- */
    public function kartuSiswa(int $siswaId)
    {
        $this->authorize(PermissionKey::KARTU_CETAK);

        $siswa = Siswa::withTrashed()->findOrFail($siswaId);
        $png   = (new KartuPerpustakaanRenderer())->png($siswa);
        $code  = preg_replace('/[^A-Za-z0-9_\-]/', '_', $siswa->nis ?: $siswa->nisn);

        return response($png, 200, [
            'Content-Type'        => 'image/png',
            'Content-Disposition' => 'attachment; filename="Kartu_' . $code . '.png"',
        ]);
    }

    /* ---------- Kartu siswa terpilih (checkbox di Direktori Siswa) -> ZIP atau A4 ---------- */
    public function kartuTerpilih(Request $request)
    {
        $this->authorize(PermissionKey::KARTU_CETAK);

        $request->validate([
            'selected'   => 'required|array|min:1',
            'selected.*' => 'integer',
            'format'     => 'nullable|in:zip,a4',
        ]);

        $query = Siswa::withTrashed()
            ->whereIn('id', $request->input('selected'))
            ->orderBy('kelas')
            ->orderBy('nama');

        if ((clone $query)->count() === 0) {
            return back()->with('toast_error', 'Siswa terpilih tidak ditemukan.');
        }

        if ($request->input('format') === 'a4') {
            return $this->renderLembarA4($query->get(), 'Terpilih', false);
        }

        return $this->streamCardsZip($query, 'Kartu_Siswa_Terpilih.zip');
    }

    /* ---------- Alias kompatibilitas: ZIP Surat Bebas Pustaka ---------- */
    public function zipBebasPustaka(Request $request, ClearanceController $clearanceController)
    {
        return $clearanceController->downloadKelasZip($request);
    }

    /* ---------- Helpers ---------- */

    private function siswaAktif(?string $kelas = null)
    {
        return Siswa::query()
            ->where(fn ($q) => $q->whereNull('status')->orWhere('status', 'active'))
            ->whereNotNull('kelas')
            ->where('kelas', '!=', '')
            ->when($kelas !== null && $kelas !== '', fn ($q) => $q->where('kelas', $kelas))
            ->orderBy('kelas')
            ->orderBy('nama');
    }

    private function streamCardsZip($query, string $zipFileName)
    {
        $renderer = new KartuPerpustakaanRenderer();

        return response()->streamDownload(function () use ($query, $renderer, $zipFileName) {
            $zip = new ZipStream(
                operationMode: OperationMode::NORMAL,
                defaultCompressionMethod: CompressionMethod::STORE, // PNG sudah terkompresi -> jauh lebih cepat & hemat CPU
                enableZip64: false,
                defaultEnableZeroHeader: false,
                sendHttpHeaders: false,
                outputName: $zipFileName
            );

            foreach ($query->cursor() as $s) {
                $folder = preg_replace('/[^A-Za-z0-9_\- ]/', '_', $s->kelas ?: 'Tanpa_Kelas');
                $code   = preg_replace('/[^A-Za-z0-9_\-]/', '_', $s->nis ?: $s->nisn);
                $png    = $renderer->png($s);

                $zip->addFile(
                    fileName: "{$folder}/{$code}_" . Str::slug($s->nama) . '.png',
                    data: $png
                );
            }

            $zip->finish();
        }, $zipFileName, [
            'Content-Type' => 'application/zip',
        ]);
    }

    private function renderLembarA4($siswaCollection, string $labelSuffix, bool $htmlPreview = false)
    {
        $renderer = new KartuPerpustakaanRenderer();
        $cards    = [];

        foreach ($siswaCollection as $s) {
            $cards[] = [
                'nama' => $s->nama,
                'b64'  => base64_encode($renderer->png($s)),
            ];
        }

        $safeLabel = preg_replace('/[^A-Za-z0-9_\-]/', '_', $labelSuffix);
        $fileName  = "Lembar_A4_Kartu_{$safeLabel}.pdf";

        if (!$htmlPreview && app()->bound('dompdf.wrapper')) {
            return app('dompdf.wrapper')
                ->loadView('keanggotaan.kartu_a4_pdf', [
                    'cards'      => $cards,
                    'judulKelas' => $labelSuffix,
                    'htmlMode'   => false,
                ])
                ->setPaper('a4', 'portrait')
                ->download($fileName);
        }

        return view('keanggotaan.kartu_a4_pdf', [
            'cards'      => $cards,
            'judulKelas' => $labelSuffix,
            'htmlMode'   => true,
        ]);
    }
}
