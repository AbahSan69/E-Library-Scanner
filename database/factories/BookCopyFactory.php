<?php

namespace Database\Factories;

use App\Enums\CopyStatus;
use App\Models\BookCopy;
use App\Models\Buku;
use Illuminate\Database\Eloquent\Factories\Factory;

class BookCopyFactory extends Factory
{
    protected $model = BookCopy::class;

    public function definition()
    {
        return [
            'title_id'    => Buku::factory(),
            'barcode'     => 'BC-' . $this->faker->unique()->numerify('########'),
            'copy_number' => 1,
            'status'      => CopyStatus::TERSEDIA,
            'condition'   => 'baik',
            'received_at' => now()->toDateString(),
        ];
    }
}
