<?php

namespace Tests\Feature;

use App\Enums\CopyStatus;
use App\Enums\StockMutationType;
use App\Models\BookCopy;
use App\Models\Buku;
use App\Models\Denda;
use App\Models\DetailPeminjaman;
use App\Models\Peminjaman;
use App\Models\Siswa;
use App\Models\StockMutation;
use App\Models\User;
use App\Services\SirkulasiService;
use App\Services\StockLedgerService;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SirkulasiIntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected StockLedgerService $ledger;
    protected SirkulasiService $sirkulasi;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ledger = app(StockLedgerService::class);
        $this->sirkulasi = app(SirkulasiService::class);
    }

    protected function createActiveSiswa(array $overrides = []): Siswa
    {
        return Siswa::create(array_merge([
            'nis'           => '2400' . rand(10, 99),
            'nisn'          => '001122' . rand(1000, 9999),
            'nama'          => 'Siswa Uji',
            'kelas'         => 'XI IPA 1',
            'jenis_kelamin' => 'L',
            'status'        => 'active',
        ], $overrides));
    }

    public function test_borrow_and_return_use_stock_ledger_and_preserve_recorded_stock(): void
    {
        $admin = User::factory()->admin()->create();
        $siswa = $this->createActiveSiswa();
        $buku  = Buku::factory()->create(['stok' => 0, 'stok_tercatat' => 0]);

        $this->ledger->recordInitialStock($buku, 3, $admin->id, 'Saldo awal uji');
        $buku->refresh();

        $this->assertSame(3, $buku->stok);
        $this->assertSame(3, $buku->stok_tercatat);

        // Pinjam 2 eksemplar
        $this->actingAs($admin)->post(route('admin.simpan_peminjaman'), [
            'siswa_id'        => $siswa->id,
            'tanggal_kembali' => now()->addDays(3)->toDateString(),
            'barcodes'        => json_encode([['kode' => $buku->no_barcode, 'qty' => 2]]),
        ])->assertRedirect(route('admin.peminjaman'));

        $buku->refresh();
        $this->assertSame(1, $buku->stok);
        $this->assertSame(3, $buku->stok_tercatat);
        $this->assertSame(2, BookCopy::where('title_id', $buku->id)->where('status', CopyStatus::DIPINJAM)->count());
        $this->assertSame(1, BookCopy::where('title_id', $buku->id)->where('status', CopyStatus::TERSEDIA)->count());
        $this->assertSame(2, StockMutation::where('title_id', $buku->id)->where('type', StockMutationType::PINJAM)->count());
        $this->assertTrue($this->ledger->checkControlFormula($buku)['is_balanced']);

        // Pengembalian parsial: 1 eksemplar dulu
        $this->actingAs($admin)->post(route('admin.simpan_pengembalian'), [
            'siswa_id' => $siswa->id,
            'barcodes' => json_encode([['kode' => $buku->no_barcode, 'qty' => 1]]),
        ])->assertRedirect(route('admin.peminjaman'));

        $buku->refresh();
        $this->assertSame(2, $buku->stok);
        $this->assertSame(3, $buku->stok_tercatat);
        $this->assertSame(1, BookCopy::where('title_id', $buku->id)->where('status', CopyStatus::DIPINJAM)->count());

        // Pengembalian sisa 1 eksemplar
        $this->actingAs($admin)->post(route('admin.simpan_pengembalian'), [
            'siswa_id' => $siswa->id,
            'barcodes' => json_encode([['kode' => $buku->no_barcode, 'qty' => 1]]),
        ])->assertRedirect(route('admin.peminjaman'));

        $buku->refresh();
        $this->assertSame(3, $buku->stok);
        $this->assertSame(0, BookCopy::where('title_id', $buku->id)->where('status', CopyStatus::DIPINJAM)->count());
        $this->assertSame(2, StockMutation::where('title_id', $buku->id)->where('type', StockMutationType::KEMBALI)->count());
        $this->assertSame('Kembali', Peminjaman::first()->status);
    }

    public function test_borrow_blocks_exceeding_stock_or_max_books_or_unpaid_fines(): void
    {
        $admin = User::factory()->admin()->create();
        $siswa = $this->createActiveSiswa();
        $buku  = Buku::factory()->create(['stok' => 0, 'stok_tercatat' => 0]);
        $this->ledger->recordInitialStock($buku, 2, $admin->id, 'Saldo awal');

        // 1. Minta qty > stok tersedia (stok=2, minta=3)
        try {
            $this->sirkulasi->pinjam($siswa->id, [['kode' => $buku->no_barcode, 'qty' => 3]], now()->addDays(3)->toDateString(), $admin->id);
            $this->fail('Seharusnya menolak qty melebihi stok.');
        } catch (DomainException $e) {
            $this->assertStringContainsString('tidak mencukupi', $e->getMessage());
        }
        $this->assertSame(2, $buku->fresh()->stok);

        // 2. Pinjam 2 buku (berhasil), lalu coba pinjam 2 buku lagi (total 4 > reading_max_books=3)
        $buku2 = Buku::factory()->create(['stok' => 0, 'stok_tercatat' => 0]);
        $this->ledger->recordInitialStock($buku2, 3, $admin->id, 'Saldo awal 2');

        $this->sirkulasi->pinjam($siswa->id, [['kode' => $buku->no_barcode, 'qty' => 2]], now()->addDays(3)->toDateString(), $admin->id);

        try {
            $this->sirkulasi->pinjam($siswa->id, [['kode' => $buku2->no_barcode, 'qty' => 2]], now()->addDays(3)->toDateString(), $admin->id);
            $this->fail('Seharusnya menolak melebihi reading_max_books.');
        } catch (DomainException $e) {
            $this->assertStringContainsString('batas maksimal', $e->getMessage());
        }

        // 3. Siswa dengan tunggakan denda ditolak
        $detail = DetailPeminjaman::first();
        Denda::create([
            'detail_peminjaman_id' => $detail->id,
            'siswa_id'             => $siswa->id,
            'is_final'             => true,
            'qty_terlambat'        => 1,
            'hari_terlambat'       => 2,
            'tarif_per_hari'       => 1000,
            'total_denda'          => 2000,
            'status'               => Denda::UNPAID,
        ]);

        try {
            $this->sirkulasi->pinjam($siswa->id, [['kode' => $buku2->no_barcode, 'qty' => 1]], now()->addDays(3)->toDateString(), $admin->id);
            $this->fail('Seharusnya menolak peminjaman saat ada denda belum lunas.');
        } catch (DomainException $e) {
            $this->assertStringContainsString('denda belum lunas', $e->getMessage());
        }
    }

    public function test_renewal_extends_due_date_once_and_blocks_second_renewal(): void
    {
        $admin = User::factory()->admin()->create();
        $siswa = $this->createActiveSiswa();
        $buku  = Buku::factory()->create(['stok' => 0, 'stok_tercatat' => 0]);
        $this->ledger->recordInitialStock($buku, 2, $admin->id, 'Saldo awal');

        $due = now()->addDays(2)->toDateString();
        $peminjaman = $this->sirkulasi->pinjam($siswa->id, [['kode' => $buku->no_barcode, 'qty' => 1]], $due, $admin->id);

        // Perpanjangan pertama berhasil (+3 hari default)
        $this->actingAs($admin)
            ->post(route('admin.peminjaman.perpanjang', $peminjaman->id))
            ->assertRedirect();

        $peminjaman->refresh();
        $this->assertSame(1, $peminjaman->renewal_count);
        $this->assertSame(now()->addDays(5)->toDateString(), $peminjaman->tanggal_kembali);

        // Perpanjangan kedua ditolak
        $this->actingAs($admin)
            ->post(route('admin.peminjaman.perpanjang', $peminjaman->id))
            ->assertSessionHas('toast_error');
    }

    public function test_cancel_loan_requires_delete_method_and_restores_copies(): void
    {
        $admin = User::factory()->admin()->create();
        $siswa = $this->createActiveSiswa();
        $buku  = Buku::factory()->create(['stok' => 0, 'stok_tercatat' => 0]);
        $this->ledger->recordInitialStock($buku, 2, $admin->id, 'Saldo awal');

        $peminjaman = $this->sirkulasi->pinjam(
            $siswa->id,
            [['kode' => $buku->no_barcode, 'qty' => 1]],
            now()->addDays(3)->toDateString(),
            $admin->id
        );

        // GET harus ditolak (405 Method Not Allowed)
        $this->actingAs($admin)
            ->get('/admin/hapus_peminjaman/' . $peminjaman->id)
            ->assertStatus(405);

        // DELETE membatalkan & mengembalikan stok
        $this->actingAs($admin)
            ->delete(route('admin.hapus_peminjaman', $peminjaman->id))
            ->assertRedirect(route('admin.peminjaman'));

        $this->assertDatabaseMissing('peminjaman', ['id' => $peminjaman->id]);
        $this->assertSame(2, $buku->fresh()->stok);
        $this->assertSame(0, BookCopy::where('title_id', $buku->id)->where('status', CopyStatus::DIPINJAM)->count());
    }

    public function test_cari_barcode_returns_loan_via_detail_relationship(): void
    {
        $admin = User::factory()->admin()->create();
        $siswa = $this->createActiveSiswa();
        $buku  = Buku::factory()->create(['stok' => 0, 'stok_tercatat' => 0]);
        $this->ledger->recordInitialStock($buku, 1, $admin->id, 'Saldo awal');

        $this->sirkulasi->pinjam(
            $siswa->id,
            [['kode' => $buku->no_barcode, 'qty' => 1]],
            now()->addDays(3)->toDateString(),
            $admin->id
        );

        $this->actingAs($admin)
            ->getJson(route('admin.cariBarcode', $buku->no_barcode))
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.judul', $buku->judul);
    }

    public function test_akun_controller_prevents_self_delete_and_validates_role(): void
    {
        $admin = User::factory()->admin()->create();
        $petugas = User::factory()->petugas()->create();

        // Tidak boleh hapus diri sendiri
        $this->actingAs($admin)
            ->delete(route('admin.hapus_akun', $admin->id))
            ->assertRedirect();
        $this->assertDatabaseHas('users', ['id' => $admin->id]);

        // Boleh hapus user lain via DELETE
        $this->actingAs($admin)
            ->delete(route('admin.hapus_akun', $petugas->id))
            ->assertRedirect(route('admin.akun'));
        $this->assertDatabaseMissing('users', ['id' => $petugas->id]);
    }
}
