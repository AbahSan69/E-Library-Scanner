<?php

namespace App\Http\Controllers;

use App\Enums\PermissionKey;
use App\Exports\SiswaDirectoryExport;
use App\Exports\SiswaFormatExport;
use App\Imports\SiswaImport;
use App\Models\Siswa;
use App\Services\ActivityLogger;
use App\Services\ClearanceService;
use App\Services\KeanggotaanService;
use Barryvdh\DomPDF\Facade\Pdf;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Facades\Excel;
use SimpleSoftwareIO\QrCode\Facades\QrCode;
use ZipStream\CompressionMethod;
use ZipStream\OperationMode;
use ZipStream\ZipStream;

class SiswaController extends Controller
{
    public function index(Request $request)
    {
        $this->authorize(PermissionKey::ANGGOTA_KELOLA);

        $includeArchived = $request->input('status') === 'archived' || $request->boolean('with_archived');
        $query = $includeArchived ? Siswa::withTrashed() : Siswa::query();

        if ($request->input('status') === 'archived') {
            $query->onlyTrashed();
        } elseif ($request->filled('status') && isset(Siswa::statusList()[$request->input('status')])) {
            $query->where('status', $request->input('status'));
        }

        if ($request->filled('q')) {
            $term = trim((string) $request->input('q'));
            $query->where(function ($q) use ($term) {
                $q->where('nama', 'like', "%{$term}%")
                  ->orWhere('nisn', 'like', "%{$term}%")
                  ->orWhere('nis', 'like', "%{$term}%")
                  ->orWhere('barcode', 'like', "%{$term}%")
                  ->orWhere('kelas', 'like', "%{$term}%");
            });
        }

        if ($request->filled('kelas')) {
            $query->where('kelas', $request->input('kelas'));
        }

        $kelasList = Siswa::query()
            ->whereNotNull('kelas')
            ->where('kelas', '!=', '')
            ->distinct()
            ->orderBy('kelas')
            ->pluck('kelas');

        // Ringkasan jumlah siswa aktif & bertanggungan per kelas untuk modal Arsip Kelulusan 2 langkah
        $activeByClass = Siswa::query()
            ->where('status', 'active')
            ->whereNotNull('kelas')
            ->where('kelas', '!=', '')
            ->selectRaw('kelas, COUNT(*) as total')
            ->groupBy('kelas')
            ->orderBy('kelas')
            ->pluck('total', 'kelas');

        $total_siswa = (clone $query)->count();
        $siswa = $query->orderBy('kelas')->orderBy('nama')->paginate(25)->withQueryString();

        $routePrefix = auth()->user()->role_id == 2 ? 'petugas' : 'admin';

        return view('siswa.siswa', [
            'siswa'         => $siswa,
            'total_siswa'   => $total_siswa,
            'kelasList'     => $kelasList,
            'activeByClass' => $activeByClass,
            'routePrefix'   => $routePrefix,
        ]);
    }

    public function simpan_siswa(Request $request, ActivityLogger $logger)
    {
        $this->authorize(PermissionKey::ANGGOTA_KELOLA);

        $validator = Validator::make($request->all(), [
            'nis'           => 'nullable|string|max:25',
            'nisn'          => ['required', 'string', 'max:12', Rule::unique('siswa', 'nisn')],
            'nama'          => 'required|string|max:100',
            'kelas'         => 'required|string|max:100',
            'jenis_kelamin' => 'required|in:L,P',
            'tanggal_lahir' => 'nullable|date',
            'alamat'        => 'nullable|string|max:100',
            'no_hp'         => 'nullable|string|max:30',
            'foto'          => 'nullable|file|mimes:jpg,jpeg,png|max:2048',
        ]);

        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput();
        }

        DB::beginTransaction();

