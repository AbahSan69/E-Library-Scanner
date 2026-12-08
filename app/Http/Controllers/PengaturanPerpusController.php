<?php

namespace App\Http\Controllers;

use App\Enums\PermissionKey;
use App\Http\Requests\UpdateAturanPerpusRequest;
use App\Http\Requests\UpdateProfilPerpusRequest;
use App\Models\AcademicYear;
use App\Models\HariLibur;
use App\Services\ActivityLogger;
use App\Services\BackupService;
use App\Services\LibrarySettingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Throwable;

class PengaturanPerpusController extends Controller
{
    public function index(Request $request, LibrarySettingService $settings, BackupService $backup)
    {
        $this->authorize(PermissionKey::PENGATURAN_KELOLA);

        $tab = $request->query('tab', 'profil');
        $allowedTabs = ['profil', 'aturan', 'tahun-ajaran', 'template', 'cadangan'];
        if (!in_array($tab, $allowedTabs, true)) {
            $tab = 'profil';
        }

        return view('pengaturan.index', [
            'tab'           => $tab,
            'cfg'           => $settings->all(),
            'hariLibur'     => HariLibur::orderByDesc('tanggal')->paginate(10, ['*'], 'libur_page')->appends(['tab' => 'aturan']),
            'academicYears' => AcademicYear::orderByDesc('start_date')->get(),
            'backups'       => ((int) auth()->user()->role_id === 1) ? $backup->listBackups() : [],
        ]);
    }

    public function updateProfil(UpdateProfilPerpusRequest $request, LibrarySettingService $settings, ActivityLogger $logger)
    {
        $this->authorize(PermissionKey::PENGATURAN_KELOLA);

        $data = $request->validated();
        unset($data['logo']);

        if ($request->hasFile('logo')) {
            $file = $request->file('logo');
            $ext = strtolower($file->getClientOriginalExtension() ?: 'png');
            $dir = public_path('uploads' . DIRECTORY_SEPARATOR . 'library');
            if (!is_dir($dir)) {
                @mkdir($dir, 0777, true);
            }
            $filename = 'logo-' . now()->format('YmdHis') . '.' . $ext;
            $target   = $dir . DIRECTORY_SEPARATOR . $filename;
            if (!@copy($file->getRealPath(), $target)) {
                $file->move($dir, $filename);
            }
            $data['school_logo_path'] = 'uploads/library/' . $filename;
        }

        $settings->setMany($data, 'profile', auth()->id());
        $logger->log('pengaturan.profil.ubah', null, 'Memperbarui profil & identitas perpustakaan', null, $data);

        return redirect()->route('admin.pengaturan.index', ['tab' => 'profil'])
            ->with('toast_success', 'Profil perpustakaan berhasil disimpan.');
    }

    public function updateAturan(UpdateAturanPerpusRequest $request, LibrarySettingService $settings, ActivityLogger $logger)
    {
        $this->authorize(PermissionKey::PENGATURAN_KELOLA);

        $data = $request->validated();
        $data['exclude_saturday']                 = $request->boolean('exclude_saturday');
        $data['exclude_sunday']                   = $request->boolean('exclude_sunday');
        $data['exclude_holidays']                 = $request->boolean('exclude_holidays');
        $data['prevent_duplicate_textbook_title'] = $request->boolean('prevent_duplicate_textbook_title');
        $data['clearance_block_if_unsettled']     = $request->boolean('clearance_block_if_unsettled');

        $settings->setMany($data, 'rules', auth()->id());
        $logger->log('pengaturan.aturan.ubah', null, 'Memperbarui aturan sirkulasi & denda perpustakaan', null, $data);

        return redirect()->route('admin.pengaturan.index', ['tab' => 'aturan'])
            ->with('toast_success', 'Aturan sirkulasi & denda berhasil diperbarui.');
    }

    public function updateTemplate(Request $request, LibrarySettingService $settings, ActivityLogger $logger)
    {
        $this->authorize(PermissionKey::PENGATURAN_KELOLA);

        $data = $request->validate([
            'clearance_number_pattern' => ['required', 'string', 'max:100'],
            'card_title_text'          => ['required', 'string', 'max:100'],
            'print_footer_note'        => ['nullable', 'string', 'max:255'],
        ]);

        $data['print_header_enabled'] = $request->boolean('print_header_enabled');

        $settings->setMany($data, 'templates', auth()->id());
        $logger->log('pengaturan.template.ubah', null, 'Memperbarui pengaturan template cetak dokumen', null, $data);

        return redirect()->route('admin.pengaturan.index', ['tab' => 'template'])
            ->with('toast_success', 'Pengaturan template cetak berhasil disimpan.');
    }

