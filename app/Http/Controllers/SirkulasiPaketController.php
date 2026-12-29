<?php

namespace App\Http\Controllers;

use App\Enums\CollectionType;
use App\Exports\SirkulasiPaketExport;
use App\Http\Requests\StorePeminjamanRequest;
use Maatwebsite\Excel\Facades\Excel;
use App\Models\AcademicYear;
use App\Models\Buku;
use App\Models\Siswa;
use App\Models\TextbookLoan;
use App\Services\SirkulasiPaketService;
use DomainException;
use Illuminate\Http\Request;

class SirkulasiPaketController extends Controller
{
    public function index(Request $request)
    {
        $tab = $request->query('tab', 'pinjam');
        if (!in_array($tab, ['pinjam', 'kembali', 'daftar'], true)) {
            $tab = 'pinjam';
        }

        $activeYear = AcademicYear::active();
        $defaultDueDate = $activeYear && $activeYear->end_date
            ? $activeYear->end_date->toDateString()
            : now()->addYear()->toDateString();

        $loansQuery = TextbookLoan::with(['siswa', 'buku', 'bookCopy'])
            ->when($request->filled('q'), function ($q) use ($request) {
                $term = trim((string) $request->q);
                $q->where(function ($w) use ($term) {
                    $w->whereHas('siswa', fn ($s) => $s->where('nama', 'like', "%{$term}%")->orWhere('nisn', 'like', "%{$term}%"))
                      ->orWhereHas('buku', fn ($b) => $b->where('judul', 'like', "%{$term}%"));
                });
            })
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->when($request->filled('dari'), fn ($q) => $q->whereDate('borrowed_at', '>=', $request->dari))
            ->when($request->filled('sampai'), fn ($q) => $q->whereDate('borrowed_at', '<=', $request->sampai))
            ->orderByDesc('id');

        $loans = $loansQuery->paginate(25)->appends($request->query());

        return view('sirkulasi-paket.index', [
            'tab'            => $tab,
            'activeYear'     => $activeYear,
            'defaultDueDate' => $defaultDueDate,
            'loans'          => $loans,
            'paketBooks'     => Buku::paket()->where('stok', '>', 0)->orderBy('judul')->get(['id', 'no_barcode', 'kode_buku', 'judul', 'kelas_sasaran', 'stok']),
        ]);
    }

    public function pinjam(StorePeminjamanRequest $request, SirkulasiPaketService $service)
    {
        try {
            $created = $service->pinjam(
                (int) $request->validated()['siswa_id'],
                $request->parsedItems(),
                $request->validated()['tanggal_kembali'],
                auth()->id()
            );

            return redirect()->route($this->routePrefix() . '.sirkulasi_paket.index', ['tab' => 'pinjam'])
                ->with('toast_success', count($created) . ' buku paket berhasil dipinjamkan.');
        } catch (DomainException $e) {
            return back()->with('toast_error', $e->getMessage())->withInput();
        }
    }

    /** AJAX: daftar buku paket yang sedang dipinjam oleh siswa tertentu */
    public function pinjamanSiswa(Siswa $siswa)
    {
        $loans = TextbookLoan::with(['buku:id,judul,kode_buku,no_barcode,mapel,kelas_sasaran', 'bookCopy:id,barcode'])
            ->where('siswa_id', $siswa->id)
            ->aktif()
            ->orderBy('id')
            ->get()
            ->map(fn (TextbookLoan $l) => [
                'id'            => $l->id,
                'judul'         => optional($l->buku)->judul,
                'kode_buku'     => optional($l->buku)->kode_buku,
                'mapel'         => optional($l->buku)->mapel,
                'kelas_sasaran' => optional($l->buku)->kelas_sasaran,
                'copy_barcode'  => optional($l->bookCopy)->barcode,
                'borrowed_at'   => optional($l->borrowed_at)->format('d/m/Y'),
                'due_date'      => optional($l->due_date)->format('d/m/Y'),
            ]);

        return response()->json([
            'siswa' => [
                'id'    => $siswa->id,
                'nama'  => $siswa->nama,
                'nisn'  => $siswa->nisn,
                'kelas' => $siswa->kelas,
            ],
            'loans' => $loans,
        ]);
    }

    public function kembali(Request $request, SirkulasiPaketService $service)
    {
        $data = $request->validate([
            'siswa_id'     => ['required', 'integer', 'exists:siswa,id'],
            'loan_ids'     => ['required', 'array', 'min:1'],
            'loan_ids.*'   => ['integer', 'exists:textbook_loans,id'],
            'conditions'   => ['nullable', 'array'],
            'conditions.*' => ['nullable', 'in:baik,rusak_ringan,rusak_berat'],
            'notes'        => ['nullable', 'array'],
            'notes.*'      => ['nullable', 'string', 'max:255'],
        ], [
            'loan_ids.required' => 'Pilih minimal 1 buku paket yang akan dikembalikan.',
        ]);

        try {
            $count = $service->kembalikanBanyak(
                (int) $data['siswa_id'],
                $data['loan_ids'],
                auth()->id(),
                $data['conditions'] ?? [],
                $data['notes'] ?? []
            );

            return redirect()->route($this->routePrefix() . '.sirkulasi_paket.index', ['tab' => 'kembali'])
                ->with('toast_success', "{$count} buku paket berhasil dikembalikan.");
        } catch (DomainException $e) {
            return back()->with('toast_error', $e->getMessage());
        }
    }

    public function export(Request $request)
    {
        return Excel::download(
            new SirkulasiPaketExport(
                $request->query('q'),
                $request->query('status'),
                $request->query('dari'),
                $request->query('sampai')
            ),
            'sirkulasi_buku_paket_' . now()->format('Ymd_His') . '.xlsx'
        );
    }
}
