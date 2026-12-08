<?php

namespace App\Http\Controllers;

use App\Models\Denda;
use App\Services\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DendaController extends Controller
{
    public function index(Request $request)
    {
        $request->validate([
            'status' => 'nullable|in:unpaid,' . Denda::PAID . ',' . Denda::WAIVED,
        ]);

        $denda = Denda::with(['siswa', 'detail.buku', 'penerima'])
            ->when($request->status, function ($q, $s) {
                return $q->where('status', $s);
            })
            ->latest()
            ->paginate(20)
            ->appends($request->query());

        return view('denda.index', compact('denda'));
    }

    public function bayar(Denda $denda, ActivityLogger $logger)
    {
        DB::transaction(function () use ($denda, $logger) {
            $d = Denda::lockForUpdate()->findOrFail($denda->id);

            abort_unless(
                $d->bisaDiproses(),
                422,
                'Denda ini tidak bisa dibayar (sudah diproses atau buku belum dikembalikan).'
            );

            $d->update([
                'status'        => Denda::PAID,
                'dibayar_pada'  => now(),
                'diterima_oleh' => auth()->id(),
            ]);

            $logger->log(
                'denda.bayar',
                $d,
                "Pembayaran denda #{$d->id} sebesar Rp " . number_format((float) $d->total_denda, 0, ',', '.'),
                ['status' => Denda::UNPAID],
                ['status' => Denda::PAID]
            );
        });

        return back()->with('success', 'Pembayaran denda dicatat.')->with('toast_success', 'Pembayaran denda dicatat.');
    }

    public function dispensasi(Request $request, Denda $denda, ActivityLogger $logger)
    {
        $data = $request->validate([
            'alasan_dispensasi' => 'required|string|min:5|max:500',
        ]);

        DB::transaction(function () use ($denda, $data, $logger) {
            $d = Denda::lockForUpdate()->findOrFail($denda->id);

            abort_unless(
                $d->bisaDiproses(),
                422,
                'Denda ini tidak bisa didispensasi (sudah diproses atau buku belum dikembalikan).'
            );

            $d->update([
                'status'            => Denda::WAIVED,
                'alasan_dispensasi' => $data['alasan_dispensasi'],
                'dispensasi_oleh'   => auth()->id(),
            ]);

            $logger->log(
                'denda.dispensasi',
                $d,
                "Dispensasi denda #{$d->id}: {$data['alasan_dispensasi']}",
                ['status' => Denda::UNPAID],
                ['status' => Denda::WAIVED]
            );
        });

        return back()->with('success', 'Denda dihapus dengan dispensasi.')->with('toast_success', 'Denda dihapus dengan dispensasi.');
    }
}