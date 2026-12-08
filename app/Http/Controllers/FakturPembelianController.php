<?php

namespace App\Http\Controllers;

use App\Models\Buku;
use App\Models\FakturPembelian;
use App\Services\PengadaanBukuService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Facades\Excel;
use App\Exports\FakturFormatExport;
use App\Exports\FakturPembelianExport;
use App\Imports\FakturPembelianImport;

class FakturPembelianController extends Controller
{
    public function __construct(private PengadaanBukuService $service)
    {
    }

    /** Simpan faktur dari modal "Catat Pengadaan" */
    public function simpan(Request $request)
    {
        $data = $request->validate([
            'no_faktur'      => 'required|string|max:100|unique:faktur_pembelian,no_faktur',
            'tanggal'        => 'required|date',
            'sumber_dana'    => ['required', Rule::in(FakturPembelian::SUMBER_DANA)],
            'supplier'       => 'required|string|max:150',
            'catatan'        => 'nullable|string|max:500',
            'items'          => 'required|array|min:1',
            'items.*.kode'   => 'required|string|max:50',
            'items.*.qty'    => 'required|integer|min:1',
            'items.*.harga'  => 'required|integer|min:0',
        ], [
            'no_faktur.unique' => 'No. faktur sudah tercatat.',
            'items.required'   => 'Minimal 1 item buku.',
        ]);

        // Cocokkan kode ke buku (kode_buku atau no_barcode EAN13)
        $kodeList = collect($data['items'])->pluck('kode')->map(fn ($k) => trim($k))->unique()->values();

        $peta = [];
        Buku::whereIn('kode_buku', $kodeList)->orWhereIn('no_barcode', $kodeList)->get()
            ->each(function ($b) use (&$peta) {
                if ($b->kode_buku)  $peta[$b->kode_buku]  = $b;
                if ($b->no_barcode) $peta[$b->no_barcode] = $b;
            });

        $tidakKetemu = $kodeList->reject(fn ($k) => isset($peta[$k]));
        if ($tidakKetemu->isNotEmpty()) {
            return back()->withInput()->with(
                'toast_error',
                'Kode buku tidak ditemukan: ' . $tidakKetemu->implode(', ') . '. Daftarkan dulu lewat "Tambah Judul Baru".'
            );
        }

        $items = collect($data['items'])->map(fn ($it) => [
            'buku'  => $peta[trim($it['kode'])],
            'qty'   => $it['qty'],
            'harga' => $it['harga'],
        ])->all();

        try {
            $faktur = $this->service->simpanFaktur($data, $items);
        } catch (\Throwable $e) {
            return back()->withInput()->with('toast_error', 'Gagal menyimpan faktur: ' . $e->getMessage());
        }

        return redirect(route($this->routePrefix() . '.buku') . '#faktur')
            ->with('toast_success', "Faktur {$faktur->no_faktur} tersimpan, stok buku bertambah.");
    }

    /** Hapus faktur + kembalikan stok */
    public function hapus(FakturPembelian $faktur)
    {
        $no = $faktur->no_faktur;
        $this->service->hapusFaktur($faktur);

        return redirect(route($this->routePrefix() . '.buku') . '#faktur')
            ->with('toast_success', "Faktur {$no} dihapus, stok dikembalikan.");
    }

    /** Download template import faktur */
    public function template()
    {
        return Excel::download(new FakturFormatExport, 'format_import_faktur.xlsx');
    }

    /** Download rekap semua faktur */
    public function export()
    {
        return Excel::download(new FakturPembelianExport, 'faktur_pembelian_' . now()->format('Ymd_His') . '.xlsx');
    }

    /** Import faktur dari Excel (all-or-nothing) */
    public function import(Request $request)
    {
        $request->validate(['file' => 'required|mimes:xlsx,xls,csv']);

        $import = new FakturPembelianImport($this->service);

        try {
            Excel::import($import, $request->file('file'));
        } catch (\Throwable $e) {
            return redirect(route($this->routePrefix() . '.buku') . '#faktur')
                ->with('toast_error', 'Kesalahan: ' . $e->getMessage());
        }

        if ($import->errors) {
            $tampil = array_slice($import->errors, 0, 20);
            if (count($import->errors) > 20) {
                $tampil[] = 'dan ' . (count($import->errors) - 20) . ' error lainnya.';
            }

            return redirect(route($this->routePrefix() . '.buku') . '#faktur')
                ->with('toast_error', 'Import dibatalkan, tidak ada data yang masuk. Lihat daftar error.')
                ->withErrors(['import' => $tampil]);
        }

        return redirect(route($this->routePrefix() . '.buku') . '#faktur')
            ->with('toast_success', "Import berhasil: {$import->jumlahFaktur} faktur, {$import->jumlahItem} item. Stok sudah bertambah.");
    }

    /** AJAX: isi kolom judul saat kode barcode diketik / discan di baris item */
    public function lookup(Request $request)
    {
        $kode = trim((string) $request->query('kode'));

        $buku = $kode === ''
            ? null
            : Buku::where('kode_buku', $kode)->orWhere('no_barcode', $kode)->first(['id', 'judul', 'stok']);

        return $buku
            ? response()->json($buku)
            : response()->json(['message' => 'Tidak ditemukan'], 404);
    }
}