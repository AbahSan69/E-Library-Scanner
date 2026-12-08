# Laporan Audit Fase 0 — Sistem E-Library SMAN 1 Citeureup

> **Status:** Read-Only Audit Selesai (Belum ada kode aplikasi yang diubah).  
> **Lokasi target di repositori (saat eksekusi disetujui):** `docs/audit/00-audit-report.md`

---

## 2.1 Inventaris Sistem Saat Ini

### A. Lingkungan & Stack
| Komponen | Kondisi Aktual | Catatan Audit |
|---|---|---|
| Framework | Laravel `^8.75` | Sesuai spesifikasi PRD (dipertahankan, tidak di-upgrade). |
| PHP | CLI terpasang `8.2.12` (`composer.json`: `^7.3\|^8.0`) | Beberapa file (`BukuTamu.php`, migrasi `2026_11_25_*`, `FakturPembelianController`) sudah memakai fitur PHP 8.0 (`match`, constructor property promotion, anonymous migration). Gunakan **class constant** (bukan `enum` PHP 8.1) agar tetap aman lintas PHP 8.0+. |
| Timezone & Locale | `'timezone' => 'UTC'`, `'locale' => 'en'` di `config/app.php` | **Tidak konsisten** dengan `Console\Kernel` (`Asia/Jakarta`). Menyebabkan potensi pergeseran tanggal 7 jam (00:00–07:00 WIB) pada `today()`/`now()` di buku tamu, peminjaman, dan denda. |
| UI Template | OneUI Bootstrap 5 (`page-header-dark main-content-boxed`) | Menggunakan **top horizontal navigation** (`navbar.blade.php`), bukan sidebar vertikal (`sidebar.blade.php` berisi template LMS mati yang tidak di-*include*). |

### B. Package Terpasang (`composer.json`)
| Package | Versi | Fungsi Saat Ini & Kecukupan untuk Upgrade |
|---|---|---|
| `laravel/framework` | `^8.75` | Core framework, Gate/Policy, RateLimiter, Queue, Storage. |
| `maatwebsite/excel` | `^3.1` | Import/Export `.xlsx`, `.xls`, `.csv` (mendukung `WithChunkReading`, `FromQuery`). |
| `barryvdh/laravel-dompdf` | `^2.2` | Cetak PDF (surat bebas pustaka, laporan bulanan, lembar A4 kartu & label barcode). |
| `milon/barcode` | `^12.0` | Generator barcode 1D (`C128`, `EAN13`) PNG/SVG. |
| `simplesoftwareio/simple-qrcode` | `^4.2` | Generator QR Code SVG. |
| `maennchen/zipstream-php` | `^3.1` | **Sudah terpasang namun belum dipakai!** Sangat ideal untuk streaming ZIP kartu per kelas & paket arsip bukti tanpa memblokir memori/disk. |
| `intervention/image` | `2.7` | Manipulasi gambar berbasis GD (`KartuPerpustakaanRenderer` juga memakai ekstensi GD native). |
| `realrashid/sweet-alert` | `^7.3` | Flash notifikasi toast/modal SweetAlert2. |
| `laravel/sanctum` | `^2.11` | Terpasang default (belum dipakai). |

> [!TIP]
> **Keputusan Dependency:** Tidak diperlukan penambahan package Composer baru. Seluruh kebutuhan PRD (Excel, PDF, Code128 Barcode, Streaming ZIP, Image Rendering, RBAC Gate/Policy, Backup/Archive) sudah tercukupi oleh package yang terpasang.

---

### C. Inventaris Route (`routes/web.php` & `routes/api.php`)

> [!WARNING]
> Menjalankan `php artisan route:list` tanpa koneksi MySQL aktif gagal dengan `QueryException [2002]` karena `LaporanBulananService::__construct()` menjalankan query `Schema::hasColumn('buku', ...)` saat *controller* di-*resolve* oleh container.

#### 1. Route Publik & Global
| Method | URI | Nama Route | Controller | Middleware | Publik? |
|---|---|---|---|---|---|
| `GET` | `/` | `halaman_login` | `AuthController@index` | `web` | Ya |
| `POST` | `/` | `login` | `AuthController@login` | `web` (tanpa `throttle`!) | Ya |
| `POST` | `/logout` | `logout` | `AuthController@logout` | `web` | Semi (form POST) |
| `GET` | `/dashboard` | `dashboard` | `GlobalDashboardController@dashboard` | `web, auth` | Tidak |
| `GET` | `/api/user` | — | Closure | `api, auth:sanctum` | Tidak |

