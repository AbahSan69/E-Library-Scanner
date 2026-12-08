<?php

namespace App\Http\Controllers;

use App\Enums\PermissionKey;
use App\Models\AcademicYear;
use App\Models\ClearanceCertificate;
use App\Models\Siswa;
use App\Services\ClearanceService;
use App\Services\LibrarySettingService;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use ZipStream\CompressionMethod;
use ZipStream\OperationMode;
use ZipStream\ZipStream;

class ClearanceController extends Controller
{
    public function __construct(
        protected ClearanceService $clearanceService,
        protected LibrarySettingService $settings
    ) {
    }

    public function index(Request $request)
    {
        $this->authorize(PermissionKey::BEBAS_PERPUS_TERBITKAN);

        $tab    = $request->input('tab', 'periksa');
        $q      = trim((string) $request->input('q'));
        $kelas  = trim((string) $request->input('kelas'));
        $filter = trim((string) $request->input('clearance_status')); // bebas | belum_bebas | ''

        $query = Siswa::withTrashed()
            ->when($q !== '', function ($w) use ($q) {
                $w->where(function ($sub) use ($q) {
                    $sub->where('nama', 'like', "%{$q}%")
                        ->orWhere('nisn', 'like', "%{$q}%")
                        ->orWhere('nis', 'like', "%{$q}%")
                        ->orWhere('barcode', 'like', "%{$q}%");
                });
            })
            ->when($kelas !== '', fn ($w) => $w->where('kelas', $kelas))
            ->when($request->filled('member_status'), fn ($w) => $w->where('status', $request->input('member_status')), fn ($w) => $w->whereNull('deleted_at'))
            ->orderBy('kelas')
            ->orderBy('nama');

        $siswaPage   = $query->paginate(25, ['*'], 'siswa_page')->withQueryString();
        $obligations = $this->clearanceService->checkObligationsForMany($siswaPage->pluck('id')->all());

        // Surat terbaru per siswa di halaman ini
        $latestCerts = ClearanceCertificate::whereIn('siswa_id', $siswaPage->pluck('id')->all())
            ->orderByDesc('issued_at')
            ->get()
            ->unique('siswa_id')
            ->keyBy('siswa_id');

        $kelasList = Siswa::query()
            ->whereNotNull('kelas')
            ->where('kelas', '!=', '')
            ->distinct()
            ->orderBy('kelas')
            ->pluck('kelas');

        $history = ClearanceCertificate::with(['siswa', 'issuer', 'academicYear'])
            ->when($q !== '', function ($w) use ($q) {
                $w->where('certificate_number', 'like', "%{$q}%")
                  ->orWhereHas('siswa', fn ($s) => $s->withTrashed()
                      ->where('nama', 'like', "%{$q}%")
                      ->orWhere('nisn', 'like', "%{$q}%")
                      ->orWhere('kelas', 'like', "%{$q}%"));
            })
            ->when($kelas !== '', function ($w) use ($kelas) {
                $w->whereHas('siswa', fn ($s) => $s->withTrashed()->where('kelas', $kelas));
            })
            ->orderByDesc('issued_at')
            ->orderByDesc('id')
            ->paginate(20, ['*'], 'riwayat_page')
            ->withQueryString();

        $routePrefix = auth()->user()->role_id == 2 ? 'petugas' : 'admin';

        return view('bebas-perpus.index', [
            'tab'            => $tab,
            'siswa'          => $siswaPage,
            'obligations'    => $obligations,
            'latestCerts'    => $latestCerts,
            'kelasList'      => $kelasList,
            'history'        => $history,
            'activeYear'     => AcademicYear::active(),
            'blockUnsettled' => $this->settings->getBool('clearance_block_if_unsettled', true),
            'filter'         => [
                'q'                => $q,
                'kelas'            => $kelas,
                'clearance_status' => $filter,
                'member_status'    => (string) $request->input('member_status', ''),
            ],
            'routePrefix'    => $routePrefix,
        ]);
    }

    /**
     * Terbitkan & cetak PDF Surat Bebas Pustaka untuk 1 siswa.
     */
    public function cetakSiswa(int $siswaId)
    {
        $this->authorize(PermissionKey::BEBAS_PERPUS_TERBITKAN);

        $siswa = Siswa::withTrashed()->findOrFail($siswaId);

        try {
            $cert = $this->clearanceService->issueCertificate($siswa, (int) auth()->id());
        } catch (DomainException $e) {
            return back()->with('toast_error', $e->getMessage());
        }

        return $this->renderSingleOrBatchPdf([
            [
                'siswa' => $siswa,
                'surat' => [
                    'nomor'   => $cert->certificate_number,
                    'tanggal' => $cert->issued_at,
                    'status'  => $cert->status,
                ],
            ],
        ], 'Bebas_Pustaka_' . ($siswa->nis ?: $siswa->nisn) . '.pdf');
    }

    /**
     * Unduh 1 PDF multi-halaman untuk seluruh siswa yang lolos pada 1 kelas.
     */
    public function cetakKelasPdf(Request $request)
    {
        $this->authorize(PermissionKey::BEBAS_PERPUS_TERBITKAN);

        $kelas = trim((string) $request->input('kelas'));
        if ($kelas === '') {
            return back()->with('toast_error', 'Pilih kelas terlebih dahulu untuk mengunduh PDF gabungan.');
        }

        $entries = $this->prepareClassEntries($kelas, $skipped);

        if (empty($entries)) {
            return back()->with('toast_error', "Tidak ada siswa di kelas {$kelas} yang memenuhi syarat cetak Bebas Pustaka.");
        }

        $safeKelas = preg_replace('/[^A-Za-z0-9_\-]/', '_', $kelas);
        return $this->renderSingleOrBatchPdf($entries, "Bebas_Pustaka_Kelas_{$safeKelas}.pdf");
    }

