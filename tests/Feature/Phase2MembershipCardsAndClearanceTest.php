<?php

namespace Tests\Feature;

use App\Models\Buku;
use App\Models\ClearanceCertificate;
use App\Models\Denda;
use App\Models\DetailPeminjaman;
use App\Models\Peminjaman;
use App\Models\Siswa;
use App\Models\User;
use App\Services\ClearanceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use RuntimeException;
use Tests\TestCase;
use ZipArchive;

class Phase2MembershipCardsAndClearanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_student_import_is_idempotent_and_reports_invalid_rows(): void
    {
        $admin = User::factory()->admin()->create();

        $csvContent = implode("\n", [
            'nis,nisn,nama,kelas,jenis_kelamin,tanggal_lahir,alamat,no_hp,status',
            '240101,0011223344,Andi Pratama,X IPA 1,L,2009-04-15,Citeureup,081234567890,Aktif',
            '240102,0011223345,Siti Aminah,X IPA 1,Perempuan,17/08/2009,Bogor,081234567891,Aktif',
            '240103,0011223346,Rizky Ramadhan,XI IPS 1,Laki-laki,12 AGUSTUS 2008,Cibinong,081234567892,Aktif',
            '240104,0011223347,,X IPA 1,X,2009-01-01,Alamat,08123,Aktif', // invalid: nama kosong & JK salah
        ]);

        $file1 = UploadedFile::fake()->createWithContent('siswa_batch1.csv', $csvContent);

        $res1 = $this->actingAs($admin)->post(route('admin.import_siswa'), ['file' => $file1]);
        $res1->assertRedirect(route('admin.siswa'));
        $res1->assertSessionHas('import_errors');
        $res1->assertSessionHas('import_errors');

        $errors = session('import_errors');
        $this->assertCount(1, $errors);
        $this->assertStringContainsString('Baris 5', $errors[0]);

        $this->assertSame(3, Siswa::count());
        $andi = Siswa::where('nisn', '0011223344')->firstOrFail();
        $this->assertSame('SIS-240101', $andi->barcode);
        $this->assertSame('2009-04-15', $andi->tanggal_lahir);

        $siti = Siswa::where('nisn', '0011223345')->firstOrFail();
        $this->assertSame('2009-08-17', $siti->tanggal_lahir);

        $rizky = Siswa::where('nisn', '0011223346')->firstOrFail();
        $this->assertSame('2008-08-12', $rizky->tanggal_lahir);

        // Impor ulang dengan perubahan kelas Andi -> harus upsert (tidak menggandakan baris!)
        $csvReimport = implode("\n", [
            'nis,nisn,nama,kelas,jenis_kelamin,tanggal_lahir,alamat,no_hp,status',
            '240101,0011223344,Andi Pratama,XI IPA 1,L,2009-04-15,Citeureup,081234567890,Aktif',
            '240102,0011223345,Siti Aminah,X IPA 1,Perempuan,17/08/2009,Bogor,081234567891,Aktif',
            '240103,0011223346,Rizky Ramadhan,XI IPS 1,Laki-laki,12 AGUSTUS 2008,Cibinong,081234567892,Aktif',
        ]);
        $file2 = UploadedFile::fake()->createWithContent('siswa_reimport.csv', $csvReimport);

        $this->actingAs($admin)->post(route('admin.import_siswa'), ['file' => $file2])
            ->assertRedirect(route('admin.siswa'))
            ->assertSessionMissing('import_errors');

        $this->assertSame(3, Siswa::count());
        $this->assertSame('XI IPA 1', $andi->fresh()->kelas);

        // Uji juga impor file .xlsx asli hasil template SiswaFormatExport
        $xlsxBytes = \Maatwebsite\Excel\Facades\Excel::raw(new \App\Exports\SiswaFormatExport(), \Maatwebsite\Excel\Excel::XLSX);
        $tmpDir    = storage_path('framework/testing');
        if (!is_dir($tmpDir)) {
            @mkdir($tmpDir, 0775, true);
        }
        $tmpXlsx   = $tmpDir . DIRECTORY_SEPARATOR . 'tpl_siswa_' . uniqid() . '.xlsx';
        file_put_contents($tmpXlsx, $xlsxBytes);

        try {
            $xlsxFile = new UploadedFile(
                $tmpXlsx,
                'template_siswa.xlsx',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                null,
                true
            );
            $this->actingAs($admin)
                ->post(route('admin.import_siswa'), ['file' => $xlsxFile])
                ->assertRedirect(route('admin.siswa'));
            $this->assertSame(4, Siswa::count()); // +1 Budi Santoso dari template .xlsx
        } finally {
            @unlink($tmpXlsx);
        }

        // Pastikan tombol Download Excel (.xlsx) berfungsi (bukan 404)
        $this->actingAs($admin)
            ->get(route('admin.export_siswa'))
            ->assertStatus(200);

        // Pastikan file berekstensi selain .xlsx/.xls/.csv (mis. .txt / .pdf) tetap ditolak
        $badFile = UploadedFile::fake()->createWithContent('bukan_excel.txt', $csvReimport);
        $this->actingAs($admin)
            ->post(route('admin.import_siswa'), ['file' => $badFile])
            ->assertSessionHasErrors('file');
    }

    public function test_zip_cards_per_class_and_a4_sheet_generate_exact_valid_cards(): void
    {
        $petugas = User::factory()->petugas()->create();

        Siswa::factory()->count(4)->kelas('X IPA 1')->create();
        Siswa::factory()->count(2)->kelas('XI IPS 1')->create();
        Siswa::factory()->graduated(2025)->kelas('X IPA 1')->create(); // alumni tidak ikut kartu aktif

        // Barcode seluruh siswa unik
        $allBarcodes = Siswa::withTrashed()->pluck('barcode')->all();
        $this->assertCount(count($allBarcodes), array_unique($allBarcodes));

        // Petugas berizin kartu.cetak mengunduh ZIP kelas X IPA 1
        $zipResp = $this->actingAs($petugas)
            ->get(route('petugas.kartu_kelas.zip', ['kelas' => 'X IPA 1']));

        $zipResp->assertStatus(200);
        $zipBytes = $zipResp->streamedContent();
        $this->assertNotEmpty($zipBytes);

        $tmpZip = tempnam(sys_get_temp_dir(), 'test_kartu_') . '.zip';
        file_put_contents($tmpZip, $zipBytes);

        $za = new ZipArchive();
        $this->assertTrue($za->open($tmpZip) === true);
        $this->assertSame(4, $za->numFiles); // Persis sama dengan jumlah siswa aktif X IPA 1

        $firstPng = $za->getFromIndex(0);
        $this->assertStringStartsWith("\x89PNG", $firstPng);
        $imgInfo = getimagesizefromstring($firstPng);
        $this->assertSame(1012, $imgInfo[0]);
        $this->assertSame(638, $imgInfo[1]);

        $za->close();
        @unlink($tmpZip);

        // Cetak Lembar A4 PDF per kelas
        $a4Resp = $this->actingAs($petugas)
            ->get(route('petugas.kartu_kelas.a4', ['kelas' => 'X IPA 1']));

        $a4Resp->assertStatus(200);
        $this->assertStringStartsWith('%PDF-', $a4Resp->getContent());
    }

    public function test_two_step_class_archiving_soft_deletes_clear_students_and_holds_obligated_ones(): void
    {
        $admin = User::factory()->admin()->create();

        $clearStudent = Siswa::factory()->kelas('XII IPA 2')->create(['nama' => 'Siswa Bersih']);
        $busyStudent  = Siswa::factory()->kelas('XII IPA 2')->create(['nama' => 'Siswa Pinjam Buku']);

        $book = Buku::factory()->bacaan()->create();
        $loan = Peminjaman::create([
            'siswa_id'        => $busyStudent->id,
            'tanggal_pinjam'  => now()->subDays(2)->toDateString(),
            'tanggal_kembali' => now()->addDay()->toDateString(),
            'status'          => 'Dipinjam',
        ]);
        DetailPeminjaman::create([
            'id_peminjaman' => $loan->id,
            'buku_id'       => $book->id,
            'qty'           => 1,
            'status'        => 'Dipinjam',
        ]);

        // Langkah 1: Preview jumlah terdampak & tanggungan
        $this->actingAs($admin)
            ->getJson(route('admin.siswa.arsip_preview', ['kelas' => 'XII IPA 2']))
            ->assertOk()
            ->assertJson([
                'ok'              => true,
                'total_siswa'     => 2,
                'clear_count'     => 1,
                'unsettled_count' => 1,
            ]);

        // Gagal bila kata konfirmasi salah
        $this->actingAs($admin)
            ->post(route('admin.siswa.arsip_kelas'), [
                'kelas'            => 'XII IPA 2',
                'tahun_lulus'      => 2026,
                'konfirmasi_arsip' => 'SALAH',
            ])
            ->assertSessionHasErrors('konfirmasi_arsip');

        // Langkah 2: Konfirmasi valid tanpa paksa -> hanya yang bersih diarsipkan, yang bertanggungan ditahan
        $this->actingAs($admin)
            ->post(route('admin.siswa.arsip_kelas'), [
                'kelas'            => 'XII IPA 2',
                'tahun_lulus'      => 2026,
                'konfirmasi_arsip' => 'ARSIPKAN',
            ])
            ->assertRedirect();

        $archivedClear = Siswa::withTrashed()->findOrFail($clearStudent->id);
        $this->assertTrue($archivedClear->trashed());
        $this->assertSame('graduated', $archivedClear->status);
        $this->assertSame(2026, (int) $archivedClear->tahun_lulus);

        $stillActiveBusy = Siswa::withTrashed()->findOrFail($busyStudent->id);
        $this->assertFalse($stillActiveBusy->trashed());
        $this->assertSame('active', $stillActiveBusy->status);

        // Hapus permanen tetap ditolak
        $this->expectException(RuntimeException::class);
        $archivedClear->forceDelete();
    }

    public function test_clearance_certificate_checks_reading_textbook_fines_and_stores_unique_numbers(): void
    {
        $admin = User::factory()->admin()->create();

        $sClean1   = Siswa::factory()->kelas('XII IPS 1')->create();
        $sClean2   = Siswa::factory()->kelas('XII IPS 1')->create();
        $sReading  = Siswa::factory()->kelas('XII IPS 1')->create();
        $sTextbook = Siswa::factory()->kelas('XII IPS 1')->create();
        $sFine     = Siswa::factory()->kelas('XII IPS 1')->create();

        // Pinjaman bacaan aktif
        $bBacaan = Buku::factory()->bacaan()->create();
        $p1 = Peminjaman::create([
            'siswa_id'        => $sReading->id,
            'tanggal_pinjam'  => now()->subDay()->toDateString(),
            'tanggal_kembali' => now()->addDays(2)->toDateString(),
            'status'          => 'Dipinjam',
        ]);
        DetailPeminjaman::create([
            'id_peminjaman' => $p1->id,
            'buku_id'       => $bBacaan->id,
            'qty'           => 1,
            'status'        => 'Dipinjam',
        ]);

        // Pinjaman paket belum kembali
        $bPaket = Buku::factory()->paket('Sejarah', 'XII')->create();
        $p2 = Peminjaman::create([
            'siswa_id'        => $sTextbook->id,
            'tanggal_pinjam'  => now()->subMonths(6)->toDateString(),
            'tanggal_kembali' => now()->addMonth()->toDateString(),
            'status'          => 'Dipinjam',
        ]);
        DetailPeminjaman::create([
            'id_peminjaman' => $p2->id,
            'buku_id'       => $bPaket->id,
            'qty'           => 1,
            'status'        => 'Dipinjam',
        ]);

        // Denda belum lunas (buku sudah kembali tapi denda unpaid)
        $p3 = Peminjaman::create([
            'siswa_id'        => $sFine->id,
            'tanggal_pinjam'  => now()->subDays(10)->toDateString(),
            'tanggal_kembali' => now()->subDays(7)->toDateString(),
            'status'          => 'Kembali',
        ]);
        $det3 = DetailPeminjaman::create([
            'id_peminjaman'   => $p3->id,
            'buku_id'         => $bBacaan->id,
            'qty'             => 1,
            'status'          => 'Kembali',
            'tanggal_kembali' => now()->subDays(2),
        ]);
        Denda::create([
            'detail_peminjaman_id' => $det3->id,
            'siswa_id'             => $sFine->id,
            'is_final'             => true,
            'tanggal_dikembalikan' => now()->subDays(2),
            'qty_terlambat'        => 1,
            'hari_terlambat'       => 5,
            'tarif_per_hari'       => 1000,
            'total_denda'          => 5000,
            'status'               => Denda::UNPAID,
        ]);

        /** @var ClearanceService $svc */
        $svc = app(ClearanceService::class);
        $map = $svc->checkObligationsForMany([$sClean1->id, $sReading->id, $sTextbook->id, $sFine->id]);

        $this->assertTrue($map[$sClean1->id]['is_clear']);
        $this->assertFalse($map[$sReading->id]['is_clear']);
        $this->assertFalse($map[$sTextbook->id]['is_clear']);
        $this->assertFalse($map[$sFine->id]['is_clear']);

        // Siswa dengan pinjaman / denda ditolak saat cetak surat
        foreach ([$sReading, $sTextbook, $sFine] as $blockedStudent) {
            $this->actingAs($admin)
                ->get(route('admin.bebas_perpus.cetak', $blockedStudent->id))
                ->assertStatus(302);

            $this->assertDatabaseMissing('clearance_certificates', ['siswa_id' => $blockedStudent->id]);
        }

        // Siswa bebas berhasil dicetak, idempoten saat dicetak ulang, dan nomor surat berurutan unik
        $pdfResp1 = $this->actingAs($admin)->get(route('admin.bebas_perpus.cetak', $sClean1->id));
        $pdfResp1->assertStatus(200);
        $this->assertStringStartsWith('%PDF-', $pdfResp1->getContent());

        // Cetak ulang siswa yang sama memakai nomor surat yang sama
        $this->actingAs($admin)->get(route('admin.bebas_perpus.cetak', $sClean1->id))->assertStatus(200);
        $this->assertSame(1, ClearanceCertificate::where('siswa_id', $sClean1->id)->count());

        // Siswa kedua mendapat nomor surat unik berikutnya
        $this->actingAs($admin)->get(route('admin.bebas_perpus.cetak', $sClean2->id))->assertStatus(200);

        $cert1 = ClearanceCertificate::where('siswa_id', $sClean1->id)->firstOrFail();
        $cert2 = ClearanceCertificate::where('siswa_id', $sClean2->id)->firstOrFail();
        $this->assertNotSame($cert1->certificate_number, $cert2->certificate_number);

        // Unduh ZIP kelas XII IPS 1: berisi 2 PDF siswa bebas + 1 file _CATATAN_BELUM_BEBAS.txt (total 3 file)
        $zipResp = $this->actingAs($admin)->get(route('admin.bebas_perpus.kelas_zip', ['kelas' => 'XII IPS 1']));
        $zipResp->assertStatus(200);

        $tmpZip = tempnam(sys_get_temp_dir(), 'test_bp_') . '.zip';
        file_put_contents($tmpZip, $zipResp->streamedContent());

        $za = new ZipArchive();
        $this->assertTrue($za->open($tmpZip) === true);
        $this->assertSame(3, $za->numFiles);
        $this->assertNotFalse($za->locateName('_CATATAN_BELUM_BEBAS.txt'));
        $za->close();
        @unlink($tmpZip);

        // Auditor read-only (role 3) ditolak 403 pada halaman penerbitan bebas perpus
        $auditor = User::factory()->auditor()->create();
        $this->actingAs($auditor)
            ->get(route('admin.bebas_perpus.index'))
            ->assertStatus(403);
    }
}