#### 2. Grup Admin (`/admin/*`, Middleware: `web, auth, role:1`, Prefix Nama: `admin.`)
- **Dashboard:** `GET /admin/dashboard` (`admin.dashboard`)
- **Katalog Buku & Label:** `GET /admin/buku` (`buku`), `POST /admin/simpan_buku` (`simpan_buku`), `POST /admin/edit_buku` (`edit_buku`), `GET /admin/hapus_buku/{id}` (`hapus_buku`), `POST /admin/buku/sesuaikan-stok` (`sesuaikan_stok`), `GET /admin/cetak/{id}` (`cetak`), `GET /admin/cetakPdf/{id}` (`cetakPdf`), `POST /admin/import` (`import`), `GET /admin/format_buku` (`format_buku`), `GET /admin/buku/export` (`buku.export`), `GET /admin/downloadBarcode/{no_barcode}` (`downloadBarcode`), `POST /admin/admin/download-barcode` (`downloadBulkBarcode` — *perhatikan prefix ganda `/admin/admin/`*), `GET /admin/downloadBarcodeSatuan/{id}` (`downloadBarcodeSatuan`).
- **Faktur Pengadaan:** `GET /admin/buku/lookup` (`buku.lookup`), `POST /admin/faktur/simpan` (`faktur.simpan`), `DELETE /admin/faktur/{faktur}` (`faktur.hapus`), `GET /admin/faktur/template` (`faktur.template`), `GET /admin/faktur/export` (`faktur.export`), `POST /admin/faktur/import` (`faktur.import`).
- **Siswa & Kartu:** `GET /admin/siswa` (`siswa`), `POST /admin/simpan_siswa` (`simpan_siswa`), `POST /admin/import_siswa` (`import_siswa`), `POST /admin/edit_siswa` (`edit_siswa`), `GET /admin/hapus_siswa/{id}` (`hapus_siswa`), `GET /admin/download_format_siswa` (`download_format_siswa`), `GET /admin/qr-siswa/{id}` (`qr`), `POST /admin/qr-siswa-bulk` (`qr_bulk`), `GET /admin/barcode-siswa-zip` (`zip_kartu`), `GET /admin/barcode-siswa/{id}` (`barcode`), `POST /admin/barcode-siswa-bulk` (`barcode_bulk`), `GET /admin/kartu-kelas` (`kartu_kelas`), `GET /admin/kartu-kelas/zip` (`kartu_kelas.zip`), `GET /admin/kartu-kelas/zip-bebas-pustaka` (`kartu_kelas.zip_bp`), `GET /admin/kartu-siswa/{siswa}` (`kartu_siswa`), `POST /admin/kartu-siswa-bulk` (`kartu_siswa_bulk`).
- **Keanggotaan & Bebas Pustaka:** `GET /admin/keanggotaan` (`keanggotaan.index`), `GET /admin/keanggotaan/kenaikan-kelas` (`keanggotaan.kenaikan`), `POST /admin/keanggotaan/kenaikan-kelas/naik` (`keanggotaan.naik`), `POST /admin/keanggotaan/kenaikan-kelas/lulus` (`keanggotaan.lulus`), `POST /admin/keanggotaan/{siswa}/status` (`keanggotaan.status`), `POST /admin/keanggotaan/{siswa}/kelas` (`keanggotaan.kelas`), `GET /admin/keanggotaan/{siswa}/bebas-pustaka` (`keanggotaan.bebas_pustaka`).
- **Sirkulasi, Peminjaman, Pengembalian & Denda:** `GET /admin/sirkulasi` (`sirkulasi`), `GET /admin/peminjaman` (`peminjaman`), `GET /admin/coba` (`coba`), `GET /admin/pengembalian` (`pengembalian`), `GET /admin/denda` (`denda`), `POST /admin/simpan_peminjaman` (`simpan_peminjaman`), `POST /admin/edit_peminjaman` (`edit_peminjaman`), `GET /admin/hapus_peminjaman/{id}` (`hapus_peminjaman`), `GET /admin/cariSiswa` (`cariSiswa`), `GET /admin/siswa/search` (`siswa.search`), `POST /admin/export` (`export`), `GET /admin/get-buku/{kode}` (`get-buku`), `GET /admin/get-siswa/{nisn}` (`get-siswa`), `GET /admin/cariBarcode/{barcode}` (`cariBarcode`), `POST /admin/simpan_pengembalian` (`simpan_pengembalian`), `GET /admin/get-buku-kembali/{kode}` (`get-buku-kembali`), `GET /admin/get-siswa-by-buku/{kodeBuku}` (`get-siswa-by-buku`), `POST /admin/denda/{denda}/bayar` (`denda.bayar`), `POST /admin/denda/{denda}/dispensasi` (`denda.dispensasi`), `GET /admin/denda-pengaturan` (`denda.pengaturan`), `PUT /admin/denda-pengaturan` (`denda.pengaturan.update`), `POST /admin/denda-pengaturan/libur` (`denda.libur.store`), `DELETE /admin/denda-pengaturan/libur/{hariLibur}` (`denda.libur.destroy`).
- **Laporan:** `GET /admin/laporan-bulanan` (`laporan.index`), `GET /admin/laporan-bulanan/pdf` (`laporan.pdf`), `GET /admin/laporan-bulanan/csv` (`laporan.csv`).
- **Akun:** `GET /admin/akun` (`akun`), `POST /admin/simpan_akun` (`simpan_akun`), `POST /admin/edit_akun` (`edit_akun`), `GET /admin/hapus_akun/{id}` (`hapus_akun`).
- **Buku Tamu:** `GET /admin/buku-tamu` (`buku-tamu.kiosk`), `POST /admin/buku-tamu/scan` (`buku-tamu.scan`), `GET /admin/buku-tamu/log` (`buku-tamu.log`), `GET /admin/buku-tamu/export` (`buku-tamu.export`), `POST /admin/buku-tamu` (`buku-tamu.store`), `PUT /admin/buku-tamu/{bukuTamu}` (`buku-tamu.update`), `PATCH /admin/buku-tamu/{bukuTamu}/keluar` (`buku-tamu.keluar`), `DELETE /admin/buku-tamu/{bukuTamu}` (`buku-tamu.destroy`).

