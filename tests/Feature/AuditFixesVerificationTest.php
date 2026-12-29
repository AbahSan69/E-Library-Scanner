<?php

namespace Tests\Feature;

use App\Enums\CollectionType;
use App\Enums\CopyStatus;
use App\Exports\BukuFormatExport;
use App\Exports\BukuKatalogExport;
use App\Exports\SirkulasiPaketExport;
use App\Imports\BukuImport;
use App\Models\BookCopy;
use App\Models\BookDamageLog;
use App\Models\Buku;
use App\Models\KategoriBuku;
use App\Models\Role;
use App\Models\Siswa;
use App\Models\User;
use App\Services\LaporanBulananService;
use App\Services\PengadaanBukuService;
use App\Services\SirkulasiPaketService;
use App\Services\SirkulasiService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Tests\TestCase;

class AuditFixesVerificationTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected int $bacaanId;
    protected int $paketId;

    protected function setUp(): void
    {
        parent::setUp();

        $role = Role::firstOrCreate(['id' => 1], ['name' => 'Admin']);
        $this->admin = User::factory()->create(['role_id' => $role->id]);

        $this->paketId  = KategoriBuku::where('nama', 'Buku Paket')->value('id');
        $this->bacaanId = KategoriBuku::where('nama', 'Buku Bacaan')->value('id');
    }

    public function test_edit_buku_dua_arah_antara_bacaan_dan_paket_sinkron(): void
    {
        $service = app(PengadaanBukuService::class);
        $buku = $service->tambahJudulBaru([
            'judul'       => 'Fisika Dasar',
            'pengarang'   => 'Budi',
            'lokasi_rak'  => 'R-1',
            'kategori_id' => $this->bacaanId,
            'stok'        => 3,
        ]);

        $this->assertEquals(CollectionType::BACAAN, $buku->collection_type);
        $this->assertNull($buku->kode_buku);
        $this->assertNotEmpty($buku->no_barcode);

        // Ubah Bacaan -> Paket lewat endpoint edit_buku
        $res = $this->actingAs($this->admin)->post(route('admin.edit_buku'), [
            'id'          => $buku->id,
            'judul'       => 'Fisika Dasar',
            'pengarang'   => 'Budi',
            'lokasi_rak'  => 'R-1',
            'kategori_id' => $this->paketId,
        ]);
        $res->assertSessionHas('toast_success');

        $buku->refresh();
        $this->assertEquals(CollectionType::PAKET, $buku->collection_type);
        $this->assertEquals($this->paketId, $buku->kategori_id);
        $this->assertTrue(Buku::paket()->whereKey($buku->id)->exists());

        // Ubah kembali Paket -> Bacaan
        $res2 = $this->actingAs($this->admin)->post(route('admin.edit_buku'), [
            'id'          => $buku->id,
            'judul'       => 'Fisika Dasar',
            'pengarang'   => 'Budi',
            'lokasi_rak'  => 'R-1',
            'kategori_id' => $this->bacaanId,
        ]);
        $res2->assertSessionHas('toast_success');

        $buku->refresh();
        $this->assertEquals(CollectionType::BACAAN, $buku->collection_type);
        $this->assertTrue(Buku::bacaan()->whereKey($buku->id)->exists());
    }

    public function test_import_validates_category_row_numbers_and_prevents_duplicates(): void
    {
        $importInvalid = new BukuImport();
        $importInvalid->collection(new Collection([
            collect(['judul' => 'Buku Salah Kategori', 'pengarang' => 'Ani', 'kategori' => 'Fiksi', 'stok' => 2]),
        ]));

        $this->assertNotEmpty($importInvalid->errors);
        $this->assertStringContainsString('Baris 2', $importInvalid->errors[0]);
        $this->assertEquals(0, Buku::where('judul', 'Buku Salah Kategori')->count());

        // Import valid tanpa kode_buku -> auto-generate kode_buku == no_barcode
        $importValid = new BukuImport();
        $importValid->collection(new Collection([
            collect(['kode_buku' => '', 'judul' => 'Novel Nusantara', 'pengarang' => 'Sari', 'kategori' => 'Buku Bacaan', 'stok' => 4]),
        ]));

        $this->assertEmpty($importValid->errors);
        $this->assertEquals(1, $importValid->jumlahMasuk);

        $buku = Buku::where('judul', 'Novel Nusantara')->firstOrFail();
        $this->assertNull($buku->kode_buku);
        $this->assertNotEmpty($buku->no_barcode);
        $this->assertEquals(4, $buku->stok);

        // Import ulang file yang sama -> tidak duplikat stok, muncul warning
        $importRepeat = new BukuImport();
        $importRepeat->collection(new Collection([
            collect(['kode_buku' => '', 'judul' => 'Novel Nusantara', 'pengarang' => 'Sari', 'kategori' => 'Buku Bacaan', 'stok' => 4]),
        ]));

        $this->assertEmpty($importRepeat->errors);
        $this->assertNotEmpty($importRepeat->warnings);
        $this->assertEquals(0, $importRepeat->jumlahMasuk);
        $this->assertEquals(4, $buku->fresh()->stok);
    }

    public function test_buku_rusak_dan_laporan_konsisten(): void
    {
        $service = app(PengadaanBukuService::class);
        $buku = $service->tambahJudulBaru([
            'kode_buku'   => 'CUSTOM-001',
            'judul'       => 'Biologi SMA',
            'pengarang'   => 'Dina',
            'lokasi_rak'  => 'R-2',
            'kategori_id' => $this->bacaanId,
            'stok'        => 5,
        ]);

        $this->assertEquals('CUSTOM-001', $buku->kode_buku);
        $this->assertNotEquals('CUSTOM-001', $buku->no_barcode);
        $this->assertMatchesRegularExpression('/^\d{13}$/', $buku->no_barcode);

        // Catat 1 buku rusak ringan & 1 rusak berat via endpoint
        $this->actingAs($this->admin)->post(route('admin.buku.catat_rusak'), [
            'buku_id'         => $buku->id,
            'qty'             => 1,
            'tanggal'         => now()->toDateString(),
            'jenis_kerusakan' => BookDamageLog::RINGAN_PERBAIKAN,
            'keterangan'      => 'Sampul lepas',
        ])->assertSessionHas('toast_success');

        $this->actingAs($this->admin)->post(route('admin.buku.catat_rusak'), [
            'buku_id'         => $buku->id,
            'qty'             => 1,
            'tanggal'         => now()->toDateString(),
            'jenis_kerusakan' => BookDamageLog::BERAT_PERMANEN,
            'keterangan'      => 'Halaman hilang parah',
        ])->assertSessionHas('toast_success');

        $buku->refresh();
        $this->assertEquals(3, $buku->stok);          // tersedia = 3
        $this->assertEquals(4, $buku->stok_tercatat); // tercatat = 3 tersedia + 1 rusak_perbaikan
        $this->assertEquals(2, BookDamageLog::where('buku_id', $buku->id)->count());

        // Laporan dengan filter kategori & kondisi
        $laporan = app(LaporanBulananService::class)->susun([
            'dari'     => now()->startOfMonth()->toDateString(),
            'sampai'   => now()->endOfMonth()->toDateString(),
            'kategori' => CollectionType::BACAAN,
        ]);

        $this->assertEquals(4, $laporan['stok']['total_tercatat']);
        $this->assertEquals(3, $laporan['stok']['tersedia']);
        $this->assertEquals(1, $laporan['stok']['rusak_perbaikan']);
        $this->assertEquals(1, $laporan['stok']['rusak_berat']);
        $this->assertCount(2, $laporan['stok']['daftar_rusak']);

        // Verifikasi Export Katalog memuat rincian stok & kode/barcode terpisah
        $exportRows = (new BukuKatalogExport())->collection();
        $row = $exportRows->first();
        $this->assertEquals('CUSTOM-001', $row[1]); // Kode Buku
        $this->assertEquals($buku->no_barcode, $row[2]); // No Barcode
        $this->assertEquals(4, $row[13]); // Stok Total (Tercatat)
        $this->assertEquals(3, $row[14]); // Tersedia
        $this->assertEquals(0, $row[15]); // Dipinjam
        $this->assertEquals(1, $row[16]); // Rusak (Perbaikan)
        $this->assertEquals(1, $row[17]); // Rusak Berat
        $this->assertEquals(0, $row[18]); // Hilang

        // Verifikasi Export Sirkulasi Buku Paket
        $this->actingAs($this->admin)
            ->get(route('admin.sirkulasi_paket.export'))
            ->assertOk();
    }

    public function test_bulk_hapus_pada_buku_dan_akun_aman(): void
    {
        $service = app(PengadaanBukuService::class);
        $b1 = $service->tambahJudulBaru([
            'judul'       => 'Buku Uji Hapus 1',
            'pengarang'   => 'Penulis A',
            'lokasi_rak'  => 'R-1',
            'kategori_id' => $this->bacaanId,
            'stok'        => 1,
        ]);
        $b2 = $service->tambahJudulBaru([
            'judul'       => 'Buku Uji Hapus 2',
            'pengarang'   => 'Penulis B',
            'lokasi_rak'  => 'R-1',
            'kategori_id' => $this->bacaanId,
            'stok'        => 1,
        ]);

        $this->actingAs($this->admin)->post(route('admin.buku.bulk_hapus'), [
            'selected' => [$b1->id, $b2->id],
        ])->assertSessionHas('toast_success');

        $this->assertSoftDeleted('buku', ['id' => $b1->id]);
        $this->assertSoftDeleted('buku', ['id' => $b2->id]);

        $otherUser = User::factory()->create(['role_id' => 2]);
        $this->actingAs($this->admin)->post(route('admin.akun.bulk_hapus'), [
            'selected' => [$this->admin->id, $otherUser->id],
        ])->assertSessionHas('toast_success');

        // Akun sendiri tidak ikut terhapus, akun lain terhapus
        $this->assertDatabaseHas('users', ['id' => $this->admin->id]);
        $this->assertDatabaseMissing('users', ['id' => $otherUser->id]);
    }
}
