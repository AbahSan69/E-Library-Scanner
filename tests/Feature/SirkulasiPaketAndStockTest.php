<?php

namespace Tests\Feature;

use App\Enums\CollectionType;
use App\Enums\CopyStatus;
use App\Models\AcademicYear;
use App\Models\BookCopy;
use App\Models\Buku;
use App\Models\Denda;
use App\Models\DetailPeminjaman;
use App\Models\FakturPembelian;
use App\Models\Peminjaman;
use App\Models\Siswa;
use App\Models\TextbookLoan;
use App\Models\User;
use App\Services\ClearanceService;
use App\Services\PengadaanBukuService;
use App\Services\SirkulasiPaketService;
use App\Services\SirkulasiService;
use App\Services\StockLedgerService;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class SirkulasiPaketAndStockTest extends TestCase
{
    use RefreshDatabase;

    protected function createSiswa(array $overrides = []): Siswa
    {
        return Siswa::create(array_merge([
            'nis'           => '2402' . rand(10, 99),
            'nisn'          => '002233' . rand(1000, 9999),
            'nama'          => 'Siswa Paket',
            'kelas'         => 'XI IPA 1',
            'jenis_kelamin' => 'L',
            'status'        => 'active',
        ], $overrides));
    }

    public function test_procurement_supports_mixed_bacaan_and_paket_and_syncs_ledger(): void
    {
        $admin = User::factory()->admin()->create();
        /** @var PengadaanBukuService $pengadaan */
        $pengadaan = app(PengadaanBukuService::class);

        $bacaan = $pengadaan->tambahJudulBaru([
            'kode_buku'       => 'BK-2026-801',
            'judul'           => 'Novel Laskar Pelangi',
            'pengarang'       => 'Andrea Hirata',
            'lokasi_rak'      => 'A-01',
            'collection_type' => CollectionType::BACAAN,
            'stok'            => 2,
        ]);

        $paket = $pengadaan->tambahJudulBaru([
            'kode_buku'       => 'BK-2026-802',
            'judul'           => 'Matematika Wajib XI',
            'pengarang'       => 'Kemendikbud',
            'lokasi_rak'      => 'P-01',
            'collection_type' => CollectionType::PAKET,
            'mapel'           => 'Matematika',
            'kelas_sasaran'   => 'XI',
            'stok'            => 3,
        ]);

        $this->assertSame(2, $bacaan->stok_tercatat);
        $this->assertSame(3, $paket->stok_tercatat);
        $this->assertSame(2, BookCopy::where('title_id', $bacaan->id)->count());
        $this->assertSame(3, BookCopy::where('title_id', $paket->id)->count());

        // 1 Faktur campuran bacaan + paket
        $faktur = $pengadaan->simpanFaktur([
            'no_faktur'   => 'INV-MIX-001',
            'tanggal'     => now()->toDateString(),
            'sumber_dana' => 'BOS Reguler',
            'supplier'    => 'Erlangga',
        ], [
            ['buku' => $bacaan, 'qty' => 2, 'harga' => 40000],
            ['buku' => $paket, 'qty' => 4, 'harga' => 30000],
        ]);

        $this->assertSame(4, $bacaan->fresh()->stok);
        $this->assertSame(7, $paket->fresh()->stok);
        $this->assertTrue(app(StockLedgerService::class)->checkControlFormula($bacaan)['is_balanced']);
        $this->assertTrue(app(StockLedgerService::class)->checkControlFormula($paket)['is_balanced']);

        // Filter katalog ?jenis=paket hanya menampilkan buku paket
        $this->actingAs($admin)
            ->get(route('admin.buku', ['jenis' => 'paket']))
            ->assertOk()
            ->assertSee('Matematika Wajib XI')
            ->assertViewHas('buku', fn ($paginated) => $paginated->pluck('id')->all() === [$paket->id]);

        // Pembatalan faktur mengembalikan stok kedua jenis lewat StockLedgerService
        $pengadaan->hapusFaktur($faktur);
        $this->assertSame(2, $bacaan->fresh()->stok);
        $this->assertSame(3, $paket->fresh()->stok);
        $this->assertDatabaseMissing('faktur_pembelian', ['id' => $faktur->id]);
    }

    public function test_textbook_circulation_uses_academic_year_no_fines_and_isolated_from_reading_quota(): void
    {
        $petugas = User::factory()->petugas()->create();
        $siswa   = $this->createSiswa();

        $year = AcademicYear::create([
            'name'       => '2026/2027-UJI',
            'start_date' => now()->subMonths(2)->toDateString(),
            'end_date'   => now()->addMonths(6)->toDateString(),
            'is_active'  => true,
        ]);
        $year->activate();

        /** @var PengadaanBukuService $pengadaan */
        $pengadaan = app(PengadaanBukuService::class);
        $paket1 = $pengadaan->tambahJudulBaru([
            'kode_buku'       => 'PKT-001',
            'judul'           => 'Fisika XI',
            'pengarang'       => 'Tim Fisika',
            'lokasi_rak'      => 'P-02',
            'collection_type' => CollectionType::PAKET,
            'stok'            => 3,
        ]);
        $paket2 = $pengadaan->tambahJudulBaru([
            'kode_buku'       => 'PKT-002',
            'judul'           => 'Kimia XI',
            'pengarang'       => 'Tim Kimia',
            'lokasi_rak'      => 'P-03',
            'collection_type' => CollectionType::PAKET,
            'stok'            => 2,
        ]);
        $bacaan = $pengadaan->tambahJudulBaru([
            'kode_buku'       => 'BCN-001',
            'judul'           => 'Bumi Manusia',
            'pengarang'       => 'Pramoedya',
            'lokasi_rak'      => 'A-02',
            'collection_type' => CollectionType::BACAAN,
            'stok'            => 5,
        ]);

        // Siswa punya denda bacaan belum lunas -> TIDAK memblokir pinjaman buku paket
        $pemBacaan = Peminjaman::create([
            'siswa_id'        => $siswa->id,
            'tanggal_pinjam'  => now()->subDays(1)->toDateString(),
            'tanggal_kembali' => now()->addDays(2)->toDateString(),
            'status'          => 'Dipinjam',
        ]);
        $detBacaan = DetailPeminjaman::create([
            'id_peminjaman' => $pemBacaan->id,
            'buku_id'       => $bacaan->id,
            'qty'           => 1,
            'status'        => 'Dipinjam',
        ]);
        Denda::create([
            'detail_peminjaman_id' => $detBacaan->id,
            'siswa_id'             => $siswa->id,
            'is_final'             => true,
            'qty_terlambat'        => 1,
            'hari_terlambat'       => 2,
            'tarif_per_hari'       => 1000,
            'total_denda'          => 2000,
            'status'               => Denda::UNPAID,
        ]);

        // Pinjam 2 buku paket lewat route Petugas
        $this->actingAs($petugas)
            ->post(route('petugas.sirkulasi_paket.pinjam'), [
                'siswa_id'        => $siswa->id,
                'tanggal_kembali' => $year->end_date->toDateString(),
                'barcodes'        => json_encode([
                    ['kode' => $paket1->no_barcode, 'qty' => 1],
                    ['kode' => $paket2->no_barcode, 'qty' => 1],
                ]),
            ])
            ->assertRedirect(route('petugas.sirkulasi_paket.index', ['tab' => 'pinjam']))
            ->assertSessionHas('toast_success');

        $this->assertSame(2, TextbookLoan::where('siswa_id', $siswa->id)->aktif()->count());
        $this->assertSame(2, $paket1->fresh()->stok);
        $this->assertSame(1, $paket2->fresh()->stok);

        // Duplikat judul paket ke siswa yang sama ditolak
        try {
            app(SirkulasiPaketService::class)->pinjam($siswa->id, [['kode' => $paket1->no_barcode, 'qty' => 1]]);
            $this->fail('Seharusnya menolak duplikat judul buku paket per siswa.');
        } catch (DomainException $e) {
            $this->assertStringContainsString('sudah meminjam', $e->getMessage());
        }

        // Buku paket ditolak di sirkulasi bacaan (gunakan siswa bersih tanpa tunggakan denda)
        $siswaBersih = $this->createSiswa();
        try {
            app(SirkulasiService::class)->pinjam($siswaBersih->id, [['kode' => $paket1->no_barcode, 'qty' => 1]], now()->addDays(3)->toDateString());
            $this->fail('Seharusnya menolak buku paket di sirkulasi bacaan.');
        } catch (DomainException $e) {
            $this->assertStringContainsString('Buku Paket', $e->getMessage());
        }

        // Jalankan cron denda -> tidak ada denda baru untuk buku paket
        $dendaBefore = Denda::count();
        Artisan::call('denda:update');
        $this->assertSame($dendaBefore, Denda::count());

        // ClearanceService mendeteksi tanggungan textbook_loans
        $cek = app(ClearanceService::class)->checkObligationsForMany([$siswa->id])[$siswa->id];
        $this->assertCount(2, $cek['textbook_loans']);
        $this->assertFalse($cek['is_clear']);

        // Pengembalian massal ceklis kedua buku paket
        $loanIds = TextbookLoan::where('siswa_id', $siswa->id)->aktif()->pluck('id')->all();
        $this->actingAs($petugas)
            ->post(route('petugas.sirkulasi_paket.kembali'), [
                'siswa_id' => $siswa->id,
                'loan_ids' => $loanIds,
            ])
            ->assertRedirect(route('petugas.sirkulasi_paket.index', ['tab' => 'kembali']))
            ->assertSessionHas('toast_success');

        $this->assertSame(0, TextbookLoan::where('siswa_id', $siswa->id)->aktif()->count());
        $this->assertSame(3, $paket1->fresh()->stok);
        $this->assertSame(2, $paket2->fresh()->stok);
        $this->assertSame(0, BookCopy::whereIn('title_id', [$paket1->id, $paket2->id])->where('status', CopyStatus::DIPINJAM)->count());
    }
}
