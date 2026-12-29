<?php

namespace App\Http\Requests;

use App\Enums\CollectionType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateBukuRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $id = $this->input('id');

        return [
            'id'              => ['required', 'integer', 'exists:buku,id'],
            'kode_buku'       => ['nullable', 'string', 'max:50', Rule::unique('buku', 'kode_buku')->ignore($id)],
            'isbn'            => ['nullable', 'string', 'max:50', Rule::unique('buku', 'isbn')->ignore($id)],
            'judul'           => ['required', 'string', 'max:255'],
            'pengarang'       => ['required', 'string', 'max:255'],
            'penerbit'        => ['nullable', 'string', 'max:255'],
            'tahun_terbit'    => ['nullable', 'digits:4'],
            'lokasi_rak'      => ['nullable', 'string', 'max:100'],
            'kategori_id'     => ['nullable', 'exists:kategori_buku,id'],
            'sub_kategori'    => ['nullable', 'string', 'max:100'],
            'collection_type' => ['nullable', Rule::in(CollectionType::values())],
            'mapel'           => ['nullable', 'string', 'max:100'],
            'kelas_sasaran'   => ['nullable', 'string', 'max:30'],
        ];
    }
}
