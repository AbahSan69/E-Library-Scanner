<?php

namespace Tests\Feature;

use App\Enums\CollectionType;
use App\Enums\CopyStatus;
use App\Enums\PermissionKey;
use App\Enums\StockMutationType;
use App\Models\AcademicYear;
use App\Models\ActivityLog;
use App\Models\BookCopy;
use App\Models\Buku;
use App\Models\Permission;
use App\Models\StockMutation;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\LibrarySettingService;
use App\Services\StockLedgerService;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use InvalidArgumentException;
use LogicException;
use Tests\TestCase;

class Phase1FoundationAndStockLedgerTest extends TestCase
{
    use RefreshDatabase;

    protected StockLedgerService $ledger;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ledger = app(StockLedgerService::class);
    }

    public function test_initial_stock_and_procurement_are_idempotent_and_traceable(): void
    {
        $admin = User::factory()->admin()->create();
        $title = Buku::factory()->paket('Fisika', 'XI')->create();

        // Saldo awal dipanggil 2x dengan idempotency key yang sama -> hanya tercatat sekali
        $m1 = $this->ledger->recordInitialStock($title, 3, $admin->id, 'Saldo awal buku lama', 'init:fisika-xi');
        $m2 = $this->ledger->recordInitialStock($title, 3, $admin->id, 'Saldo awal buku lama', 'init:fisika-xi');

        $this->assertSame($m1->id, $m2->id);
        $this->assertSame(3, $title->fresh()->stok_tercatat);
        $this->assertSame(3, BookCopy::where('title_id', $title->id)->count());

        // Konfirmasi pengadaan faktur dipanggil 2x -> hanya membuat eksemplar tepat sekali
        $res1 = $this->ledger->receiveProcurementCopies($title, 5, 101, 501, $admin->id, '2026-07-15');
        $res2 = $this->ledger->receiveProcurementCopies($title, 5, 101, 501, $admin->id, '2026-07-15');

        $this->assertSame($res1['mutation']->id, $res2['mutation']->id);
        $this->assertCount(5, $res1['copies']);
        $this->assertSame(8, $title->fresh()->stok_tercatat);
        $this->assertSame(8, BookCopy::where('title_id', $title->id)->count());

        // Setiap eksemplar pengadaan dapat ditelusuri ke faktur sumber
        foreach ($res1['copies'] as $copy) {
            $this->assertSame(101, (int) $copy->source_invoice_id);
            $this->assertSame(501, (int) $copy->source_invoice_line_id);
        }

        $check = $this->ledger->checkControlFormula($title);
        $this->assertTrue($check['is_balanced']);
        $this->assertSame(8, $check['ledger_balance']);
        $this->assertSame(8, $check['copies_recorded_total']);
    }

    public function test_borrow_and_return_only_move_copy_status_without_changing_recorded_stock(): void
    {
        $petugas = User::factory()->petugas()->create();
        $title   = Buku::factory()->bacaan()->create();

        $this->ledger->recordInitialStock($title, 4, $petugas->id, 'Saldo awal');
        $copy = BookCopy::where('title_id', $title->id)->firstOrFail();

        $borrowMutation = $this->ledger->borrowCopy($copy, 'peminjaman', 9001, $petugas->id);
        $this->assertSame(0, $borrowMutation->qty_delta);
        $this->assertSame(CopyStatus::DIPINJAM, $copy->fresh()->status);
        $this->assertSame(4, $title->fresh()->stok_tercatat);
        $this->assertSame(3, $title->fresh()->stok); // tersedia berkurang 1, stok_tercatat tetap 4

        // Eksemplar yang sedang dipinjam tidak dapat dipinjam lagi
        $this->expectException(DomainException::class);
        try {
            $this->ledger->borrowCopy($copy->fresh(), 'peminjaman', 9002, $petugas->id);
        } finally {
            // Kembalikan ke status rusak_perbaikan -> stok_tercatat tetap 4
            $returnMutation = $this->ledger->returnCopy(
                $copy->fresh(),
                'peminjaman',
                9001,
                CopyStatus::RUSAK_PERBAIKAN,
                $petugas->id,
                'Sampul robek perlu dilem'
            );
            $this->assertSame(0, $returnMutation->qty_delta);
            $this->assertSame(4, $title->fresh()->stok_tercatat);
            $this->assertTrue($this->ledger->checkControlFormula($title)['is_balanced']);
        }
    }

    public function test_procurement_reversal_blocks_when_copy_borrowed_and_succeeds_when_safe(): void
    {
        $admin = User::factory()->admin()->create();
        $title = Buku::factory()->paket('Biologi', 'X')->create();

        $received = $this->ledger->receiveProcurementCopies($title, 3, 202, 602, $admin->id);
        $borrowedCopy = $received['copies'][0];

        $this->ledger->borrowCopy($borrowedCopy, 'textbook_loan', 77, $admin->id);

        // Ditolak karena ada 1 eksemplar dari faktur yang sedang dipinjam
        try {
            $this->ledger->reverseProcurementLine($title, 202, 602, 'Salah input faktur', $admin->id);
            $this->fail('Seharusnya pembatalan faktur ditolak saat eksemplar sedang dipinjam.');
        } catch (DomainException $e) {
            $this->assertStringContainsString($borrowedCopy->barcode, $e->getMessage());
        }

        // Setelah eksemplar dikembalikan, pembatalan aman berhasil dengan transaksi pembalik
        $this->ledger->returnCopy($borrowedCopy->fresh(), 'textbook_loan', 77, CopyStatus::TERSEDIA, $admin->id);

        $reversal = $this->ledger->reverseProcurementLine($title, 202, 602, 'Revisi pengadaan pemasok', $admin->id);
        $this->assertSame(-3, $reversal->qty_delta);
        $this->assertSame(0, $title->fresh()->stok_tercatat);
        $this->assertTrue($this->ledger->checkControlFormula($title)['is_balanced']);
    }

    public function test_control_formula_holds_across_randomized_scenarios(): void
    {
        $admin = User::factory()->admin()->create();
        $title = Buku::factory()->bacaan()->create();

        $this->ledger->recordInitialStock($title, 10, $admin->id, 'Saldo awal simulasi');
        $this->assertTrue($this->ledger->checkControlFormula($title)['is_balanced']);

        mt_srand(20261207); // deterministik agar mudah direproduksi

        for ($step = 1; $step <= 35; $step++) {
            $action = mt_rand(1, 7);

            if ($action === 1) {
                // Pengadaan baru 1..4 eks
                $this->ledger->receiveProcurementCopies($title, mt_rand(1, 4), 1000 + $step, 2000 + $step, $admin->id);
            } elseif ($action === 2) {
                // Pinjam 1 eks tersedia
                $avail = BookCopy::where('title_id', $title->id)->available()->first();
                if ($avail) {
                    $this->ledger->borrowCopy($avail, 'sim_loan', $step, $admin->id);
                }
            } elseif ($action === 3) {
                // Kembalikan 1 eks dipinjam (ke tersedia atau rusak_perbaikan)
                $borrowed = BookCopy::where('title_id', $title->id)->borrowed()->first();
                if ($borrowed) {
                    $target = (mt_rand(0, 3) === 0) ? CopyStatus::RUSAK_PERBAIKAN : CopyStatus::TERSEDIA;
                    $this->ledger->returnCopy($borrowed, 'sim_loan', $step, $target, $admin->id, 'Simulasi kembali');
                }
            } elseif ($action === 4) {
                // Pindah status internal ke referensi / tersedia
                $copy = BookCopy::where('title_id', $title->id)
                    ->whereIn('status', [CopyStatus::TERSEDIA, CopyStatus::RUSAK_PERBAIKAN, CopyStatus::REFERENSI])
                    ->first();
                if ($copy) {
                    $targets = [CopyStatus::TERSEDIA, CopyStatus::RUSAK_PERBAIKAN, CopyStatus::REFERENSI];
                    $this->ledger->changeNonLoanStatus($copy, $targets[array_rand($targets)], $admin->id, 'Rotasi status rak');
                }
            } elseif ($action === 5) {
                // Pengeluaran permanen (hilang / rusak / penyiangan)
                $avail = BookCopy::where('title_id', $title->id)->available()->first();
                if ($avail) {
                    $types = [StockMutationType::HILANG, StockMutationType::RUSAK, StockMutationType::PENYIANGAN];
                    $this->ledger->retireCopy($avail, $types[array_rand($types)], "Simulasi keluar #{$step}", 'sim_retire', $step, $admin->id);
                }
            } elseif ($action === 6) {
                // Koreksi stok naik (+2)
                $current = (int) $title->fresh()->stok_tercatat;
                $this->ledger->reconcileStock($title, $current + 2, "Temuan opname +2 #{$step}", $step, $admin->id);
            } else {
                // Koreksi stok turun (-1) bila ada yang tersedia
                $availCount = BookCopy::where('title_id', $title->id)->available()->count();
                if ($availCount >= 1) {
                    $current = (int) $title->fresh()->stok_tercatat;
                    $this->ledger->reconcileStock($title, $current - 1, "Koreksi selisih -1 #{$step}", $step, $admin->id);
                }
            }

            $check = $this->ledger->checkControlFormula($title);
            $this->assertTrue(
                $check['is_balanced'],
                "Rumus kontrol gagal pada langkah #{$step}: " . json_encode($check)
            );
        }
    }

    public function test_stock_mutations_and_activity_logs_are_strictly_append_only(): void
    {
        $admin = User::factory()->admin()->create();
        $title = Buku::factory()->bacaan()->create();

        $mutation = $this->ledger->recordInitialStock($title, 2, $admin->id, 'Saldo awal');

        // Wajib alasan untuk koreksi/hilang
        try {
            StockMutation::create([
                'title_id'       => $title->id,
                'type'           => StockMutationType::HILANG,
                'qty_delta'      => -1,
                'stok_before'    => 2,
                'stok_after'     => 1,
                'reference_type' => 'manual',
                'reference_id'   => 1,
                'reason'         => '   ',
            ]);
            $this->fail('Mutasi hilang tanpa alasan seharusnya ditolak.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('alasan', $e->getMessage());
        }

        // Update & delete pada StockMutation ditolak
        try {
            $mutation->update(['qty_delta' => 99]);
            $this->fail('Update pada StockMutation seharusnya ditolak.');
        } catch (LogicException $e) {
            $this->assertStringContainsString('append-only', $e->getMessage());
        }

        try {
            $mutation->delete();
            $this->fail('Delete pada StockMutation seharusnya ditolak.');
        } catch (LogicException $e) {
            $this->assertStringContainsString('append-only', $e->getMessage());
        }

        // ActivityLogger menyensor field sensitif & bersifat append-only
        /** @var ActivityLogger $logger */
        $logger = app(ActivityLogger::class);
        $log = $logger->log('pengguna.ubah', $admin, 'Uji redaksi sensitif', null, [
            'email'     => $admin->email,
            'password'  => 'rahasia123',
            'kiosk_pin' => '999999',
        ], $admin->id);

        $this->assertSame('[REDACTED]', $log->after_summary['password']);
        $this->assertSame('[REDACTED]', $log->after_summary['kiosk_pin']);

        $this->expectException(LogicException::class);
        $log->delete();
    }

    public function test_backfill_migration_reconciles_legacy_books_and_active_loans(): void
    {
        // Buat data gaya lama (sebelum memiliki book_copies & stock_mutations)
        $bukuId = DB::table('buku')->insertGetId([
            'no_barcode'   => '8990000999991',
            'kode_buku'    => 'BK-OLD-001',
            'judul'        => 'Laskar Pelangi Legacy',
            'pengarang'    => 'Andrea Hirata',
            'stok'         => 4,
            'stok_tercatat'=> 0,
            'status'       => 'Tersedia',
            'created_at'   => now(),
            'updated_at'   => now(),
        ]);

        $siswaId = DB::table('siswa')->insertGetId([
            'nisn'          => '0099887766',
            'nama'          => 'Siswa Uji Backfill',
            'kelas'         => 'XI IPA 1',
            'jenis_kelamin' => 'L',
            'status'        => 'active',
            'created_at'    => now(),
            'updated_at'    => now(),
        ]);

        $peminjamanId = DB::table('peminjaman')->insertGetId([
            'siswa_id'        => $siswaId,
            'tanggal_pinjam'  => now()->subDays(2)->toDateString(),
            'tanggal_kembali' => now()->addDay()->toDateString(),
            'status'          => 'Dipinjam',
            'created_at'      => now(),
            'updated_at'      => now(),
        ]);

        DB::table('detail_peminjaman')->insert([
            'id_peminjaman' => $peminjamanId,
            'buku_id'       => $bukuId,
            'qty'           => 2,
            'status'        => 'Dipinjam',
            'created_at'    => now(),
            'updated_at'    => now(),
        ]);

        // Jalankan ulang migrasi backfill (harus idempoten!)
        require_once database_path('migrations/2026_12_07_000003_backfill_initial_copies_and_ledger.php');
        $migration = new \BackfillInitialCopiesAndLedger();
        $migration->up();
        $migration->up(); // panggilan kedua membuktikan idempotensi

        $buku = Buku::findOrFail($bukuId);
        $this->assertSame(6, $buku->stok_tercatat); // 4 tersedia + 2 dipinjam
        $this->assertSame(4, BookCopy::where('title_id', $bukuId)->available()->count());
        $this->assertSame(2, BookCopy::where('title_id', $bukuId)->borrowed()->count());
        $this->assertTrue(BookCopy::where('title_id', $bukuId)->where('barcode', '8990000999991')->exists());
        $this->assertTrue($this->ledger->checkControlFormula($buku)['is_balanced']);
    }

    public function test_academic_year_and_cached_settings_work_properly(): void
    {
        $y1 = AcademicYear::updateOrCreate(
            ['name' => '2025/2026'],
            [
                'start_date' => '2025-07-01',
                'end_date'   => '2026-06-30',
                'is_active'  => true,
            ]
        );
        $y2 = AcademicYear::updateOrCreate(
            ['name' => '2026/2027'],
            [
                'start_date' => '2026-07-01',
                'end_date'   => '2027-06-30',
                'is_active'  => false,
            ]
        );
        $y1->activate();
        $y2->activate();

        $this->assertSame(1, AcademicYear::where('is_active', true)->count());
        $this->assertSame('2026/2027', AcademicYear::active()->name);
        $this->assertFalse($y1->fresh()->is_active);

        /** @var LibrarySettingService $settings */
        $settings = app(LibrarySettingService::class);
        $settings->set('fine_rate_per_day', 2500, 'int', 'fines');
        $this->assertSame(2500, $settings->getInt('fine_rate_per_day'));
        $this->assertSame(2500, (int) DB::table('system_settings')->value('fine_rate_per_day'));
    }

    public function test_rbac_permissions_deactivated_account_and_login_throttling(): void
    {
        $admin   = User::factory()->admin()->create(['password' => Hash::make('secret123')]);
        $petugas = User::factory()->petugas()->create(['password' => Hash::make('secret123')]);
        $auditor = User::factory()->auditor()->create(['password' => Hash::make('secret123')]);

        // Matriks izin default
        $this->assertTrue($admin->hasPermission(PermissionKey::STOK_KOREKSI));
        $this->assertTrue($admin->hasPermission(PermissionKey::PENGATURAN_KELOLA));

        $this->assertTrue($petugas->hasPermission(PermissionKey::SIRKULASI_BACAAN_KELOLA));
        $this->assertFalse($petugas->hasPermission(PermissionKey::STOK_KOREKSI));
        $this->assertFalse($petugas->hasPermission(PermissionKey::FAKTUR_BATALKAN));
        $this->assertFalse($petugas->hasPermission(PermissionKey::PENGATURAN_KELOLA));

        $this->assertTrue($auditor->hasPermission(PermissionKey::LAPORAN_LIHAT));
        $this->assertFalse($auditor->hasPermission(PermissionKey::ANGGOTA_KELOLA));

        // Petugas biasa ditolak 403 saat mengakses pengaturan denda & koreksi stok
        $this->actingAs($petugas)
            ->get(route('petugas.denda.pengaturan'))
            ->assertStatus(403);

        // Override izin per-user: beri izin pengaturan.kelola khusus ke petugas ini
        $perm = Permission::where('key', PermissionKey::PENGATURAN_KELOLA)->firstOrFail();
        $petugas->userPermissions()->attach($perm->id, ['allowed' => true]);
        $petugas->flushPermissionCache();

        $this->actingAs($petugas)
            ->get(route('petugas.denda.pengaturan'))
            ->assertStatus(200);

        // Akun yang dinonaktifkan di tengah sesi langsung dikeluarkan
        $petugas->update(['status' => 'inactive', 'deactivated_at' => now()]);
        $petugas->flushPermissionCache();

        $this->actingAs($petugas)
            ->get(route('petugas.dashboard'))
            ->assertRedirect(route('halaman_login'));

        // Throttle login: percobaan ke-6 dalam 1 menit mendapat 429
        auth()->logout();
        for ($i = 1; $i <= 5; $i++) {
            $this->post(route('login'), ['name' => 'admin_uji_throttle', 'password' => 'salah'])
                ->assertStatus(302);
        }
        $this->post(route('login'), ['name' => 'admin_uji_throttle', 'password' => 'salah'])
            ->assertStatus(429);
    }
}
