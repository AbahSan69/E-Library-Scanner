<?php

namespace App\Exports;

use App\Models\FakturPembelian;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;

/** Rekap seluruh faktur, 1 baris = 1 item buku. */
class FakturPembelianExport implements FromCollection, WithHeadings, ShouldAutoSize
{
    public function headings(): array
    {
        return ['No Faktur', 'Tanggal', 'Supplier', 'Sumber Dana', 'Catatan', 'Kode Buku', 'Judul', 'Qty', 'Harga', 'Subtotal'];
    }

    public function collection()
    {
        return FakturPembelian::with('details.buku')
            ->orderByDesc('tanggal')->orderByDesc('id')
            ->get()
            ->flatMap(fn ($f) => $f->details->map(fn ($d) => [
                $f->no_faktur,
                $f->tanggal->format('Y-m-d'),
                $f->supplier,
                $f->sumber_dana,
                $f->catatan,
                optional($d->buku)->kode_buku ?: optional($d->buku)->no_barcode,
                optional($d->buku)->judul ?: '(buku sudah dihapus)',
                $d->qty,
                $d->harga,
                $d->subtotal,
            ]))
            ->values();
    }
}