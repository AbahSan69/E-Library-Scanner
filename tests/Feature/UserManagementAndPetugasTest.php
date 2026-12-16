<?php

namespace Tests\Feature;

use App\Enums\PermissionKey;
use App\Models\ActivityLog;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserManagementAndPetugasTest extends TestCase
{
    use RefreshDatabase;

    public function test_petugas_can_access_operational_routes_and_is_blocked_from_admin_user_management(): void
    {
        $petugas = User::factory()->petugas()->create();

        $this->actingAs($petugas)->get(route('petugas.dashboard'))->assertOk();
        $this->actingAs($petugas)->get(route('petugas.buku'))->assertOk();
        $this->actingAs($petugas)->get(route('petugas.peminjaman'))->assertOk();
        $this->actingAs($petugas)->get(route('petugas.buku-tamu.log'))->assertOk();
        $this->actingAs($petugas)->get(route('petugas.laporan.index'))->assertOk();

        // Sidebar Petugas tidak lagi berisi teks dummy LMS - UOL
        $this->actingAs($petugas)->get(route('petugas.siswa'))
            ->assertOk()
            ->assertDontSee('LMS - UOL');

        // Seluruh halaman operasional Petugas memakai Sidebar Layout seragam & tombol hamburger mobile
        foreach (['petugas.dashboard', 'petugas.buku', 'petugas.peminjaman', 'petugas.pengembalian', 'petugas.denda.index', 'petugas.laporan.index'] as $rName) {
            $this->actingAs($petugas)->get(route($rName))
                ->assertOk()
                ->assertSee('sidebar-o sidebar-dark', false)
                ->assertSee('data-action="sidebar_toggle"', false)
                ->assertDontSee('be_pages_generic_profile.html')
                ->assertDontSee('href="index.html"', false);
        }

        // Diblokir dari manajemen akun, peran/izin, dan log aktivitas Admin
        $this->actingAs($petugas)->get(route('admin.akun'))->assertStatus(403);
        $this->actingAs($petugas)->get(route('admin.roles.index'))->assertStatus(403);
        $this->actingAs($petugas)->get(route('admin.logs.index'))->assertStatus(403);
    }

    public function test_self_deletion_and_self_lockout_are_blocked_in_ui_and_backend(): void
    {
        $admin = User::factory()->admin()->create();
        $other = User::factory()->petugas()->create();

        // UI tidak menampilkan tombol hapus untuk akun sendiri (menampilkan tombol terkunci)
        $this->actingAs($admin)->get(route('admin.akun'))
            ->assertOk()
            ->assertSee('Tidak dapat menghapus akun sendiri')
            ->assertDontSee("confirmationHapusData('" . route('admin.hapus_akun', $admin->id) . "')", false);

        // Backend: DELETE JSON ke diri sendiri ditolak 403
        $this->actingAs($admin)
            ->deleteJson(route('admin.hapus_akun', $admin->id))
            ->assertStatus(403);
        $this->assertDatabaseHas('users', ['id' => $admin->id]);

        // Backend: tidak boleh menonaktifkan atau mengubah role diri sendiri
        $this->actingAs($admin)
            ->post(route('admin.edit_akun'), [
                'id'     => $admin->id,
                'name'   => $admin->name,
                'email'  => $admin->email,
                'status' => 'inactive',
                'role'   => 2,
            ])
            ->assertSessionHas('toast_error');
        $this->assertSame('active', $admin->fresh()->status);
        $this->assertSame(1, (int) $admin->fresh()->role_id);

        // Hapus user lain berhasil dan tercatat di activity_logs
        $this->actingAs($admin)
            ->delete(route('admin.hapus_akun', $other->id))
            ->assertRedirect(route('admin.akun'));
        $this->assertDatabaseMissing('users', ['id' => $other->id]);
        $this->assertDatabaseHas('activity_logs', ['action' => 'akun.hapus', 'user_id' => $admin->id]);
    }

    public function test_role_permission_update_takes_effect_immediately_and_logs_activity(): void
    {
        $admin   = User::factory()->admin()->create();
        $petugas = User::factory()->petugas()->create();

        // Buka halaman Peran & Izin (otomatis seed permissions)
        $this->actingAs($admin)->get(route('admin.roles.index'))->assertOk();

        // Cabut izin sirkulasi_bacaan.kelola dari role Petugas (role_id = 2)
        $this->actingAs($admin)
            ->put(route('admin.roles.update', 2), [
                'permissions' => [
                    PermissionKey::ANGGOTA_KELOLA,
                    PermissionKey::LAPORAN_LIHAT,
                ],
            ])
            ->assertRedirect(route('admin.roles.index'))
            ->assertSessionHas('toast_success');

        $this->assertDatabaseHas('activity_logs', ['action' => 'izin.role.ubah', 'user_id' => $admin->id]);

        // Petugas sekarang terblokir (403) dari peminjaman & buku, tetapi masih bisa akses laporan
        $this->actingAs($petugas->fresh())->get(route('petugas.peminjaman'))->assertStatus(403);
        $this->actingAs($petugas->fresh())->get(route('petugas.buku'))->assertStatus(403);
        $this->actingAs($petugas->fresh())->get(route('petugas.laporan.index'))
            ->assertOk()
            ->assertDontSee('Cetak PDF')
            ->assertDontSee('Kunjungan'); // Section heading Kunjungan ikut tersembunyi bila izin buku_tamu dicabut

        // Jika diberi stok.audit saja (tanpa faktur.kelola), halaman Buku terbuka tapi tombol Tambah/Import tersembunyi
        $this->actingAs($admin)->put(route('admin.roles.update', 2), [
            'permissions' => [PermissionKey::STOK_AUDIT],
        ])->assertRedirect(route('admin.roles.index'));

        $this->actingAs($petugas->fresh())->get(route('petugas.buku'))
            ->assertOk()
            ->assertDontSee('Tambah Judul Baru')
            ->assertDontSee('Import data buku');
    }

    public function test_akun_crud_and_activity_log_viewer_filtering(): void
    {
        $admin = User::factory()->admin()->create();

        // Tambah akun petugas nonaktif (memastikan value='inactive' valid)
        $this->actingAs($admin)
            ->post(route('admin.simpan_akun'), [
                'name'     => 'Petugas Baru',
                'email'    => 'petugas.baru@example.com',
                'password'              => 'secret123',
                'password_confirmation' => 'secret123',
                'status'   => 'inactive',
                'role'     => 2,
            ])
            ->assertRedirect(route('admin.akun'));

        $created = User::where('email', 'petugas.baru@example.com')->firstOrFail();
        $this->assertSame('inactive', $created->status);
        $this->assertNotNull($created->deactivated_at);
        $this->assertDatabaseHas('activity_logs', ['action' => 'akun.tambah', 'subject_id' => $created->id]);

        // Halaman Log Aktivitas bisa memfilter berdasarkan aksi & user
        $this->actingAs($admin)
            ->get(route('admin.logs.index', ['action' => 'akun.tambah', 'user_id' => $admin->id]))
            ->assertOk()
            ->assertSee('Petugas Baru');
    }

    public function test_petugas_tambah_faktur_redirects_to_petugas_buku_not_admin(): void
    {
        $petugas = User::factory()->petugas()->create();
        $buku = \App\Models\Buku::factory()->create(['stok' => 0, 'stok_tercatat' => 0]);

        $this->actingAs($petugas)
            ->post(route('petugas.faktur.simpan'), [
                'no_faktur'   => 'INV-PTG-001',
                'tanggal'     => now()->toDateString(),
                'sumber_dana' => 'BOS Reguler',
                'supplier'    => 'Toko Buku Uji',
                'items'       => [
                    [
                        'kode'  => $buku->no_barcode,
                        'qty'   => 2,
                        'harga' => 25000,
                    ],
                ],
            ])
            ->assertRedirect(route('petugas.buku') . '#faktur')
            ->assertSessionHas('toast_success');

        $this->assertSame(2, $buku->fresh()->stok);
        $this->assertDatabaseHas('faktur_pembelian', ['no_faktur' => 'INV-PTG-001']);
    }
}
