<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StorePeminjamanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'siswa_id'        => ['required', 'integer', 'exists:siswa,id'],
            'tanggal_kembali' => ['required', 'date', 'after_or_equal:today'],
            'barcodes'        => [
                'required',
                function ($attribute, $value, $fail) {
                    $decoded = is_array($value) ? $value : json_decode((string) $value, true);
                    if (!is_array($decoded) || count($decoded) === 0) {
                        $fail('Tidak ada buku yang discan atau format daftar buku tidak valid.');
                        return;
                    }

                    foreach ($decoded as $idx => $item) {
                        if (!is_array($item) || trim((string) ($item['kode'] ?? '')) === '') {
                            $fail("Item buku ke-" . ($idx + 1) . ' tidak memiliki kode barcode yang valid.');
                            return;
                        }
                        if (isset($item['qty']) && (!is_numeric($item['qty']) || (int) $item['qty'] < 1)) {
                            $fail("Jumlah (qty) item buku ke-" . ($idx + 1) . ' minimal 1.');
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
            'kode' => trim((string) ($item['kode'] ?? '')),
            'qty'  => max(1, (int) ($item['qty'] ?? 1)),
        ])->values()->all();
    }
}
