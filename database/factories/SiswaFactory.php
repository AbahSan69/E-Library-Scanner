<?php

namespace Database\Factories;

use App\Models\Siswa;
use Illuminate\Database\Eloquent\Factories\Factory;

class SiswaFactory extends Factory
{
    protected $model = Siswa::class;

    public function definition()
    {
        $nis  = $this->faker->unique()->numerify('24####');
        $nisn = $this->faker->unique()->numerify('00########');

        return [
            'nis'           => $nis,
            'nisn'          => $nisn,
            'barcode'       => 'SIS-' . $nis,
            'nama'          => $this->faker->name(),
            'kelas'         => $this->faker->randomElement(['X IPA 1', 'X IPA 2', 'XI IPA 1', 'XI IPS 1', 'XII IPA 1', 'XII IPS 1']),
            'jenis_kelamin' => $this->faker->randomElement(['L', 'P']),
            'tanggal_lahir' => $this->faker->date('Y-m-d', '2010-12-31'),
            'alamat'        => $this->faker->address(),
            'no_hp'         => $this->faker->numerify('08##########'),
            'status'        => 'active',
        ];
    }

    public function kelas(string $kelas)
    {
        return $this->state(fn () => ['kelas' => $kelas]);
    }

    public function graduated(int $tahun = 2026)
    {
        return $this->state(fn () => [
            'status'       => 'graduated',
            'tahun_lulus'  => $tahun,
            'graduated_at' => now(),
        ]);
    }
}
