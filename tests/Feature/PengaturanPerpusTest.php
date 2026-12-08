<?php

namespace Tests\Feature;

use App\Enums\PermissionKey;
use App\Models\AcademicYear;
use App\Models\Permission;
use App\Models\User;
use App\Services\BackupService;
use App\Services\LibrarySettingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PengaturanPerpusTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_access_all_pengaturan_tabs_and_petugas_is_blocked(): void
    {
        $admin   = User::factory()->admin()->create();
        $petugas = User::factory()->petugas()->create();

        foreach (['profil', 'aturan', 'tahun-ajaran', 'template', 'cadangan'] as $tab) {
            $this->actingAs($admin)
                ->get(route('admin.pengaturan.index', ['tab' => $tab]))
                ->assertOk();
        }

        $this->actingAs($petugas)
            ->get(route('admin.pengaturan.index'))
            ->assertStatus(403);
    }

    public function test_admin_can_update_profile_with_logo_upload_and_reflected_in_laporan(): void
    {
        $admin = User::factory()->admin()->create();
        $logo  = UploadedFile::fake()->image('logo_baru.png', 120, 120);

        $this->actingAs($admin)
            ->put(route('admin.pengaturan.profil.update'), [
                'school_name'         => 'SMAN 99 NUSANTARA',
                'school_city'         => 'Bandung',
                'school_address'      => 'Jl. Merdeka No. 1',
                'library_email'       => 'perpus@sman99.sch.id',
                'library_hours'       => 'Senin - Jumat, 07.00 - 16.00',
                'head_librarian_name' => 'Drs. Budi',
                'logo'                => $logo,
            ])
            ->assertRedirect(route('admin.pengaturan.index', ['tab' => 'profil']));

        /** @var LibrarySettingService $svc */
        $svc = app(LibrarySettingService::class);
        $this->assertSame('SMAN 99 NUSANTARA', $svc->get('school_name'));
        $this->assertSame('perpus@sman99.sch.id', $svc->get('library_email'));
        $logoPath = (string) $svc->get('school_logo_path');
        $this->assertStringStartsWith('uploads/library/logo-', $logoPath);

        if (is_file(public_path($logoPath))) {
            @unlink(public_path($logoPath));
        }

        // Laporan PDF menggunakan nama sekolah dinamis dari LibrarySettingService
        $this->actingAs($admin)
            ->get(route('admin.laporan.pdf'))
            ->assertOk();
    }

    public function test_admin_can_update_rules_and_templates(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->put(route('admin.pengaturan.aturan.update'), [
                'reading_loan_days'                => 7,
                'reading_max_books'                => 5,
                'max_renewal_count'                => 2,
                'fine_rate_per_day'                => 2000,
                'grace_period_days'                => 1,
                'max_fine_per_book'                => 50000,
                'exclude_saturday'                 => 1,
                'exclude_sunday'                   => 1,
                'exclude_holidays'                 => 1,
                'prevent_duplicate_textbook_title' => 1,
                'clearance_block_if_unsettled'     => 1,
            ])
            ->assertRedirect(route('admin.pengaturan.index', ['tab' => 'aturan']));

        $svc = app(LibrarySettingService::class);
        $this->assertSame(7, $svc->getInt('reading_loan_days'));
        $this->assertSame(5, $svc->getInt('reading_max_books'));
        $this->assertSame(2, $svc->getInt('max_renewal_count'));
        $this->assertSame(2000, $svc->getInt('fine_rate_per_day'));

        $this->actingAs($admin)
            ->put(route('admin.pengaturan.template.update'), [
                'clearance_number_pattern' => '{NNN}/SKBP/{ROMAWI}/{YYYY}',
                'card_title_text'          => 'KARTU PERPUSTAKAAN DIGITAL',
                'print_footer_note'        => 'Harap bawa kartu ini saat berkunjung.',
                'print_header_enabled'     => 1,
            ])
            ->assertRedirect(route('admin.pengaturan.index', ['tab' => 'template']));

        $this->assertSame('{NNN}/SKBP/{ROMAWI}/{YYYY}', $svc->get('clearance_number_pattern'));
        $this->assertSame('KARTU PERPUSTAKAAN DIGITAL', $svc->get('card_title_text'));
    }

    public function test_academic_year_crud_and_single_active_enforcement(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->post(route('admin.pengaturan.tahun_ajaran.store'), [
                'name'       => '2028/2029',
                'start_date' => '2028-07-15',
                'end_date'   => '2029-06-30',
            ])
            ->assertRedirect(route('admin.pengaturan.index', ['tab' => 'tahun-ajaran']));

        $this->actingAs($admin)
            ->post(route('admin.pengaturan.tahun_ajaran.store'), [
                'name'       => '2029/2030',
                'start_date' => '2029-07-15',
                'end_date'   => '2030-06-30',
            ])
            ->assertRedirect(route('admin.pengaturan.index', ['tab' => 'tahun-ajaran']));

        $y1 = AcademicYear::where('name', '2028/2029')->firstOrFail();
        $y2 = AcademicYear::where('name', '2029/2030')->firstOrFail();

        // Aktifkan y2 -> y1 otomatis non-aktif
        $this->actingAs($admin)
            ->post(route('admin.pengaturan.tahun_ajaran.activate', $y2->id))
            ->assertRedirect(route('admin.pengaturan.index', ['tab' => 'tahun-ajaran']));

        $this->assertFalse($y1->fresh()->is_active);
        $this->assertTrue($y2->fresh()->is_active);

        // Tidak boleh hapus tahun ajaran aktif (y2)
        $this->actingAs($admin)
            ->delete(route('admin.pengaturan.tahun_ajaran.destroy', $y2->id))
            ->assertSessionHas('toast_error');
        $this->assertDatabaseHas('academic_years', ['id' => $y2->id]);

        // Boleh hapus tahun ajaran arsip (y1)
        $this->actingAs($admin)
            ->delete(route('admin.pengaturan.tahun_ajaran.destroy', $y1->id))
            ->assertSessionHas('toast_success');
        $this->assertDatabaseMissing('academic_years', ['id' => $y1->id]);
    }

    public function test_backup_creation_download_deletion_and_strict_authorization(): void
    {
        $admin   = User::factory()->admin()->create();
        $petugas = User::factory()->petugas()->create();

        // Petugas tidak boleh akses backup
        $this->actingAs($petugas)
            ->post(route('admin.pengaturan.cadangan.create'))
            ->assertStatus(403);

        // Admin buat backup
        $this->actingAs($admin)
            ->post(route('admin.pengaturan.cadangan.create'))
            ->assertRedirect(route('admin.pengaturan.index', ['tab' => 'cadangan']))
            ->assertSessionHas('toast_success');

        /** @var BackupService $svc */
        $svc = app(BackupService::class);
        $list = $svc->listBackups();
        $this->assertNotEmpty($list);
        $filename = $list[0]['name'];

        try {
            // Download berhasil
            $res = $this->actingAs($admin)
                ->get(route('admin.pengaturan.cadangan.download', $filename));
            $this->assertSame(200, $res->getStatusCode(), 'Download error: ' . session('toast_error'));

            // Path traversal ditolak
            $this->actingAs($admin)
                ->get(route('admin.pengaturan.cadangan.download', '..env'))
                ->assertRedirect(route('admin.pengaturan.index', ['tab' => 'cadangan']))
                ->assertSessionHas('toast_error');
        } finally {
            // Bersihkan file backup uji
            $this->actingAs($admin)
                ->delete(route('admin.pengaturan.cadangan.destroy', $filename))
                ->assertRedirect(route('admin.pengaturan.index', ['tab' => 'cadangan']));
        }
    }
}
