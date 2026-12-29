<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StorePengembalianRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'siswa_id' => ['required', 'integer', 'exists:siswa,id'],
            'barcodes' => [
                'required',
                function ($attribute, $value, $fail) {
                    $decoded = is_array($value) ? $value : json_decode((string) $value, true);
                    if (!is_array($decoded) || count($decoded) === 0) {
                        $fail('Tidak ada buku yang dipilih untuk dikembalikan.');
                        return;
                    }

                    foreach ($decoded as $idx => $item) {
                        if (!is_array($item) || trim((string) ($item['kode'] ?? '')) === '') {
                            $fail("Item pengembalian ke-" . ($idx + 1) . ' tidak memiliki kode barcode yang valid.');
                            return;
                        }
                        if (isset($item['qty']) && (!is_numeric($item['qty']) || (int) $item['qty'] < 1)) {
                            $fail("Jumlah (qty) pengembalian ke-" . ($idx + 1) . ' minimal 1.');
                            return;
                        }
                    }
                },
            ],
        ];
    }

    public function parsedItems(): array
    {
        $raw = $this->input('barcodes');
        $decoded = is_array($raw) ? $raw : json_decode((string) $raw, true);

        return collect($decoded ?? [])->map(fn ($item) => [
            'kode'       => trim((string) ($item['kode'] ?? '')),
            'qty'        => max(1, (int) ($item['qty'] ?? 1)),
            'kondisi'    => trim((string) ($item['kondisi'] ?? 'baik')),
            'keterangan' => trim((string) ($item['keterangan'] ?? '')),
        ])->values()->all();
    }
}
