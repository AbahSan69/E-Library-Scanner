<?php

namespace Tests\Feature;

use App\Models\BukuTamu;
use App\Models\Siswa;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BukuTamuAndAkunUiTest extends TestCase
{
    use RefreshDatabase;

    protected function createSiswa(array $overrides = []): Siswa
    {
        return Siswa::create(array_merge([
            'nis'           => '2401' . rand(10, 99),
            'nisn'          => '001133' . rand(1000, 9999),
            'nama'          => 'Siswa Kios',
            'kelas'         => 'XI IPA 1',
            'jenis_kelamin' => 'L',
            'status'        => 'active',
        ], $overrides));
    }

    public function test_buku_tamu_scan_accepts_sis_barcode_and_nisn_and_blocks_inactive_members(): void
    {
        $petugas = User::factory()->petugas()->create();
        $aktif   = $this->createSiswa(['nis' => '240101', 'nisn' => '0011223344']);
        $lulus   = $this->createSiswa(['nis' => '240102', 'nisn' => '0011223345', 'status' => 'graduated']);

        // 1. Scan menggunakan kode barcode kartu (SIS-240101) berhasil masuk
        $this->actingAs($petugas)
            ->postJson(route('petugas.buku-tamu.scan'), [
                'nis'       => $aktif->kode_kartu,
                'keperluan' => BukuTamu::KEPERLUAN[0],
            ])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('tipe', 'masuk');

        // 2. Double-scan dalam < 60 detik ditolak 429
        $this->actingAs($petugas)
            ->postJson(route('petugas.buku-tamu.scan'), [
                'nis'       => $aktif->nisn,
                'keperluan' => BukuTamu::KEPERLUAN[0],
            ])
            ->assertStatus(429);

        // 3. Siswa berstatus graduated/inactive ditolak 422
        $this->actingAs($petugas)
            ->postJson(route('petugas.buku-tamu.scan'), [
                'nis'       => $lulus->kode_kartu,
                'keperluan' => BukuTamu::KEPERLUAN[0],
            ])
            ->assertStatus(422)
            ->assertJsonPath('ok', false);

        // 4. Kode tidak dikenal ditolak 404
        $this->actingAs($petugas)
            ->postJson(route('petugas.buku-tamu.scan'), [
                'nis'       => 'TIDAK-ADA-999',
                'keperluan' => BukuTamu::KEPERLUAN[0],
            ])
            ->assertStatus(404);
    }

    public function test_akun_ui_has_show_password_toggle_and_enforces_password_confirmation(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->get(route('admin.akun'))
            ->assertOk()
            ->assertSee('toggle-password', false)
            ->assertSee('password_confirmation', false);

        // Password tanpa konfirmasi ditolak validasi
        $this->actingAs($admin)
            ->post(route('admin.simpan_akun'), [
                'name'                  => 'Petugas Uji',
                'email'                 => 'uji.pw@example.com',
                'role'                  => 2,
                'status'                => 'active',
                'password'              => 'rahasia123',
                'password_confirmation' => 'beda123',
            ])
            ->assertSessionHasErrors('password');

        $this->assertDatabaseMissing('users', ['email' => 'uji.pw@example.com']);
    }
}
