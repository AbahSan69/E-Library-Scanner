<?php

namespace App\Services;

use App\Models\Denda;
use App\Models\DetailPeminjaman;
use App\Models\HariLibur;
use App\Models\SystemSetting;
use Carbon\Carbon;

class FineCalculator
{
    public function hitungHariTerlambat(Carbon $jatuhTempo, Carbon $akhir, ?SystemSetting $s = null): int
    {
        $cfg = $this->resolveConfig($s);

        $mulai = $jatuhTempo->copy()->startOfDay()->addDay();
        $akhir = $akhir->copy()->startOfDay();

        if ($akhir->lt($mulai)) {
            return 0;
        }

        $libur = [];
        if ($cfg['exclude_holidays']) {
            $libur = HariLibur::whereBetween('tanggal', [$mulai->toDateString(), $akhir->toDateString()])
                ->pluck('tanggal')
                ->map(fn ($d) => Carbon::parse($d)->toDateString())
                ->all();
        }

        $hari = 0;
        for ($d = $mulai->copy(); $d->lte($akhir); $d->addDay()) {
            if ($cfg['exclude_saturday'] && $d->isSaturday()) {
                continue;
            }
            if ($cfg['exclude_sunday'] && $d->isSunday()) {
                continue;
            }
            if (in_array($d->toDateString(), $libur, true)) {
                continue;
            }
            $hari++;
        }

        return max(0, $hari - $cfg['grace_period_days']);
    }

    public function catatPengembalian(DetailPeminjaman $detail, int $qty, ?Carbon $waktu = null): ?Denda
    {
        $detail->loadMissing('peminjaman');
        $waktu ??= now();
        $cfg = $this->resolveConfig();

        $jatuhTempo = Carbon::parse($detail->peminjaman->tanggal_kembali);
        $hari = $this->hitungHariTerlambat($jatuhTempo, $waktu);

        if ($hari === 0) {
            return null;
        }

        $tarif      = $cfg['fine_rate_per_day'];
        $perBuku    = $hari * $tarif;
        if ($cfg['max_fine_per_book'] > 0) {
            $perBuku = min($perBuku, $cfg['max_fine_per_book']);
        }
        $totalDenda = $perBuku * max(1, $qty);

        return Denda::create([
            'detail_peminjaman_id' => $detail->id,
            'siswa_id'             => $detail->peminjaman->siswa_id,
            'is_final'             => true,
            'tanggal_dikembalikan' => $waktu,
            'qty_terlambat'        => $qty,
            'hari_terlambat'       => $hari,
            'tarif_per_hari'       => $tarif,
            'total_denda'          => $totalDenda,
            'status'               => Denda::UNPAID,
        ]);
    }

    public function hitungBerjalan(DetailPeminjaman $detail): ?Denda
    {
        $detail->loadMissing('peminjaman');
        $cfg = $this->resolveConfig();

        $berjalan = Denda::where('detail_peminjaman_id', $detail->id)
            ->where('is_final', false)
            ->first();

        $jatuhTempo = Carbon::parse($detail->peminjaman->tanggal_kembali);
        $hari = $this->hitungHariTerlambat($jatuhTempo, now());

        if ($detail->status !== 'Dipinjam' || $detail->qty < 1 || $hari === 0) {
            if ($berjalan) {
                $berjalan->delete();
            }
            return null;
        }

        $qty     = (int) $detail->qty;
        $tarif   = $cfg['fine_rate_per_day'];
        $perBuku = $hari * $tarif;
        if ($cfg['max_fine_per_book'] > 0) {
            $perBuku = min($perBuku, $cfg['max_fine_per_book']);
        }

        return Denda::updateOrCreate(
            ['detail_peminjaman_id' => $detail->id, 'is_final' => false],
            [
                'siswa_id'       => $detail->peminjaman->siswa_id,
                'qty_terlambat'  => $qty,
                'hari_terlambat' => $hari,
                'tarif_per_hari' => $tarif,
                'total_denda'    => $perBuku * $qty,
                'status'         => Denda::UNPAID,
            ]
        );
    }

    protected function resolveConfig(?SystemSetting $explicit = null): array
    {
        if ($explicit !== null) {
            return [
                'fine_rate_per_day' => (int) $explicit->fine_rate_per_day,
                'grace_period_days' => (int) $explicit->grace_period_days,
                'max_fine_per_book' => 0,
                'exclude_saturday'  => (bool) $explicit->exclude_saturday,
                'exclude_sunday'    => (bool) $explicit->exclude_sunday,
                'exclude_holidays'  => (bool) $explicit->exclude_holidays,
            ];
        }

        /** @var LibrarySettingService $svc */
        $svc = app(LibrarySettingService::class);

        return [
            'fine_rate_per_day' => $svc->getInt('fine_rate_per_day', 1000),
            'grace_period_days' => $svc->getInt('grace_period_days', 0),
            'max_fine_per_book' => $svc->getInt('max_fine_per_book', 0),
            'exclude_saturday'  => $svc->getBool('exclude_saturday', false),
            'exclude_sunday'    => $svc->getBool('exclude_sunday', false),
            'exclude_holidays'  => $svc->getBool('exclude_holidays', false),
        ];
    }
}