    /**
     * Unduh ZIP berisi PDF per siswa untuk 1 kelas atau semua kelas (streaming via ZipStream).
     */
    public function downloadKelasZip(Request $request)
    {
        $this->authorize(PermissionKey::BEBAS_PERPUS_TERBITKAN);

        $kelas   = trim((string) $request->input('kelas'));
        $skipped = [];
        $entries = $this->prepareClassEntries($kelas !== '' ? $kelas : null, $skipped);

        if (empty($entries)) {
            return back()->with('toast_error', 'Tidak ada siswa yang memenuhi syarat untuk diterbitkan Surat Bebas Pustaka.');
        }

        $cfg      = $this->clearanceService->letterConfig();
        $safeName = $kelas !== ''
            ? 'Bebas_Pustaka_' . preg_replace('/[^A-Za-z0-9_\-]/', '_', $kelas) . '.zip'
            : 'Bebas_Pustaka_Semua_Kelas.zip';

        return response()->streamDownload(function () use ($entries, $skipped, $cfg, $safeName) {
            $zip = new ZipStream(
                operationMode: OperationMode::NORMAL,
                defaultCompressionMethod: CompressionMethod::DEFLATE,
                enableZip64: false,
                defaultEnableZeroHeader: false,
                sendHttpHeaders: false,
                outputName: $safeName
            );

            foreach ($entries as $item) {
                $s = $item['siswa'];
                $pdfBytes = app('dompdf.wrapper')
                    ->loadView('keanggotaan.bebas-pustaka', [
                        'items'    => [$item],
                        'cfg'      => $cfg,
                        'bulan'    => ClearanceService::BULAN_INDO,
                        'logo'     => $cfg['logo_file'],
                        'stamp'    => $cfg['stamp_file'],
                        'htmlMode' => false,
                    ])
                    ->setPaper('a4', 'portrait')
                    ->output();

                $folder = preg_replace('/[^A-Za-z0-9_\- ]/', '_', $s->kelas ?: 'Tanpa_Kelas');
                $code   = preg_replace('/[^A-Za-z0-9_\-]/', '_', $s->nis ?: $s->nisn);
                $zip->addFile(
                    fileName: "{$folder}/{$code}_" . Str::slug($s->nama) . '.pdf',
                    data: $pdfBytes
                );
            }

            if (!empty($skipped)) {
                $note = "Daftar siswa yang dilewati karena masih memiliki kewajiban perpustakaan:\r\n\r\n";
                foreach ($skipped as $sk) {
                    $note .= "- {$sk['nisn']} | {$sk['nama']} ({$sk['kelas']}): " . implode(', ', $sk['reasons']) . "\r\n";
                }
                $zip->addFile(fileName: '_CATATAN_BELUM_BEBAS.txt', data: $note);
            }

            $zip->finish();
        }, $safeName, [
            'Content-Type' => 'application/zip',
        ]);
    }

    protected function prepareClassEntries(?string $kelas, ?array &$skipped = []): array
    {
        $skipped = [];
        $students = Siswa::query()
            ->where('status', 'active')
            ->when($kelas !== null && $kelas !== '', fn ($q) => $q->where('kelas', $kelas))
            ->orderBy('kelas')
            ->orderBy('nama')
            ->get();

        if ($students->isEmpty()) {
            return [];
        }

        $obligationsMap = $this->clearanceService->checkObligationsForMany($students->pluck('id')->all());
        $blockUnsettled = $this->settings->getBool('clearance_block_if_unsettled', true);
        $userId         = (int) auth()->id();

        $entries = [];
        foreach ($students as $s) {
            $ob = $obligationsMap[$s->id];
            if (!$ob['is_clear'] && $blockUnsettled) {
                $skipped[] = [
                    'nisn'    => $s->nisn,
                    'nama'    => $s->nama,
                    'kelas'   => $s->kelas,
                    'reasons' => $ob['reasons'],
                ];
                continue;
            }

            $cert = $this->clearanceService->issueCertificate($s, $userId);
            $entries[] = [
                'siswa' => $s,
                'surat' => [
                    'nomor'   => $cert->certificate_number,
                    'tanggal' => $cert->issued_at,
                    'status'  => $cert->status,
                ],
            ];
        }

        return $entries;
    }

    protected function renderSingleOrBatchPdf(array $entries, string $fileName)
    {
        $cfg = $this->clearanceService->letterConfig();

        if (app()->bound('dompdf.wrapper')) {
            return app('dompdf.wrapper')
                ->loadView('keanggotaan.bebas-pustaka', [
                    'items'    => $entries,
                    'cfg'      => $cfg,
                    'bulan'    => ClearanceService::BULAN_INDO,
                    'logo'     => $cfg['logo_file'],
                    'stamp'    => $cfg['stamp_file'],
                    'htmlMode' => false,
                ])
                ->setPaper('a4', 'portrait')
                ->download($fileName);
        }

        return view('keanggotaan.bebas-pustaka', [
            'items'    => $entries,
            'cfg'      => $cfg,
            'bulan'    => ClearanceService::BULAN_INDO,
            'logo'     => $cfg['logo_url'],
            'stamp'    => null,
            'htmlMode' => true,
        ]);
    }
}
