<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateProfilPerpusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'school_name'         => ['required', 'string', 'max:150'],
            'school_government'   => ['nullable', 'string', 'max:150'],
            'school_department'   => ['nullable', 'string', 'max:150'],
            'school_address'      => ['required', 'string', 'max:255'],
            'school_city'         => ['required', 'string', 'max:100'],
            'school_contact'      => ['nullable', 'string', 'max:200'],
            'library_email'       => ['nullable', 'email', 'max:150'],
            'library_hours'       => ['nullable', 'string', 'max:150'],
            'head_librarian_name' => ['nullable', 'string', 'max:150'],
            'head_librarian_nip'  => ['nullable', 'string', 'max:60'],
            'principal_name'      => ['nullable', 'string', 'max:150'],
            'principal_nip'       => ['nullable', 'string', 'max:60'],
            'logo'                => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:1024'],
        ];
    }
}
