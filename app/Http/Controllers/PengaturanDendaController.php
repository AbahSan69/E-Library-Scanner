<?php

namespace App\Http\Controllers;

use App\Enums\PermissionKey;
use App\Models\HariLibur;
use App\Models\SystemSetting;
use App\Services\ActivityLogger;
use App\Services\LibrarySettingService;
use Illuminate\Http\Request;

class PengaturanDendaController extends Controller
{
    public function index()
    {
        $this->authorize(PermissionKey::PENGATURAN_KELOLA);

        return view('denda.pengaturan', [
            'setting'   => SystemSetting::current(),
            'hariLibur' => HariLibur::orderBy('tanggal', 'desc')->paginate(15),
        ]);
    }

    public function update(Request $request, LibrarySettingService $settings, ActivityLogger $logger)
    {
        $this->authorize(PermissionKey::PENGATURAN_KELOLA);

        $data = $request->validate([
            'fine_rate_per_day' => 'required|integer|min:0',
            'grace_period_days' => 'required|integer|min:0',
        ]);

        $data['exclude_saturday'] = $request->boolean('exclude_saturday');
        $data['exclude_sunday']   = $request->boolean('exclude_sunday');
        $data['exclude_holidays'] = $request->boolean('exclude_holidays');

        $before = [
            'fine_rate_per_day' => $settings->getInt('fine_rate_per_day', 1000),
            'grace_period_days' => $settings->getInt('grace_period_days', 0),
            'exclude_saturday'  => $settings->getBool('exclude_saturday', false),
            'exclude_sunday'    => $settings->getBool('exclude_sunday', false),
            'exclude_holidays'  => $settings->getBool('exclude_holidays', false),
        ];

        $settings->setMany($data, 'fines', auth()->id());

        $logger->log('pengaturan.denda.ubah', null, 'Memperbarui aturan tarif & hari kerja denda', $before, $data);

        return back()->with('success', 'Pengaturan denda disimpan.');
    }

    public function tambahLibur(Request $request, ActivityLogger $logger)
    {
        $this->authorize(PermissionKey::PENGATURAN_KELOLA);

        $data = $request->validate([
            'tanggal'    => 'required|date|unique:hari_libur,tanggal',
            'keterangan' => 'nullable|string|max:255',
        ]);

        $libur = HariLibur::create($data);
        $logger->log('pengaturan.libur.tambah', $libur, "Menambah hari libur {$data['tanggal']}", null, $data);

        return back()->with('success', 'Hari libur ditambahkan.');
    }

    public function hapusLibur(HariLibur $hariLibur, ActivityLogger $logger)
    {
        $this->authorize(PermissionKey::PENGATURAN_KELOLA);

        $before = $hariLibur->only(['tanggal', 'keterangan']);
        $hariLibur->delete();
        $logger->log('pengaturan.libur.hapus', null, 'Menghapus hari libur', $before, null);

        return back()->with('success', 'Hari libur dihapus.');
    }
}