#### 3. Grup Petugas (`/petugas/*`, Middleware: `web, auth, role:2`, Prefix Nama: `petugas.`)
Mendiduplikasi subset route lama (`dashboard`, `buku`, `siswa`, `peminjaman`, `pengembalian`, `denda`, `denda-pengaturan`, `laporan-bulanan`, `keanggotaan`), namun **kehilangan** route `faktur.*`, `buku.export`, `sesuaikan_stok`, `kartu_kelas*`, `sirkulasi` gabungan, dan seluruh `buku-tamu.*` — sementara justru **memiliki** akses ubah `denda-pengaturan` dan `hapus_buku`/`hapus_peminjaman`.

---

### D. Inventaris Komponen Aplikasi
- **Controllers (26):** 16 di `App\Http\Controllers\` (`AuthController`, `GlobalDashboardController`, `DashboardController`, `BukuController`, `FakturPembelianController`, `SiswaController`, `KeanggotaanController`, `KartuKelasController`, `SirkulasiController`, `PeminjamanController`, `PengembalianController`, `DendaController`, `PengaturanDendaController`, `LaporanBulananController`, `AkunController`, `BukuTamuController`), 1 kosong `Admin\BukuTamuController`, dan 9 duplikat di `Petugas\*`.
- **Models (14) & Concerns (2):** `Role`, `User`, `Siswa` (+ `StatusAnggota`), `KategoriBuku`, `Buku`, `FakturPembelian`, `FakturPembelianDetail`, `StokPenyesuaian`, `Peminjaman` (+ `BlokirAnggotaNonaktif`), `DetailPeminjaman`, `Denda`, `SystemSetting`, `HariLibur`, `BukuTamu` (catatan: tabel `siswa_status_log` diakses via `DB::table` tanpa Model).
- **Services (5):** `FineCalculator`, `KartuPerpustakaanRenderer`, `KeanggotaanService`, `LaporanBulananService`, `PengadaanBukuService`.
- **Imports (3) & Exports (7):** `BukuImport`, `FakturPembelianImport`, `SiswaImport`; `BukuFormatExport`, `BukuKatalogExport`, `BukuTamuExport`, `FakturFormatExport`, `FakturPembelianExport`, `PinjamanExport`, `SiswaFormatExport`.
- **FormRequests / Policies / Gates / Jobs:** **0 (Belum ada satu pun).**
- **Console Commands (1):** `UpdateDenda` (`denda:update`, terjadwal harian `00:01` `Asia/Jakarta`).
- **Helpers (1):** `app/Helpers/BarcodeHelper.php` (`generateEAN13`, `generateStudentEAN13`).
- **Views (61):** `auth/index.blade.php`, 33 view di `admin/*`, 26 view di `petugas/*` (termasuk `petugas/buku/bulk_barcode.php` yang salah ekstensi), dan `vendor/sweetalert/alert.blade.php`.
- **Tests (2):** Hanya `Tests\Feature\ExampleTest` dan `Tests\Unit\ExampleTest` bawaan Laravel.

---

### E. Skema Database Aktual & Diagram Relasi (ERD)

```mermaid
erDiagram
    roles ||--o{ users : "role_id"
    siswa ||--o{ peminjaman : "siswa_id"
    siswa ||--o{ denda : "siswa_id"
    siswa ||--o{ buku_tamu : "siswa_id"
    siswa ||--o{ siswa_status_log : "siswa_id (no FK)"
    kategori_buku ||--o{ buku : "kategori_id"
    buku ||--o{ detail_peminjaman : "buku_id"
    buku ||--o{ faktur_pembelian_detail : "buku_id (no FK)"
    buku ||--o{ stok_penyesuaian : "buku_id (no FK)"
    faktur_pembelian ||--o{ faktur_pembelian_detail : "faktur_id"
    peminjaman ||--o{ detail_peminjaman : "id_peminjaman"
    detail_peminjaman ||--o{ denda : "detail_peminjaman_id"
    users ||--o{ denda : "diterima_oleh / dispensasi_oleh"

    siswa {
        bigint id PK
        varchar_12 nisn "NO UNIQUE INDEX!"
        varchar_100 nama
        varchar_100 kelas
        enum jenis_kelamin "L, P"
        enum status "active, graduated, transferred, inactive"
        smallint tahun_lulus
    }
    buku {
        bigint id PK
        varchar_100 no_barcode "NO UNIQUE INDEX!"
        varchar_30 kode_buku UK
        varchar_100 isbn
        varchar_100 judul
        bigint kategori_id FK
        int stok "Direct mutable integer"
        enum status "Tersedia, Dipinjam"
    }
    faktur_pembelian {
        bigint id PK
        varchar_100 no_faktur UK
        date tanggal
        varchar_150 supplier
        varchar_50 sumber_dana
        bigint_unsigned total
    }
    faktur_pembelian_detail {
        bigint id PK
        bigint faktur_id FK
        bigint buku_id "Indexed, no FK"
        uint qty
        bigint_unsigned harga
        bigint_unsigned subtotal
    }
    peminjaman {
        bigint id PK
        bigint siswa_id FK
        date tanggal_pinjam
        date tanggal_kembali
        varchar_100 status
    }
    detail_peminjaman {
        bigint id PK
        bigint id_peminjaman FK
        bigint buku_id FK
        int qty
        enum status "Dipinjam, Kembali"
        timestamp tanggal_kembali
    }
    denda {
        bigint id PK
        bigint detail_peminjaman_id FK
        bigint siswa_id FK
        boolean is_final
        decimal_12_2 total_denda
        varchar_20 status "unpaid, paid, waived"
    }
    buku_tamu {
        bigint id PK
        bigint siswa_id FK "NOT NULL"
        date tanggal
        time jam_masuk
        time jam_keluar
        varchar_50 keperluan
    }
```

**Ketidaksinkronan Skema yang Terdeteksi:**
1. `Buku::$fillable` memiliki kolom `'type'`, tetapi **tidak ada migrasi** yang menambahkan `type` ke tabel `buku`.
2. `BukuTamu::$fillable` dan `BukuTamuController` menulis kolom `'metode'`, tetapi **tidak ada migrasi** yang menambahkan `metode` ke tabel `buku_tamu` (`create_buku_tamu_table` hanya membuat `siswa_id`, `tanggal`, `jam_masuk`, `jam_keluar`, `keperluan`).
3. File migrasi `2026_10_23_171650_create_system_settings_table.php.php` memiliki ekstensi ganda `.php.php`.
4. `siswa.nisn` dan `buku.no_barcode` **belum memiliki index maupun unique constraint** di level database.

---

## 2.2 Pemetaan Terhadap 10 Menu Tujuan + Tombol Kiosk

| # | Menu Tujuan (Urutan Wajib PRD) | Status Saat Ini | File Terkait Existing | Analisis Gap Utama |
|---|---|---|---|---|
| 1 | **Dashboard** | Ada tapi perlu perbaikan | `DashboardController`, `admin/dashboard/index.blade.php` | Baru menampilkan 4 angka dasar & top 10 tanpa cache dan tanpa filter periode/tahun ajaran. Belum menampilkan kunjungan hari ini, pinjaman bacaan vs paket aktif, tunggakan paket, denda belum lunas, stok menipis/selisih audit, dan pintasan cepat. |
| 2 | **Keanggotaan Siswa** | Ada tapi perlu perbaikan | `SiswaController`, `KeanggotaanController`, `KartuKelasController`, `KartuPerpustakaanRenderer`, `SiswaImport` | Tampilan terpecah di 3 halaman (`siswa`, `keanggotaan`, `kartu_kelas`); belum ada kolom `nis` terpisah & `barcode` unik di DB; tombol *Download Excel Siswa* 404; `SiswaImport` bukan `upsert` & menelan error baris; kartu belum memuat tahun ajaran/foto & belum ada cetak lembar A4 kartu. |
| 3 | **Kartu Bebas Perpus** | Ada tapi perlu perbaikan | `KeanggotaanController@bebasPustaka`, `KartuKelasController@zipBebasPustaka`, `KeanggotaanService` | Saat ini tersembunyi di dalam Keanggotaan/Kartu Kelas (bukan menu mandiri #3); belum memeriksa **pinjaman Buku Paket**; belum memakai tabel riwayat khusus (`clearance_certificates`) dengan snapshot kewajiban & template dari Pengaturan Perpus; belum mendukung PDF gabungan multi-halaman per kelas. |
| 4 | **Buku Paket & Faktur** | Ada tapi perlu perbaikan besar | `BukuController`, `FakturPembelianController`, `PengadaanBukuService`, `FakturPembelianImport` | Koleksi paket & bacaan masih tercampur; belum ada model eksemplar (`book_copies`); faktur belum punya status `draft`/`terkonfirmasi`/`dibatalkan` maupun upload dokumen PDF/gambar; import faktur menolak judul baru & tanpa pratinjau; hapus faktur bersifat destruktif (bukan transaksi pembalik); belum ada Tab 3 (Ledger Mutasi Otomatis) & Tab 4 (Audit & Rekonsiliasi Stok). |
| 5 | **Sirkulasi Buku Paket** | **Belum ada** | — | Belum tersedia sama sekali (peminjaman 1 tahun ajaran dari Pengaturan, scan eksemplar dari faktur pengadaan, pengembalian via cari siswa + centang sebagian/sekaligus, perpanjangan/tunggakan/penyelesaian hilang-rusak-diganti tanpa denda, ekspor Excel). |
| 6 | **Sirkulasi Buku Bacaan** | Ada tapi perlu perbaikan | `SirkulasiController`, `PeminjamanController`, `PengembalianController`, `DendaController`, `FineCalculator` | Pinjam/kembali masih mengubah angka `stok` langsung (bukan memindahkan status eksemplar), rentan *race condition* & stok negatif, durasi 3 hari & batas maks 3 buku belum ditegakkan di server, belum ada batas maksimum denda, dan **Tab Katalog Bacaan** belum digabung ke halaman ini. |
| 7 | **Buku Tamu (Presensi)** | Ada tapi perlu perbaikan besar | `BukuTamuController`, `admin/buku-tamu/log.blade.php` | Baru tersedia untuk `role:1` (Petugas tidak bisa akses); filter `keperluan` lupa diteruskan di controller; belum ada rekap harian/mingguan/bulanan/kelas + grafik; input manual belum mewajibkan alasan & log audit; belum mendukung pengunjung **non-anggota & rombongan**. |
| 8 | **Laporan Terpadu** | Ada tapi perlu perbaikan + fitur baru | `LaporanBulananController`, `LaporanBulananService` | Baru mencakup sirkulasi & denda bulanan (ekspor PDF & CSV, belum `.xlsx`). Belum mencakup laporan kunjungan, sirkulasi paket & tunggakan, nilai pengadaan, mutasi stok, hasil audit stok, kartu bebas pustaka, keanggotaan, dan **Arsip Bukti Inspeksi/Akreditasi (ZIP)** dengan storage privat. |
| 9 | **Manajemen Pengguna** | Ada tapi perlu perbaikan besar | `AkunController`, `CheckRole`, `User`, `Role` | Hanya CRUD akun sederhana dengan `role:1`/`role:2`. Belum ada **15 izin granular** via Policy/Gate, belum ada **Log Aktivitas** (`activity_logs`), akun masih dihapus permanen (bukan nonaktif), belum ada paksa ganti sandi default & kebijakan sandi. |
| 10 | **Pengaturan Perpus** | Ada sebagian kecil (hanya denda) | `PengaturanDendaController`, `SystemSetting`, `HariLibur`, `config/laporan.php` | Baru mengatur tarif denda & hari libur (dan profil sekolah masih hardcode di file `config/laporan.php`). Belum ada kelola Profil + upload logo/stempel, aturan durasi/batas pinjam/anti-scan-ganda/tujuan kunjungan/identitas kiosk, **Tahun Ajaran**, **Template Cetak**, **Cadangan (Backup DB + dokumen)**, serta service ber-cache terpusat. |
| Kiosk | **Tombol Buka Kiosk (Nav) & Layar Kiosk Tamu (Header)** | Ada tapi perlu perbaikan keamanan kritis | `BukuTamuController@kiosk`, `admin/buku-tamu/index.blade.php` | Belum ada tombol khusus di navbar & header; layar kiosk masih me-render navbar Admin penuh dan berjalan di dalam sesi login Admin (`role:1`); belum menolak siswa nonaktif/lulus; anti-scan-ganda belum berbasis interval konfigurasi (default 30 menit); belum dilindungi PIN/token sesi khusus kiosk & `throttle`. |

---

## 2.3 Temuan Kualitas Kode & Keamanan

### Tingkat KRITIS
1. **[KRITIS] Pelanggaran Rumus Kontrol Stok & Race Condition pada Sirkulasi**  
   - **Lokasi:** [PeminjamanController.php](file:///e:/Project/e-library/app/Http/Controllers/PeminjamanController.php#L116-L148), [PengembalianController.php](file:///e:/Project/e-library/app/Http/Controllers/PengembalianController.php#L108-L119)  
   - **Masalah:** Peminjaman dan pengembalian melakukan `$buku->decrement('stok', $qty)` dan `$buku->increment('stok', $qty)` secara langsung tanpa `lockForUpdate()`. Pengecekan stok hanya `if ($buku->stok < 1)` (bukan `< $qty`), sehingga meminjam `qty = 2` saat `stok = 1` menghasilkan `stok = -1`. Selain itu, pinjam/kembali seharusnya hanya memindahkan status eksemplar (`tersedia` ⇄ `dipinjam`) tanpa mengubah `stok_tercatat`.
2. **[KRITIS] Kehilangan Stok Permanen pada `hapus_peminjaman`**  
   - **Lokasi:** [PeminjamanController.php](file:///e:/Project/e-library/app/Http/Controllers/PeminjamanController.php#L199-L222)  
   - **Masalah:** Mengakses `$peminjaman->buku_id` yang tidak ada di tabel `peminjaman` (selalu `null`), menjalankan `Buku::where('id', null)->update(...)` (0 baris terpengaruh), lalu menghapus `peminjaman` beserta `detail_peminjaman` (`cascadeOnDelete`) melalui route `GET` tanpa mengembalikan stok yang sedang dipinjam.
3. **[KRITIS] Penghapusan Faktur Destruktif Tanpa Jejak & Tanpa Cek Eksemplar Dipinjam**  
   - **Lokasi:** [PengadaanBukuService.php](file:///e:/Project/e-library/app/Services/PengadaanBukuService.php#L84-L94), [FakturPembelianController.php](file:///e:/Project/e-library/app/Http/Controllers/FakturPembelianController.php#L74-L81)  
   - **Masalah:** `hapusFaktur()` langsung menghapus baris `faktur_pembelian` dari DB dan memotong stok dengan `GREATEST(stok - qty, 0)`, meskipun eksemplar dari faktur tersebut sedang dipinjam siswa, tanpa alasan dan tanpa transaksi pembalik di ledger.
4. **[KRITIS] Layar Kiosk Buku Tamu Berjalan di Dalam Sesi Login Admin Penuh**  
   - **Lokasi:** [web.php](file:///e:/Project/e-library/routes/web.php#L139-L151), [index.blade.php](file:///e:/Project/e-library/resources/views/admin/buku-tamu/index.blade.php#L5-L19)  
   - **Masalah:** Route kiosk berada di bawah middleware `auth` + `role:1` dan me-render header + navbar Admin lengkap. Menempatkan layar ini di meja tamu publik sama dengan memberikan akses **Super Admin** penuh kepada pengunjung.
5. **[KRITIS] Runtime Error 500 pada Pengembalian Buku**  
   - **Lokasi:** [PengembalianController.php](file:///e:/Project/e-library/app/Http/Controllers/PengembalianController.php#L22-L30) dan [L114-L118](file:///e:/Project/e-library/app/Http/Controllers/PengembalianController.php#L114-L118)  
   - **Masalah:** `cariBarcode()` memanggil `Peminjaman::with(['siswa','buku'])` padahal relasi `buku` tidak ada di model `Peminjaman`. Selain itu, saat stok mencapai 0 setelah pengembalian parsial, kode menjalankan `$buku->update(['status' => 'Tidak tersedia'])` yang gagal di MySQL karena `buku.status` bertipe `ENUM('Tersedia','Dipinjam')`.
6. **[KRITIS] Kegagalan Silent pada Import Excel Siswa & Buku**  
   - **Lokasi:** [SiswaImport.php](file:///e:/Project/e-library/app/Imports/SiswaImport.php#L19-L120), [BukuImport.php](file:///e:/Project/e-library/app/Imports/BukuImport.php#L18-L62)  
   - **Masalah:** Keduanya mengimplementasikan `SkipsOnFailure` dengan method `onFailure()` kosong, sehingga baris yang gagal validasi dibuang diam-diam sementara controller menampilkan *"Import berhasil!"*. Selain itu, `SiswaImport::prepareForValidation()` hanya mengenali tanggal lahir berformat `"08 JUNI 2010"` dan mengubah format `2008-05-20` (dari template-nya sendiri) maupun serial tanggal Excel menjadi `null`.

---

### Tingkat TINGGI
7. **[TINGGI] Ketidaksinkronan Skema Migrasi vs Model & Ketiadaan Unique Index**  
   - **Lokasi:** `Buku.php` (`type`), `BukuTamu.php` (`metode`), `create_siswa_table.php` (`nisn`), `create_buku_table.php` (`no_barcode`).  
   - **Masalah:** Fresh migration (`migrate:fresh`) pada environment baru/testing akan gagal saat menyimpan `BukuTamu` karena kolom `metode` tidak ada di migrasi. Kolom `siswa.nisn` tidak memiliki unique index dan `SiswaController@edit_siswa` tidak memvalidasi `unique:siswa,nisn`.
8. **[TINGGI] Aksi Destruktif Menggunakan HTTP `GET` (Rentan CSRF)**  
   - **Lokasi:** [web.php](file:///e:/Project/e-library/routes/web.php#L42) (`hapus_buku`, `hapus_siswa`, `hapus_peminjaman`, `hapus_akun` di grup Admin & Petugas).  
   - **Masalah:** Penghapusan data dapat terpicu oleh tag `<img>` atau prefetch browser tanpa proteksi token CSRF.
9. **[TINGGI] Otorisasi Tidak Granular & Kebocoran Hak Akses Petugas**  
   - **Lokasi:** [web.php](file:///e:/Project/e-library/routes/web.php#L211-L214), [CheckRole.php](file:///e:/Project/e-library/app/Http/Middleware/CheckRole.php)  
   - **Masalah:** Petugas (`role:2`) dapat mengubah tarif denda & menghapus hari libur (`petugas.denda.pengaturan*`) serta menghapus buku/peminjaman, yang bertentangan dengan aturan PRD Bagian 1 & 4.9. Selain itu, `CheckRole` tidak mengecek apakah `Auth::user()->status === 'active'`, sehingga akun yang dinonaktifkan tetap bisa beraktivitas selama sesinya belum kedaluwarsa.
10. **[TINGGI] Kelemahan Autentikasi Login**  
    - **Lokasi:** [AuthController.php](file:///e:/Project/e-library/app/Http/Controllers/AuthController.php#L19-L53)  
    - **Masalah:** Endpoint `POST /` tidak diproteksi `throttle` (rentan brute-force), menggunakan `Auth::loginUsingId()` tanpa `$request->session()->regenerate()`, dan aturan `'g-recaptcha-response'` salah diletakkan di argumen pesan kustom validator.
11. **[TINGGI] Query Database di Constructor Service**  
    - **Lokasi:** [LaporanBulananService.php](file:///e:/Project/e-library/app/Services/LaporanBulananService.php#L57-L68), [KeanggotaanService.php](file:///e:/Project/e-library/app/Services/KeanggotaanService.php#L41-L50)  
    - **Masalah:** Memanggil `Schema::hasColumn()` di `__construct()`, yang mengeksekusi query `information_schema` setiap kali controller diinstansiasi (termasuk oleh `php artisan route:list`).
12. **[TINGGI] Risiko Stored/Reflected XSS pada Pesan Toast HTML**  
    - **Lokasi:** [PengembalianController.php](file:///e:/Project/e-library/app/Http/Controllers/PengembalianController.php#L103-L163), [alert.blade.php](file:///e:/Project/e-library/resources/views/vendor/sweetalert/alert.blade.php#L40)  
    - **Masalah:** `$buku->judul` digabungkan mentah dengan tag `<br>` dan `<b>` ke dalam flash session `toast_warning` yang kemudian di-output tanpa escape melalui `{!! Session::pull('alert.config') !!}`.

---

### Tingkat SEDANG
13. **[SEDANG] Duplikasi Arsitektur Admin vs Petugas & Fat Controllers**  
    - 9 controller di `App\Http\Controllers\Petugas\*` dan puluhan view di `resources/views/petugas/*` menyalin kode lama `Admin`, menyebabkan divergensi fitur yang parah.
14. **[SEDANG] Mass Assignment & Zona Waktu**  
    - `SystemSetting` memakai `$guarded = []` dan memanggil DB berulang tanpa cache. `config/app.php` masih `'timezone' => 'UTC'`.
15. **[SEDANG] Bug View, Link Mati 404, dan Konflik File Sementara**  
    - Tombol *Download Excel (.xlsx)* di [siswa.blade.php](file:///e:/Project/e-library/resources/views/admin/siswa/siswa.blade.php#L82) mengarah ke `url('admin/export-siswa')` (404).  
    - File [bulk_barcode.php](file:///e:/Project/e-library/resources/views/petugas/buku/bulk_barcode.php) memakai sintaks Blade tetapi berekstensi `.php`.  
    - [akun.blade.php](file:///e:/Project/e-library/resources/views/admin/akun/akun.blade.php#L54-L85) merender `<div class="modal">` di dalam `<table>` dengan ID input duplikat.  
    - [SiswaController.php](file:///e:/Project/e-library/app/Http/Controllers/SiswaController.php#L338-L340) menghapus `glob($workDir . '/*.pdf')` global yang dapat merusak proses unduh pengguna lain secara bersamaan.
16. **[SEDANG] Performa Query, Unbounded Select, & Memory Spike ZIP**  
    - `PeminjamanController@index` memuat seluruh `Siswa::aktif()->get()` dan `Buku::where('status','tersedia')->get()` ke memori pada setiap buka halaman.  
    - `SiswaController@index` mematikan paginasi saat filter kelas dipilih (`->get()`).  
    - Banyak query di `LaporanBulananService` & `KeanggotaanService` memakai `whereRaw('DATE(kolom) ...')` yang membuat MySQL melakukan *full table scan* meskipun kolom terindeks.  
    - `KartuKelasController` merender ratusan PNG di memori dengan `@set_time_limit(0)` dan `@ini_set('memory_limit', '512M')`.

---

### Tingkat RENDAH
17. **[RENDAH] Penamaan File Migrasi Ganda**  
    - `2026_10_23_171650_create_system_settings_table.php.php` (biarkan nama file tetap agar tidak memutus tabel `migrations` pada DB existing).
18. **[RENDAH] Duplikasi Aset Frontend & Boilerplate Tidak Terpakai**  
    - `head.blade.php` + `main.blade.php` memuat jQuery 2x, SweetAlert2 2x, `<link rel="stylesheet" href="...simplemde.min.js">`, script Google Analytics demo OneUI (`G-9HQDQJJYW7`), serta `sidebar.blade.php` berisi menu LMS (*Dosen/Mahasiswa/Ujian*) yang tidak dipakai.
19. **[RENDAH] Cakupan Pengujian Otomatis Kosong**  
    - Hanya terdapat 2 `ExampleTest` bawaan tanpa factory domain (`SiswaFactory`, `BukuFactory`, dll.) dan tanpa pengujian integritas stok, sirkulasi, buku tamu, maupun matriks izin.

---

## 2.4 Ringkasan Strategi Perbaikan & Pertanyaan Keputusan

Detail teknis rancangan database, pembagian perubahan per komponen/fase (Fase 1 s.d. Fase 8), strategi *backfill* non-destruktif, serta **8 pertanyaan keputusan (Lampiran A)** disajikan secara lengkap pada dokumen **Implementation Plan** pendamping agar dapat direview dan disetujui sebelum memasuki Fase 1.
