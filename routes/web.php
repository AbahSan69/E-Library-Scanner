<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BukuController;
use App\Http\Controllers\SiswaController;
use App\Http\Controllers\AkunController;
use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\RolePermissionController;
use App\Http\Controllers\PeminjamanController;
use App\Http\Controllers\PengembalianController;
use App\Http\Controllers\DendaController;
use App\Http\Controllers\PengaturanDendaController;
use App\Http\Controllers\PengaturanPerpusController;
use App\Http\Controllers\LaporanBulananController;
use App\Http\Controllers\KeanggotaanController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\GlobalDashboardController;
use App\Http\Controllers\FakturPembelianController;
use App\Http\Controllers\SirkulasiController;
use App\Http\Controllers\SirkulasiPaketController;
use App\Http\Controllers\KartuKelasController;
use App\Http\Controllers\ClearanceController;
use App\Http\Controllers\BukuTamuController;
use App\Models\Peminjaman;

Route::get('/', [AuthController::class, 'index'])->name('halaman_login');
Route::post('/', [AuthController::class, 'login'])->middleware('throttle:login')->name('login');
Route::middleware(['auth'])->group(function () {
    Route::get('/dashboard', [GlobalDashboardController::class, 'dashboard'])->name('dashboard');
    Route::middleware(['role:1'])->prefix('admin')->name('admin.')->group(function () {
        Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
        //Buku
        Route::get('/buku', [BukuController::class, 'index'])->name('buku');
        Route::post('/simpan_buku', [BukuController::class, 'simpan_buku'])->name('simpan_buku');
        Route::post('/edit_buku', [BukuController::class, 'edit_buku'])->name('edit_buku');
        Route::delete('/hapus_buku/{id}', [BukuController::class, 'hapus_buku'])->name('hapus_buku');
        Route::post('/buku/bulk-hapus', [BukuController::class, 'bulkHapus'])->name('buku.bulk_hapus');
        Route::get('/cetak/{id}', [BukuController::class, 'cetak'])->name('cetak');
        Route::get('/cetakPdf/{id}', [BukuController::class, 'cetakPdf'])->name('cetakPdf');
        Route::post('/import', [BukuController::class, 'import_excel'])->name('import');
        Route::get('/downloadBarcode/{no_barcode}', [BukuController::class, 'downloadBarcode'])->name('downloadBarcode');
        Route::post('/download-barcode', [BukuController::class, 'downloadBulkBarcode'])->name('downloadBulkBarcode');
        Route::get('downloadBarcodeSatuan/{id}', [BukuController::class, 'downloadBarcodeSatuan'])->name('downloadBarcodeSatuan');
        Route::get('/format_buku', [BukuController::class, 'download_format'])->name('format_buku');

        Route::get('/buku/lookup', [FakturPembelianController::class, 'lookup'])->name('buku.lookup');    
        Route::post('/faktur/simpan', [FakturPembelianController::class, 'simpan'])->name('faktur.simpan');
        Route::delete('/faktur/{faktur}', [FakturPembelianController::class, 'hapus'])->middleware('permission:faktur.batalkan')->name('faktur.hapus');
        Route::post('/buku/sesuaikan-stok', [BukuController::class, 'sesuaikan_stok'])->middleware('permission:stok.koreksi')->name('sesuaikan_stok');
        Route::post('/buku/bulk-kategori', [BukuController::class, 'bulkKategori'])->name('buku.bulk_kategori');
        Route::post('/buku/generate-kode', [BukuController::class, 'generateKodeKosong'])->name('buku.generate_kode');
        Route::post('/buku/catat-rusak', [BukuController::class, 'catatRusak'])->name('buku.catat_rusak');
        Route::get('/faktur/template', [FakturPembelianController::class, 'template'])->name('faktur.template');
        Route::get('/faktur/export', [FakturPembelianController::class, 'export'])->name('faktur.export');
        Route::post('/faktur/import', [FakturPembelianController::class, 'import'])->name('faktur.import');
        Route::get('/buku/export', [BukuController::class, 'export_excel'])->name('buku.export');
        //Siswa & Keanggotaan (Menu #2)
        Route::middleware('permission:anggota.kelola')->group(function () {
            Route::get('/siswa', [SiswaController::class, 'index'])->name('siswa');
            Route::post('/simpan_siswa', [SiswaController::class, 'simpan_siswa'])->name('simpan_siswa');
            Route::post('/import_siswa', [SiswaController::class, 'import_excel'])->middleware('throttle:10,1')->name('import_siswa');
            Route::post('/edit_siswa', [SiswaController::class, 'edit_siswa'])->name('edit_siswa');
            Route::delete('/hapus_siswa/{id}', [SiswaController::class, 'hapus_siswa'])->name('hapus_siswa');
            Route::get('/download_format_siswa', [SiswaController::class, 'download_format'])->name('download_format_siswa');
            Route::get('/export-siswa', [SiswaController::class, 'export_excel'])->name('export_siswa');
            Route::get('/siswa/arsip-kelas/preview', [SiswaController::class, 'previewArsipKelas'])->name('siswa.arsip_preview');
            Route::post('/siswa/arsip-kelas', [SiswaController::class, 'arsipkanKelas'])->name('siswa.arsip_kelas');
        });
        Route::middleware('permission:kartu.cetak')->group(function () {
            Route::get('/qr-siswa/{id}', [SiswaController::class, 'qrSiswa'])->name('qr');
            Route::post('/qr-siswa-bulk', [SiswaController::class, 'qrBulk'])->name('qr_bulk');
            Route::get('barcode-siswa-zip', [SiswaController::class, 'downloadZipKartu'])->name('zip_kartu');
            Route::get('/barcode-siswa/{id}', [SiswaController::class, 'barcodeSiswa'])->name('barcode');
            Route::post('/barcode-siswa-bulk', [SiswaController::class, 'barcodeBulk'])->name('barcode_bulk');
        });
        
        //Sirkulasi
        Route::get('/sirkulasi', [SirkulasiController::class, 'index'])->name('sirkulasi');

        Route::middleware('permission:sirkulasi_paket.kelola')->prefix('sirkulasi-paket')->name('sirkulasi_paket.')->group(function () {
            Route::get('/', [SirkulasiPaketController::class, 'index'])->name('index');
            Route::get('/export', [SirkulasiPaketController::class, 'export'])->name('export');
            Route::post('/pinjam', [SirkulasiPaketController::class, 'pinjam'])->name('pinjam');
            Route::post('/kembali', [SirkulasiPaketController::class, 'kembali'])->name('kembali');
            Route::get('/siswa/{siswa}', [SirkulasiPaketController::class, 'pinjamanSiswa'])->name('siswa');
        });
        Route::get('/peminjaman', [SirkulasiController::class, 'index'])->name('peminjaman');
        Route::get('/coba', [SirkulasiController::class, 'index'])->name('coba')->defaults('tab', 'pinjam');
        Route::get('/pengembalian', [SirkulasiController::class, 'index'])->name('pengembalian')->defaults('tab', 'kembali'); // nama route pengembalian lu mungkin beda
        Route::get('/denda', [SirkulasiController::class, 'index'])->name('denda')->defaults('tab', 'denda');

        //Peminjaman
        // Route::get('/peminjaman', [PeminjamanController::class, 'index'])->name('peminjaman');
        Route::post('/simpan_peminjaman', [PeminjamanController::class, 'simpan_peminjaman'])->name('simpan_peminjaman');
        Route::post('/edit_peminjaman', [PeminjamanController::class, 'edit_peminjaman'])->name('edit_peminjaman');
        Route::post('/peminjaman/{peminjaman}/perpanjang', [PeminjamanController::class, 'perpanjang'])->name('peminjaman.perpanjang');
        Route::delete('/hapus_peminjaman/{id}', [PeminjamanController::class, 'hapus_peminjaman'])->name('hapus_peminjaman');
        Route::post('/peminjaman/bulk-hapus', [PeminjamanController::class, 'bulkHapus'])->name('peminjaman.bulk_hapus');
        Route::get('/cariSiswa', [PeminjamanController::class, 'cariSiswa'])->name('cariSiswa');
        Route::post('/export', [PeminjamanController::class, 'export_pinjaman'])->name('export');
        Route::get('/get-buku/{kode}', [PeminjamanController::class, 'show'])->name('get-buku');
        Route::get('/get-siswa/{nisn}', [PeminjamanController::class, 'show_siswa'])->name('get-siswa'); 
        // Sesuaikan nama controller dan method
        // Route::get('/tambah_peminjaman', [PeminjamanController::class, 'coba'])->name('coba');


        // web.php
        Route::get('/siswa/search', [PeminjamanController::class, 'search'])->name('siswa.search');

        //Pengembalian
        // Route::get('/pengembalian', [PengembalianController::class, 'index'])->name('pengembalian');
        Route::get('/cariBarcode/{barcode}', [PengembalianController::class, 'cariBarcode'])->name('cariBarcode');
        Route::post('/simpan_pengembalian', [PengembalianController::class, 'simpan_pengembalian'])->name('simpan_pengembalian');
        Route::get('/get-buku-kembali/{kode}', [PengembalianController::class, 'show'])->name('get-buku-kembali');
        Route::get('/get-siswa-by-buku/{kodeBuku}', [PengembalianController::class, 'show_siswa_by_buku'])->name('get-siswa-by-buku');

        //Denda
        // Route::get('/denda', [DendaController::class, 'index'])->name('denda.index');
        Route::post('/denda/{denda}/bayar', [DendaController::class, 'bayar'])->name('denda.bayar');
        Route::post('/denda/{denda}/dispensasi', [DendaController::class, 'dispensasi'])->name('denda.dispensasi');
        //Denda & Pengaturan Perpustakaan
        Route::middleware('permission:pengaturan.kelola')->group(function () {
            Route::get('/denda-pengaturan', [PengaturanDendaController::class, 'index'])->name('denda.pengaturan');
            Route::put('/denda-pengaturan', [PengaturanDendaController::class, 'update'])->name('denda.pengaturan.update');
            Route::post('/denda-pengaturan/libur', [PengaturanDendaController::class, 'tambahLibur'])->name('denda.libur.store');
            Route::delete('/denda-pengaturan/libur/{hariLibur}', [PengaturanDendaController::class, 'hapusLibur'])->name('denda.libur.destroy');

            Route::prefix('pengaturan')->name('pengaturan.')->group(function () {
                Route::get('/', [PengaturanPerpusController::class, 'index'])->name('index');
                Route::put('/profil', [PengaturanPerpusController::class, 'updateProfil'])->name('profil.update');
                Route::put('/aturan', [PengaturanPerpusController::class, 'updateAturan'])->name('aturan.update');
                Route::put('/template', [PengaturanPerpusController::class, 'updateTemplate'])->name('template.update');
                Route::post('/tahun-ajaran', [PengaturanPerpusController::class, 'storeAcademicYear'])->name('tahun_ajaran.store');
                Route::post('/tahun-ajaran/{academicYear}/aktifkan', [PengaturanPerpusController::class, 'activateAcademicYear'])->name('tahun_ajaran.activate');
                Route::delete('/tahun-ajaran/{academicYear}', [PengaturanPerpusController::class, 'destroyAcademicYear'])->name('tahun_ajaran.destroy');
                Route::post('/cadangan', [PengaturanPerpusController::class, 'createBackup'])->name('cadangan.create');
                Route::get('/cadangan/{filename}/unduh', [PengaturanPerpusController::class, 'downloadBackup'])->name('cadangan.download');
                Route::delete('/cadangan/{filename}', [PengaturanPerpusController::class, 'deleteBackup'])->name('cadangan.destroy');
            });
        });

        //Laporan
        Route::get('laporan-bulanan', [LaporanBulananController::class, 'index'])->name('laporan.index');
        Route::get('laporan-bulanan/pdf', [LaporanBulananController::class, 'pdf'])->name('laporan.pdf');
        Route::get('laporan-bulanan/csv', [LaporanBulananController::class, 'csv'])->name('laporan.csv');

        //Laporan
        Route::get('keanggotaan', [KeanggotaanController::class, 'index'])->name('keanggotaan.index');
        Route::get('keanggotaan/kenaikan-kelas', [KeanggotaanController::class, 'kenaikan'])->name('keanggotaan.kenaikan');
        Route::post('keanggotaan/kenaikan-kelas/naik', [KeanggotaanController::class, 'naik'])->name('keanggotaan.naik');
        Route::post('keanggotaan/kenaikan-kelas/lulus', [KeanggotaanController::class, 'lulus'])->name('keanggotaan.lulus');
        Route::post('keanggotaan/{siswa}/status', [KeanggotaanController::class, 'ubahStatus'])->name('keanggotaan.status');
        Route::post('keanggotaan/{siswa}/kelas', [KeanggotaanController::class, 'ubahKelas'])->name('keanggotaan.kelas');
        Route::get('keanggotaan/{siswa}/bebas-pustaka', [KeanggotaanController::class, 'bebasPustaka'])->name('keanggotaan.bebas_pustaka');

        Route::middleware('permission:kartu.cetak')->group(function () {
            Route::get('kartu-kelas', [KartuKelasController::class, 'index'])->name('kartu_kelas');
            Route::get('kartu-kelas/zip', [KartuKelasController::class, 'zipKartu'])->name('kartu_kelas.zip');
            Route::get('kartu-kelas/cetak-a4', [KartuKelasController::class, 'cetakLembarA4'])->name('kartu_kelas.a4');
            Route::get('kartu-kelas/zip-bebas-pustaka', [KartuKelasController::class, 'zipBebasPustaka'])->name('kartu_kelas.zip_bp');
            Route::get('kartu-siswa/{siswa}', [KartuKelasController::class, 'kartuSiswa'])->name('kartu_siswa');
            Route::post('kartu-siswa-bulk', [KartuKelasController::class, 'kartuTerpilih'])->name('kartu_siswa_bulk');
        });

        // Kartu Bebas Perpus (Menu #3)
        Route::middleware('permission:bebas_perpus.terbitkan')->prefix('bebas-perpus')->name('bebas_perpus.')->group(function () {
            Route::get('/', [ClearanceController::class, 'index'])->name('index');
            Route::get('/siswa/{siswa}/cetak', [ClearanceController::class, 'cetakSiswa'])->name('cetak');
            Route::get('/kelas/pdf', [ClearanceController::class, 'cetakKelasPdf'])->name('kelas_pdf');
            Route::get('/kelas/zip', [ClearanceController::class, 'downloadKelasZip'])->name('kelas_zip');
        });
    
        //Akun, Peran & Izin, Log Aktivitas
        Route::middleware('permission:pengguna.kelola')->group(function () {
            Route::get('/akun', [AkunController::class, 'index'])->name('akun');
            Route::post('/simpan_akun', [AkunController::class, 'simpan_akun'])->name('simpan_akun');
            Route::post('/edit_akun', [AkunController::class, 'edit_akun'])->name('edit_akun');
            Route::delete('/hapus_akun/{id}', [AkunController::class, 'hapus_akun'])->name('hapus_akun');
            Route::post('/akun/bulk-hapus', [AkunController::class, 'bulkHapus'])->name('akun.bulk_hapus');

            Route::get('/peran-izin', [RolePermissionController::class, 'index'])->name('roles.index');
            Route::put('/peran-izin/{role}', [RolePermissionController::class, 'update'])->name('roles.update');
            Route::get('/log-aktivitas', [ActivityLogController::class, 'index'])->name('logs.index');
        });

        Route::prefix('buku-tamu')
            ->name('buku-tamu.')
            ->controller(BukuTamuController::class)
            ->group(function () {
                Route::get('/', 'kiosk')->name('kiosk');
                Route::post('/scan', 'scan')->name('scan');
                Route::get('/log', 'log')->name('log');
                Route::get('/export', 'export')->name('export');
                Route::post('/', 'store')->name('store');
                Route::put('/{bukuTamu}', 'update')->name('update');
                Route::patch('/{bukuTamu}/keluar', 'keluar')->name('keluar');
                Route::post('/bulk-destroy', 'bulkDestroy')->name('bulk_destroy');
                Route::delete('/{bukuTamu}', 'destroy')->name('destroy');
            });
    });

    Route::middleware(['role:2'])->prefix('petugas')->name('petugas.')->group(function () {
        Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
        //Buku (terpadu dengan StockLedgerService & PengadaanBukuService)
        Route::middleware('permission:faktur.kelola|stok.audit')->group(function () {
            Route::get('/buku', [BukuController::class, 'index'])->name('buku');
            Route::post('/simpan_buku', [BukuController::class, 'simpan_buku'])->middleware('permission:faktur.kelola')->name('simpan_buku');
            Route::post('/edit_buku', [BukuController::class, 'edit_buku'])->middleware('permission:faktur.kelola')->name('edit_buku');
            Route::delete('/hapus_buku/{id}', [BukuController::class, 'hapus_buku'])->middleware('permission:faktur.kelola')->name('hapus_buku');
            Route::post('/buku/bulk-hapus', [BukuController::class, 'bulkHapus'])->middleware('permission:faktur.kelola')->name('buku.bulk_hapus');
            Route::get('/cetak/{id}', [BukuController::class, 'cetak'])->name('cetak');
            Route::get('/cetakPdf/{id}', [BukuController::class, 'cetakPdf'])->name('cetakPdf');
            Route::post('/import', [BukuController::class, 'import_excel'])->middleware('permission:faktur.kelola')->name('import');
            Route::get('/downloadBarcode/{no_barcode}', [BukuController::class, 'downloadBarcode'])->name('downloadBarcode');
            Route::post('/download-barcode', [BukuController::class, 'downloadBulkBarcode'])->name('downloadBulkBarcode');
            Route::get('downloadBarcodeSatuan/{id}', [BukuController::class, 'downloadBarcodeSatuan'])->name('downloadBarcodeSatuan');
            Route::get('/format_buku', [BukuController::class, 'download_format'])->name('format_buku');
            Route::get('/buku/export', [BukuController::class, 'export_excel'])->name('buku.export');
            Route::post('/buku/sesuaikan-stok', [BukuController::class, 'sesuaikan_stok'])->middleware('permission:stok.koreksi')->name('sesuaikan_stok');
            Route::post('/buku/bulk-kategori', [BukuController::class, 'bulkKategori'])->middleware('permission:faktur.kelola')->name('buku.bulk_kategori');
            Route::post('/buku/generate-kode', [BukuController::class, 'generateKodeKosong'])->middleware('permission:faktur.kelola')->name('buku.generate_kode');
            Route::post('/buku/catat-rusak', [BukuController::class, 'catatRusak'])->middleware('permission:faktur.kelola')->name('buku.catat_rusak');

            Route::get('/buku/lookup', [FakturPembelianController::class, 'lookup'])->name('buku.lookup');
            Route::post('/faktur/simpan', [FakturPembelianController::class, 'simpan'])->middleware('permission:faktur.kelola')->name('faktur.simpan');
            Route::delete('/faktur/{faktur}', [FakturPembelianController::class, 'hapus'])->middleware('permission:faktur.batalkan')->name('faktur.hapus');
            Route::get('/faktur/template', [FakturPembelianController::class, 'template'])->name('faktur.template');
            Route::get('/faktur/export', [FakturPembelianController::class, 'export'])->name('faktur.export');
            Route::post('/faktur/import', [FakturPembelianController::class, 'import'])->middleware('permission:faktur.kelola')->name('faktur.import');
        });

        //Siswa & Kartu (disatukan ke controller terpadu ber-izin granular)
        Route::middleware('permission:anggota.kelola')->group(function () {
            Route::get('/siswa', [SiswaController::class, 'index'])->name('siswa');
            Route::post('/simpan_siswa', [SiswaController::class, 'simpan_siswa'])->name('simpan_siswa');
            Route::post('/import_siswa', [SiswaController::class, 'import_excel'])->middleware('throttle:10,1')->name('import_siswa');
            Route::post('/edit_siswa', [SiswaController::class, 'edit_siswa'])->name('edit_siswa');
            Route::delete('/hapus_siswa/{id}', [SiswaController::class, 'hapus_siswa'])->name('hapus_siswa');
            Route::get('/download_format_siswa', [SiswaController::class, 'download_format'])->name('download_format_siswa');
            Route::get('/export-siswa', [SiswaController::class, 'export_excel'])->name('export_siswa');
            Route::get('/siswa/arsip-kelas/preview', [SiswaController::class, 'previewArsipKelas'])->name('siswa.arsip_preview');
            Route::post('/siswa/arsip-kelas', [SiswaController::class, 'arsipkanKelas'])->name('siswa.arsip_kelas');
        });

        Route::middleware('permission:kartu.cetak')->group(function () {
            Route::get('/qr-siswa/{id}', [SiswaController::class, 'qrSiswa'])->name('qr');
            Route::post('/qr-siswa-bulk', [SiswaController::class, 'qrBulk'])->name('qr_bulk');
            Route::get('/barcode-siswa/{id}', [SiswaController::class, 'barcodeSiswa'])->name('barcode');
            Route::post('/barcode-siswa-bulk', [SiswaController::class, 'barcodeBulk'])->name('barcode_bulk');
            Route::get('kartu-kelas', [KartuKelasController::class, 'index'])->name('kartu_kelas');
            Route::get('kartu-kelas/zip', [KartuKelasController::class, 'zipKartu'])->name('kartu_kelas.zip');
            Route::get('kartu-kelas/cetak-a4', [KartuKelasController::class, 'cetakLembarA4'])->name('kartu_kelas.a4');
            Route::get('kartu-kelas/zip-bebas-pustaka', [KartuKelasController::class, 'zipBebasPustaka'])->name('kartu_kelas.zip_bp');
            Route::get('kartu-siswa/{siswa}', [KartuKelasController::class, 'kartuSiswa'])->name('kartu_siswa');
            Route::post('kartu-siswa-bulk', [KartuKelasController::class, 'kartuTerpilih'])->name('kartu_siswa_bulk');
        });

        Route::middleware('permission:bebas_perpus.terbitkan')->prefix('bebas-perpus')->name('bebas_perpus.')->group(function () {
            Route::get('/', [ClearanceController::class, 'index'])->name('index');
            Route::get('/siswa/{siswa}/cetak', [ClearanceController::class, 'cetakSiswa'])->name('cetak');
            Route::get('/kelas/pdf', [ClearanceController::class, 'cetakKelasPdf'])->name('kelas_pdf');
            Route::get('/kelas/zip', [ClearanceController::class, 'downloadKelasZip'])->name('kelas_zip');
        });
        
        //Sirkulasi & Denda (terpadu dengan SirkulasiService & StockLedgerService)
        Route::middleware('permission:sirkulasi_paket.kelola')->prefix('sirkulasi-paket')->name('sirkulasi_paket.')->group(function () {
            Route::get('/', [SirkulasiPaketController::class, 'index'])->name('index');
            Route::get('/export', [SirkulasiPaketController::class, 'export'])->name('export');
            Route::post('/pinjam', [SirkulasiPaketController::class, 'pinjam'])->name('pinjam');
            Route::post('/kembali', [SirkulasiPaketController::class, 'kembali'])->name('kembali');
            Route::get('/siswa/{siswa}', [SirkulasiPaketController::class, 'pinjamanSiswa'])->name('siswa');
        });

        Route::middleware('permission:sirkulasi_bacaan.kelola|sirkulasi_paket.kelola')->group(function () {
            Route::get('/peminjaman', [PeminjamanController::class, 'index'])->name('peminjaman');
            Route::post('/simpan_peminjaman', [PeminjamanController::class, 'simpan_peminjaman'])->name('simpan_peminjaman');
            Route::post('/edit_peminjaman', [PeminjamanController::class, 'edit_peminjaman'])->name('edit_peminjaman');
            Route::post('/peminjaman/{peminjaman}/perpanjang', [PeminjamanController::class, 'perpanjang'])->name('peminjaman.perpanjang');
            Route::delete('/hapus_peminjaman/{id}', [PeminjamanController::class, 'hapus_peminjaman'])->name('hapus_peminjaman');
        Route::post('/peminjaman/bulk-hapus', [PeminjamanController::class, 'bulkHapus'])->name('peminjaman.bulk_hapus');
            Route::get('/cariSiswa', [PeminjamanController::class, 'cariSiswa'])->name('cariSiswa');
            Route::post('/export', [PeminjamanController::class, 'export_pinjaman'])->name('export');
            Route::get('/get-buku/{kode}', [PeminjamanController::class, 'show'])->name('get-buku');
            Route::get('/get-siswa/{nisn}', [PeminjamanController::class, 'show_siswa'])->name('get-siswa');
            Route::get('/tambah_peminjaman', [PeminjamanController::class, 'coba'])->name('coba');
            Route::get('/siswa/search', [PeminjamanController::class, 'search'])->name('siswa.search');

            //Pengembalian
            Route::get('/pengembalian', [PengembalianController::class, 'index'])->name('pengembalian');
            Route::get('/cariBarcode/{barcode}', [PengembalianController::class, 'cariBarcode'])->name('cariBarcode');
            Route::post('/simpan_pengembalian', [PengembalianController::class, 'simpan_pengembalian'])->name('simpan_pengembalian');
            Route::get('/get-buku-kembali/{kode}', [PengembalianController::class, 'show'])->name('get-buku-kembali');
            Route::get('/get-siswa-by-buku/{kodeBuku}', [PengembalianController::class, 'show_siswa_by_buku'])->name('get-siswa-by-buku');
        });

        //Buku Tamu
        Route::middleware('permission:buku_tamu.lihat|buku_tamu.kelola')
            ->prefix('buku-tamu')
            ->name('buku-tamu.')
            ->controller(BukuTamuController::class)
            ->group(function () {
                Route::get('/', 'kiosk')->name('kiosk');
                Route::post('/scan', 'scan')->name('scan');
                Route::get('/log', 'log')->name('log');
                Route::get('/export', 'export')->name('export');
                Route::post('/', 'store')->name('store');
                Route::put('/{bukuTamu}', 'update')->name('update');
                Route::patch('/{bukuTamu}/keluar', 'keluar')->name('keluar');
                Route::post('/bulk-destroy', 'bulkDestroy')->name('bulk_destroy');
                Route::delete('/{bukuTamu}', 'destroy')->name('destroy');
            });

        //Denda
        Route::middleware('permission:sirkulasi_bacaan.kelola|sirkulasi_paket.kelola')->group(function () {
            Route::get('/denda', [DendaController::class, 'index'])->name('denda.index');
            Route::post('/denda/{denda}/bayar', [DendaController::class, 'bayar'])->name('denda.bayar');
            Route::post('/denda/{denda}/dispensasi', [DendaController::class, 'dispensasi'])->name('denda.dispensasi');
        });
        //Denda Pengaturan (hanya jika petugas diberi izin pengaturan.kelola)
        Route::middleware('permission:pengaturan.kelola')->group(function () {
            Route::get('/denda-pengaturan', [PengaturanDendaController::class, 'index'])->name('denda.pengaturan');
            Route::put('/denda-pengaturan', [PengaturanDendaController::class, 'update'])->name('denda.pengaturan.update');
            Route::post('/denda-pengaturan/libur', [PengaturanDendaController::class, 'tambahLibur'])->name('denda.libur.store');
            Route::delete('/denda-pengaturan/libur/{hariLibur}', [PengaturanDendaController::class, 'hapusLibur'])->name('denda.libur.destroy');
        });

        //Laporan
        Route::middleware('permission:laporan.lihat')->group(function () {
            Route::get('laporan-bulanan', [LaporanBulananController::class, 'index'])->name('laporan.index');
            Route::get('laporan-bulanan/pdf', [LaporanBulananController::class, 'pdf'])->middleware('permission:laporan.ekspor')->name('laporan.pdf');
            Route::get('laporan-bulanan/csv', [LaporanBulananController::class, 'csv'])->middleware('permission:laporan.ekspor')->name('laporan.csv');
        });

        //Keanggotaan
        Route::middleware('permission:anggota.kelola')->group(function () {
            Route::get('keanggotaan', [KeanggotaanController::class, 'index'])->name('keanggotaan.index');
            Route::get('keanggotaan/kenaikan-kelas', [KeanggotaanController::class, 'kenaikan'])->name('keanggotaan.kenaikan');
            Route::post('keanggotaan/kenaikan-kelas/naik', [KeanggotaanController::class, 'naik'])->name('keanggotaan.naik');
            Route::post('keanggotaan/kenaikan-kelas/lulus', [KeanggotaanController::class, 'lulus'])->name('keanggotaan.lulus');
            Route::post('keanggotaan/{siswa}/status', [KeanggotaanController::class, 'ubahStatus'])->name('keanggotaan.status');
            Route::post('keanggotaan/{siswa}/kelas', [KeanggotaanController::class, 'ubahKelas'])->name('keanggotaan.kelas');
            Route::get('keanggotaan/{siswa}/bebas-pustaka', [KeanggotaanController::class, 'bebasPustaka'])->name('keanggotaan.bebas_pustaka');
        });
    });

    Route::middleware(['role:3', 'permission:laporan.lihat'])->prefix('auditor')->name('auditor.')->group(function () {
        Route::get('/laporan-bulanan', [LaporanBulananController::class, 'index'])->name('laporan.index');
        Route::get('/laporan-bulanan/pdf', [LaporanBulananController::class, 'pdf'])->middleware('permission:laporan.ekspor')->name('laporan.pdf');
        Route::get('/laporan-bulanan/csv', [LaporanBulananController::class, 'csv'])->middleware('permission:laporan.ekspor')->name('laporan.csv');
    });

});

Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
