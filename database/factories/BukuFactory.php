<?php

namespace Database\Factories;

use App\Enums\CollectionType;
use App\Models\Buku;
use Illuminate\Database\Eloquent\Factories\Factory;

class BukuFactory extends Factory
{
    protected $model = Buku::class;

    public function definition()
    {
        return [
            'kode_buku'       => 'BK-TEST-' . $this->faker->unique()->numerify('#####'),
            'isbn'            => $this->faker->unique()->isbn13(),
            'judul'           => $this->faker->unique()->sentence(4),
            'pengarang'       => $this->faker->name(),
            'penerbit'        => $this->faker->company(),
            'tahun_terbit'    => (string) $this->faker->numberBetween(2018, 2026),
            'lokasi_rak'      => 'RAK-' . $this->faker->numberBetween(1, 10),
            'collection_type' => CollectionType::BACAAN,
            'stok'            => 0,
            'stok_tercatat'   => 0,
            'status'          => 'Tersedia',
        ];
    }

    public function bacaan()
    {
        return $this->state(fn () => [
            'collection_type' => CollectionType::BACAAN,
        ]);
    }

    public function paket(string $mapel = 'Matematika', string $kelasSasaran = 'X')
    {
        return $this->state(fn () => [
            'collection_type' => CollectionType::PAKET,
            'mapel'           => $mapel,
            'kelas_sasaran'   => $kelasSasaran,
        ]);
    }
}