        try {
            $fotoPath = $this->storePhotoSafely($request);
            $nis      = trim((string) $request->input('nis')) ?: null;
            $nisn     = trim((string) $request->input('nisn'));

            $siswa = Siswa::create([
                'nis'           => $nis,
                'nisn'          => $nisn,
                'barcode'       => Siswa::generateUniqueBarcode($nis, $nisn),
                'nama'          => trim((string) $request->input('nama')),
                'kelas'         => trim((string) $request->input('kelas')),
                'jenis_kelamin' => $request->input('jenis_kelamin'),
                'tanggal_lahir' => $request->input('tanggal_lahir') ?: null,
                'alamat'        => trim((string) $request->input('alamat')) ?: '-',
                'no_hp'         => trim((string) $request->input('no_hp')) ?: '-',
                'foto_path'     => $fotoPath,
                'status'        => 'active',
            ]);

            $logger->log('anggota.tambah', $siswa, "Menambahkan siswa {$siswa->nama} ({$siswa->nisn})", null, [
                'nis'     => $siswa->nis,
                'nisn'    => $siswa->nisn,
                'barcode' => $siswa->barcode,
                'kelas'   => $siswa->kelas,
            ]);

            DB::commit();

            $prefix = auth()->user()->role_id == 2 ? 'petugas' : 'admin';
            return redirect()->route($prefix . '.siswa')
                ->with('toast_success', 'Data siswa berhasil ditambahkan!');
        } catch (Exception $e) {
            DB::rollBack();
            return redirect()->back()->with('toast_error', 'Terjadi kesalahan saat menyimpan data siswa.')->withInput();
        }
    }

    public function import_excel(Request $request, ActivityLogger $logger)
    {
        $this->authorize(PermissionKey::ANGGOTA_KELOLA);

        $request->validate([
            'file' => [
                'required',
                'file',
                'max:5120',
                function ($attribute, $value, $fail) {
                    $ext  = strtolower((string) $value->getClientOriginalExtension());
                    $mime = strtolower((string) $value->getMimeType());
                    $allowedExts  = ['xlsx', 'xls', 'csv'];
                    $allowedMimes = [
                        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                        'application/vnd.ms-excel',
                        'application/zip',
                        'application/octet-stream',
                        'text/csv',
                        'text/plain',
                        'application/csv',
                        'text/x-csv',
                        'text/comma-separated-values',
                    ];

                    if (!in_array($ext, $allowedExts, true) || !in_array($mime, $allowedMimes, true)) {
                        $fail('File impor harus berformat .xlsx, .xls, atau .csv yang valid.');
                    }
                },
            ],
        ], [
            'file.max' => 'Ukuran file impor maksimal 5 MB.',
        ]);

        $file   = $request->file('file');
        $ext    = strtolower((string) $file->getClientOriginalExtension());
        $import = new SiswaImport();

        try {
            $import->importUploadedFile($file);
        } catch (\Throwable $e) {
            return back()->with('toast_error', 'Gagal memproses file Excel: ' . $e->getMessage());
        }

        $logger->log('anggota.import', null, 'Impor Excel data siswa', null, [
            'inserted' => $import->insertedCount,
            'updated'  => $import->updatedCount,
            'failed'   => $import->failedCount,
        ]);

        $prefix = auth()->user()->role_id == 2 ? 'petugas' : 'admin';
        $ringkasan = "Hasil Impor Siswa: {$import->insertedCount} baru, {$import->updatedCount} diperbarui"
            . ($import->failedCount > 0 ? ", {$import->failedCount} baris gagal." : '.');

        $redirect = redirect()->route($prefix . '.siswa');

        if ($import->failedCount > 0) {
            $redirect->with('toast_warning', $ringkasan)
                ->with('import_errors', array_slice($import->rowErrors, 0, 50));
        } else {
            $redirect->with('toast_success', $ringkasan);
        }

        return $redirect;
    }

    public function edit_siswa(Request $request, ActivityLogger $logger)
    {
        $this->authorize(PermissionKey::ANGGOTA_KELOLA);

        $idSiswa = (int) $request->input('id');
        $siswa   = Siswa::withTrashed()->findOrFail($idSiswa);

        $validator = Validator::make($request->all(), [
            'nis'           => 'nullable|string|max:25',
            'nisn'          => ['required', 'string', 'max:12', Rule::unique('siswa', 'nisn')->ignore($siswa->id)],
            'nama'          => 'required|string|max:100',
            'kelas'         => 'required|string|max:100',
            'jenis_kelamin' => 'required|in:L,P',
            'tanggal_lahir' => 'nullable|date',
            'alamat'        => 'nullable|string|max:100',
            'no_hp'         => 'nullable|string|max:30',
            'foto'          => 'nullable|file|mimes:jpg,jpeg,png|max:2048',
        ]);

        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput();
        }

        DB::beginTransaction();

        try {
            $before = $siswa->only(['nis', 'nisn', 'nama', 'kelas', 'status']);
            $nis    = trim((string) $request->input('nis')) ?: null;
            $nisn   = trim((string) $request->input('nisn'));

            $data = [
                'nis'           => $nis,
                'nisn'          => $nisn,
                'nama'          => trim((string) $request->input('nama')),
                'kelas'         => trim((string) $request->input('kelas')),
                'jenis_kelamin' => $request->input('jenis_kelamin'),
                'tanggal_lahir' => $request->input('tanggal_lahir') ?: null,
                'alamat'        => trim((string) $request->input('alamat')) ?: '-',
                'no_hp'         => trim((string) $request->input('no_hp')) ?: '-',
            ];

            if ($request->filled('status')) {
                $data['status'] = $request->input('status');
            }

            if ($newFoto = $this->storePhotoSafely($request)) {
                $data['foto_path'] = $newFoto;
            }

            // Perbarui barcode bila masih memakai pola default lama dan NIS/NISN berubah
            if (empty($siswa->barcode) || $siswa->barcode === 'SIS-' . $before['nisn'] || ($before['nis'] && $siswa->barcode === 'SIS-' . $before['nis'])) {
                $data['barcode'] = Siswa::generateUniqueBarcode($nis, $nisn, $siswa->id);
            }

            $siswa->update($data);

            $logger->log('anggota.ubah', $siswa, "Memperbarui data siswa {$siswa->nama}", $before, $siswa->only(['nis', 'nisn', 'nama', 'kelas', 'status']));

            DB::commit();

            $prefix = auth()->user()->role_id == 2 ? 'petugas' : 'admin';
            return redirect()->route($prefix . '.siswa')
                ->with('toast_success', 'Data siswa berhasil diperbarui!');
        } catch (Exception $e) {
            DB::rollBack();
            return redirect()->back()->with('toast_error', 'Terjadi kesalahan saat memperbarui data.');
        }
    }

    /**
     * Pratinjau jumlah siswa & tanggungan sebelum Arsip Kelulusan per Kelas (Langkah 1 dari Konfirmasi 2 Langkah).
     */
    public function previewArsipKelas(Request $request, ClearanceService $clearanceService)
    {
        $this->authorize(PermissionKey::ANGGOTA_KELOLA);

        $kelas = trim((string) $request->query('kelas'));
        $siswa = Siswa::query()->where('kelas', $kelas)->orderBy('nama')->get(['id', 'nisn', 'nama', 'kelas']);

        if ($siswa->isEmpty()) {
            return response()->json([
                'ok'           => false,
                'total_siswa'  => 0,
                'unsettled'    => [],
                'message'      => 'Tidak ada siswa aktif di kelas ini.',
            ]);
        }

        $obligations = $clearanceService->checkObligationsForMany($siswa->pluck('id')->all());
        $unsettled   = [];
        foreach ($siswa as $s) {
            $ob = $obligations[$s->id];
            if (!$ob['is_clear']) {
                $unsettled[] = [
                    'nisn'    => $s->nisn,
                    'nama'    => $s->nama,
                    'reasons' => implode(', ', $ob['reasons']),
                ];
            }
        }

        return response()->json([
            'ok'              => true,
            'kelas'           => $kelas,
            'total_siswa'     => $siswa->count(),
            'clear_count'     => $siswa->count() - count($unsettled),
            'unsettled_count' => count($unsettled),
            'unsettled'       => array_slice($unsettled, 0, 25),
        ]);
    }

    /**
     * Eksekusi Arsip / Kelulusan Siswa per Kelas (Langkah 2 Konfirmasi 2 Langkah: soft delete + status lulus).
     */
    public function arsipkanKelas(Request $request, KeanggotaanService $keanggotaanService)
    {
        $this->authorize(PermissionKey::ANGGOTA_KELOLA);

        $data = $request->validate([
            'kelas'             => 'required|string|max:100',
            'tahun_lulus'       => 'required|integer|min:2000|max:2100',
            'konfirmasi_arsip'  => 'required|in:ARSIPKAN',
        ], [
            'konfirmasi_arsip.in' => 'Ketik kata ARSIPKAN dengan benar pada langkah konfirmasi ke-2.',
        ]);

        $res = $keanggotaanService->arsipkanKelas(
            $data['kelas'],
            (int) $data['tahun_lulus'],
            $request->boolean('paksa'),
            (int) auth()->id()
        );

        if (!$res['ok']) {
            return back()
                ->with('toast_error', $res['pesan'])
                ->with('arsip_ditahan', $res['ditahan'] ?? []);
        }

        $msg = "Kelas {$data['kelas']} berhasil diarsipkan ({$res['archived']} siswa berstatus Lulus).";
        if (!empty($res['ditahan'])) {
            $msg .= ' ' . count($res['ditahan']) . ' siswa ditahan karena masih memiliki tanggungan.';
        }

        return back()
            ->with('toast_success', $msg)
            ->with('arsip_ditahan', $res['ditahan'] ?? []);
    }

    public function hapus_siswa($id)
    {
        $prefix = auth()->user()->role_id == 2 ? 'petugas' : 'admin';
        return redirect()->route($prefix . '.keanggotaan.index')
            ->with('error', 'Data siswa tidak boleh dihapus permanen. Gunakan fitur Arsipkan Kelas (kelulusan) atau ubah status keanggotaan.');
    }

    public function download_format()
    {
        $this->authorize(PermissionKey::ANGGOTA_KELOLA);
        return Excel::download(new SiswaFormatExport(), 'template_import_siswa.xlsx');
    }

    public function export_excel(Request $request)
    {
        $this->authorize(PermissionKey::ANGGOTA_KELOLA);

        $includeArchived = $request->input('status') === 'archived' || $request->boolean('with_archived');

        return Excel::download(
            new SiswaDirectoryExport(
                $request->input('q'),
                $request->input('kelas'),
                $request->input('status'),
                $includeArchived
            ),
            'direktori_siswa_' . now()->format('Ymd_His') . '.xlsx'
        );
    }

    public function qrSiswa($id)
    {
        $this->authorize(PermissionKey::KARTU_CETAK);
        $siswa = Siswa::withTrashed()->findOrFail($id);

        $qr = QrCode::format('svg')->size(300)->generate($siswa->kode_kartu);

        return response($qr)
            ->header('Content-Type', 'image/svg+xml')
            ->header('Content-Disposition', 'attachment; filename="' . $siswa->kode_kartu . '.svg"');
    }

    public function qrBulk(Request $request)
    {
        $this->authorize(PermissionKey::KARTU_CETAK);
        $ids = $request->input('ids', []);
        if (empty($ids)) {
            return back()->with('toast_error', 'Tidak ada data dipilih.');
        }

        $siswas  = Siswa::withTrashed()->whereIn('id', $ids)->get();
        $zipName = 'qr_siswa_' . now()->format('Ymd_His') . '.zip';

        return response()->streamDownload(function () use ($siswas, $zipName) {
            $zip = new ZipStream(
                operationMode: OperationMode::NORMAL,
                defaultCompressionMethod: CompressionMethod::DEFLATE,
                enableZip64: false,
                defaultEnableZeroHeader: false,
                sendHttpHeaders: false,
                outputName: $zipName
            );

            foreach ($siswas as $siswa) {
                $svg = QrCode::format('svg')->size(300)->generate($siswa->kode_kartu);
                $zip->addFile(fileName: $siswa->kode_kartu . '.svg', data: (string) $svg);
            }

            $zip->finish();
        }, $zipName, ['Content-Type' => 'application/zip']);
    }

    public function barcodeSiswa($id)
    {
        $this->authorize(PermissionKey::KARTU_CETAK);
        $siswa = Siswa::withTrashed()->findOrFail($id);

        $customPaper = [0, 0, 6 * 28.35, 3 * 28.35];
        $pdf = Pdf::loadView('siswa.barcode', compact('siswa'))
            ->setPaper($customPaper, 'landscape');

        return $pdf->download($siswa->kode_kartu . ' - ' . $siswa->nama . '.pdf');
    }

    public function barcodeBulk(Request $request, KartuKelasController $kartuKelasController)
    {
        return $kartuKelasController->kartuTerpilih($request);
    }

    public function downloadZipKartu(Request $request, KartuKelasController $kartuKelasController)
    {
        return $kartuKelasController->zipKartu($request);
    }

    protected function storePhotoSafely(Request $request): ?string
    {
        if (!$request->hasFile('foto') || !$request->file('foto')->isValid()) {
            return null;
        }

        $file = $request->file('foto');
        $ext  = strtolower($file->guessExtension() ?: $file->getClientOriginalExtension() ?: 'jpg');
        if (!in_array($ext, ['jpg', 'jpeg', 'png'], true)) {
            $ext = 'jpg';
        }

        $filename = 'student_photos/' . Str::uuid() . '.' . $ext;
        Storage::disk('local')->put('private/' . $filename, file_get_contents($file->getRealPath()));

        return $filename;
    }
}
