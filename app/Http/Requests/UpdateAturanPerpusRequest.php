<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateAturanPerpusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'reading_loan_days'   => ['required', 'integer', 'min:1', 'max:365'],
            'reading_max_books'   => ['required', 'integer', 'min:1', 'max:50'],
            'max_renewal_count'   => ['required', 'integer', 'min:0', 'max:10'],
            'fine_rate_per_day'   => ['required', 'integer', 'min:0', 'max:1000000'],
            'grace_period_days'   => ['required', 'integer', 'min:0', 'max:60'],
            'max_fine_per_book'   => ['required', 'integer', 'min:0', 'max:10000000'],
        ];
    }
}
