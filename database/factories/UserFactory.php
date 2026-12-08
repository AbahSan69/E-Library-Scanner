<?php

namespace Database\Factories;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class UserFactory extends Factory
{
    protected $model = User::class;

    public function definition()
    {
        return [
            'role_id'           => function () {
                return Role::firstOrCreate(['id' => 1], ['nama' => 'Admin / Kepala Perpustakaan'])->id;
            },
            'name'              => $this->faker->userName(),
            'email'             => $this->faker->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password'          => '$2y$04$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi',
            'remember_token'    => Str::random(10),
            'status'            => 'active',
        ];
    }

    public function admin()
    {
        return $this->state(function () {
            Role::firstOrCreate(['id' => 1], ['nama' => 'Admin / Kepala Perpustakaan']);
            return ['role_id' => 1, 'status' => 'active'];
        });
    }

    public function petugas()
    {
        return $this->state(function () {
            Role::firstOrCreate(['id' => 2], ['nama' => 'Petugas Perpustakaan']);
            return ['role_id' => 2, 'status' => 'active'];
        });
    }

    public function auditor()
    {
        return $this->state(function () {
            Role::firstOrCreate(['id' => 3], ['nama' => 'Kepala Sekolah / Auditor']);
            return ['role_id' => 3, 'status' => 'active'];
        });
    }

    public function inactive()
    {
        return $this->state(fn () => [
            'status'         => 'inactive',
            'deactivated_at' => now(),
        ]);
    }

    public function unverified()
    {
        return $this->state(fn () => [
            'email_verified_at' => null,
        ]);
    }
}