    public function storeAcademicYear(Request $request, ActivityLogger $logger)
    {
        $this->authorize(PermissionKey::PENGATURAN_KELOLA);

        $data = $request->validate([
            'name'       => ['required', 'string', 'max:30', 'unique:academic_years,name'],
            'start_date' => ['required', 'date'],
            'end_date'   => ['required', 'date', 'after:start_date'],
            'notes'      => ['nullable', 'string', 'max:255'],
        ]);

        $year = AcademicYear::create([
            'name'       => $data['name'],
            'start_date' => $data['start_date'],
            'end_date'   => $data['end_date'],
            'notes'      => $data['notes'] ?? null,
            'is_active'  => AcademicYear::count() === 0,
        ]);

        $logger->log('pengaturan.tahun_ajaran.tambah', $year, "Menambahkan tahun ajaran {$year->name}");

        return redirect()->route('admin.pengaturan.index', ['tab' => 'tahun-ajaran'])
            ->with('toast_success', "Tahun ajaran {$year->name} berhasil ditambahkan.");
    }

    public function activateAcademicYear(AcademicYear $academicYear, ActivityLogger $logger)
    {
        $this->authorize(PermissionKey::PENGATURAN_KELOLA);

        $academicYear->activate();
        $logger->log('pengaturan.tahun_ajaran.aktifkan', $academicYear, "Mengaktifkan tahun ajaran {$academicYear->name}");

        return redirect()->route('admin.pengaturan.index', ['tab' => 'tahun-ajaran'])
            ->with('toast_success', "Tahun ajaran {$academicYear->name} sekarang aktif.");
    }

    public function destroyAcademicYear(AcademicYear $academicYear, ActivityLogger $logger)
    {
        $this->authorize(PermissionKey::PENGATURAN_KELOLA);

        if ($academicYear->is_active) {
            return redirect()->route('admin.pengaturan.index', ['tab' => 'tahun-ajaran'])
                ->with('toast_error', 'Tidak dapat menghapus tahun ajaran yang sedang aktif.');
        }

        $nama = $academicYear->name;
        $academicYear->delete();
        $logger->log('pengaturan.tahun_ajaran.hapus', null, "Menghapus tahun ajaran {$nama}");

        return redirect()->route('admin.pengaturan.index', ['tab' => 'tahun-ajaran'])
            ->with('toast_success', "Tahun ajaran {$nama} berhasil dihapus.");
    }

    public function createBackup(BackupService $backup, ActivityLogger $logger)
    {
        $this->authorize(PermissionKey::PENGATURAN_KELOLA);
        abort_unless((int) auth()->user()->role_id === 1, 403, 'Fitur cadangan hanya untuk Admin.');

        try {
            $result = $backup->createBackup();
            $logger->log('pengaturan.backup.buat', null, "Membuat cadangan database: {$result['name']}");

            return redirect()->route('admin.pengaturan.index', ['tab' => 'cadangan'])
                ->with('toast_success', "Cadangan '{$result['name']}' berhasil dibuat.");
        } catch (Throwable $e) {
            return redirect()->route('admin.pengaturan.index', ['tab' => 'cadangan'])
                ->with('toast_error', 'Gagal membuat cadangan: ' . $e->getMessage());
        }
    }

    public function downloadBackup(string $filename, BackupService $backup, ActivityLogger $logger)
    {
        $this->authorize(PermissionKey::PENGATURAN_KELOLA);
        abort_unless((int) auth()->user()->role_id === 1, 403, 'Fitur cadangan hanya untuk Admin.');

        try {
            $path = $backup->resolveSafePath($filename);
            $name = basename($path);
            $logger->log('pengaturan.backup.unduh', null, "Mengunduh cadangan: {$name}");

            return response()->streamDownload(function () use ($path) {
                $stream = fopen($path, 'rb');
                if ($stream !== false) {
                    fpassthru($stream);
                    fclose($stream);
                }
            }, $name);
        } catch (Throwable $e) {
            return redirect()->route('admin.pengaturan.index', ['tab' => 'cadangan'])
                ->with('toast_error', $e->getMessage());
        }
    }

    public function deleteBackup(string $filename, BackupService $backup, ActivityLogger $logger)
    {
        $this->authorize(PermissionKey::PENGATURAN_KELOLA);
        abort_unless((int) auth()->user()->role_id === 1, 403, 'Fitur cadangan hanya untuk Admin.');

        try {
            $backup->deleteBackup($filename);
            $logger->log('pengaturan.backup.hapus', null, "Menghapus cadangan: " . basename($filename));

            return redirect()->route('admin.pengaturan.index', ['tab' => 'cadangan'])
                ->with('toast_success', 'File cadangan berhasil dihapus.');
        } catch (Throwable $e) {
            return redirect()->route('admin.pengaturan.index', ['tab' => 'cadangan'])
                ->with('toast_error', $e->getMessage());
        }
    }
}
