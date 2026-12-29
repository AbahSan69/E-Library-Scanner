# Panduan & Alur Penggunaan Sistem E-Library SMAN 1 Citeureup

Panduan ini disusun langkah demi langkah agar calon pengguna (Admin / Petugas Perpustakaan) dapat langsung mencoba seluruh fitur secara urut tanpa bingung.

---

## 0. Persiapan Awal & Login
1. Buka aplikasi di browser, lalu login menggunakan akun **Admin** (`role_id = 1`) atau **Petugas** (`role_id = 2`).
2. Setelah login, Anda masuk ke **Dashboard** yang menampilkan ringkasan jumlah peminjaman hari ini, grafik peminjaman per periode, kelas teraktif, serta top 10 buku dan siswa.
3. **Tips Pertama Kali Pakai:** Pastikan **Tahun Ajaran Aktif** dan **Aturan Denda** sudah sesuai di menu **Pengaturan Perpustakaan** (sidebar bawah).

---

## 1. Alur Kelola Anggota Siswa & Kartu Perpustakaan
**Menu:** `Siswa & Keanggotaan` → `Keanggotaan Siswa`

1. **Tambah / Import Data Siswa:**
   - Klik **Tambah Siswa** untuk input satu per satu (NISN 10 digit, Nama, Kelas, Status).
   - Atau klik **Excel → Unduh Template**, isi data siswa, lalu **Import Excel**.
2. **Cetak Kartu Anggota:**
   - Masuk ke menu **Kartu Perpustakaan / Kartu Kelas** untuk mencetak kartu per siswa, per kelas (lembar A4), atau unduh ZIP. Kartu berisi barcode/QR berbasis NISN yang bisa langsung discan saat peminjaman & buku tamu.
3. **Kenaikan Kelas & Kelulusan (Akhir Tahun):**
   - Di menu **Keanggotaan**, gunakan fitur naik kelas massal atau arsipkan/luluskan siswa kelas XII. Siswa berstatus non-aktif/lulus otomatis diblokir dari peminjaman baru.
4. **Kartu Bebas Perpus:**
   - Masuk ke menu `Kartu Bebas Perpus`. Sistem otomatis mengecek apakah siswa masih memiliki pinjaman (Bacaan/Paket) atau denda belum lunas. Jika bersih semua, cetak **Kartu Bebas Pustaka** (satuan atau per kelas).

---

## 2. Alur Katalog Buku, Barcode & Kategori
**Menu:** `Katalog & Sirkulasi` → `Stok & Pembelian Buku`

> **Penting:** Sistem hanya menggunakan **2 kategori resmi**:
> - **Buku Bacaan** (untuk sirkulasi harian 3 hari, ada denda keterlambatan)
> - **Buku Paket** (untuk sirkulasi 1 tahun ajaran, tanpa denda)
>
> Info genre seperti *Fiksi, Non-Fiksi, Referensi, Sains* disimpan di kolom **Sub-Kategori / Genre** (opsional).

### A. Menambah Buku Baru (Manual)
1. Klik **Tambah Judul Baru**.
2. Isi **Judul**, **Pengarang**, **Kategori** (`Buku Bacaan` atau `Buku Paket`), **Lokasi Rak**, dan **Total Stok (Eks)**.
   - **Kode Buku** bersifat opsional (biarkan kosong jika tidak dipakai).
   - **No Barcode (EAN-13)** akan dibuatkan otomatis oleh sistem (`899...`) setelah disimpan.
   - Jika buku berasal dari pembelian baru, isi bagian **Data Pengadaan** (No. Faktur, Harga, Sumber Dana, Tanggal) agar langsung tercatat sebagai faktur pembelian.
3. Klik **Simpan Buku ke Katalog**.

### B. Import Buku Massal dari Excel
1. Klik **Excel → Unduh template import**.
2. Di Excel, isi data buku. Pada kolom `kategori`, pilih dari dropdown: **`Buku Bacaan`** atau **`Buku Paket`**. Kolom `kode_buku` boleh dikosongkan.
3. Klik **Excel → Import data buku** dan pilih file tersebut.
   - Jika ada baris salah (misal kategori tidak valid), sistem menolak import dan menampilkan **nomor baris beserta alasannya**.
   - Jika file yang sama diimport ulang, baris duplikat otomatis dilewati dengan peringatan agar stok tidak dobel.

### C. Mengubah Kategori (Bacaan ↔ Paket) & Aksi Massal
1. Klik tombol **Edit (ikon pensil)** pada baris buku, ubah **Kategori** ke `Buku Paket` atau `Buku Bacaan`, lalu **Simpan**.
   - Buku langsung berpindah ke filter cepat **Buku Paket (Teks/BOS)** atau **Buku Bacaan**, serta langsung muncul/hilang di menu **Sirkulasi Buku Paket**.
2. Untuk memindahkan banyak buku sekaligus: centang buku → pilih kategori pada dropdown **Set kategori...** di atas tabel → klik **Terapkan**.

### D. Melihat Detail Stok & Mencetak Barcode
1. Klik tombol **Detail (ikon `i`)** pada baris buku untuk melihat **No Barcode**, gambar barcode, serta rincian stok lengkap: **Stok Total (Tercatat)**, **Tersedia**, **Dipinjam**, **Rusak Ringan**, **Rusak Berat**, **Hilang**, dan histori kerusakan terbaru.
2. Klik ikon **Barcode** pada baris buku untuk unduh label satuan, atau centang beberapa buku lalu klik **Download Barcode** untuk cetak massal (PDF A4).
3. Untuk **Hapus Massal**, centang beberapa buku → klik **Hapus Terpilih** → konfirmasi pada dialog yang muncul.
4. Klik **Excel → Export data buku (.xlsx)** untuk mengunduh katalog lengkap beserta rincian stok sesuai filter pencarian/kategori/kondisi yang sedang aktif.

---

## 3. Alur Faktur Pembelian / Pengadaan Buku (Menambah Stok)
**Menu:** `Stok & Pembelian Buku` → Tab `Faktur Pembelian`

> Gunakan menu ini untuk menambah stok buku yang **judulnya sudah terdaftar** di katalog.

1. **Input Faktur Manual:**
   - Klik **Input Faktur Baru**.
   - Isi **No. Faktur**, **Tanggal Pembelian**, **Sumber Dana** (BOS, APBD, Komite, dll.), dan **Supplier**.
   - Pada daftar item: scan atau ketik **No Barcode** buku (`899...`) → judul buku otomatis terisi → masukkan **Qty** dan **Harga**. Klik **Tambah Baris Buku** jika lebih dari 1 judul.
   - Klik **Simpan Faktur & Tambah Stok Buku**. Stok tersedia & stok tercatat otomatis bertambah.
2. **Import Faktur dari Excel:**
   - Klik **Template Excel**, isi kolom `no_faktur`, `tanggal`, `supplier`, `sumber_dana`, `catatan`, `no_barcode`, `qty`, `harga`. (Satu `no_faktur` dengan beberapa baris buku akan digabung menjadi satu faktur).
   - Klik **Import Excel**. Jika ada kesalahan, sistem menampilkan nomor baris & error dan membatalkan seluruh import agar data tetap bersih.
3. **Export & Hapus Faktur:**
   - Klik **Download Excel** untuk rekap semua item faktur.
   - Jika faktur salah input dan belum ada eksemplar yang dipinjam/keluar, klik **Hapus (ikon tempat sampah)** untuk membatalkan faktur dan mengembalikan stok.

---

## 4. Alur Pencatatan Buku Rusak
Ada **2 cara** mencatat buku rusak (keduanya otomatis mengurangi **Stok Tersedia** sehingga buku rusak tidak bisa dipinjam):

1. **Langsung dari Katalog Buku (kerusakan ditemukan di rak):**
   - Di menu **Stok & Pembelian Buku**, klik ikon **Segitiga Peringatan (Catat Buku Rusak)** pada baris buku.
   - Masukkan **Jumlah Eksemplar**, **Tanggal**, **Tingkat Kerusakan**:
     - *Rusak Ringan / Dalam Perbaikan*: buku masih dihitung sebagai aset (`stok_tercatat`), tetapi tidak bisa dipinjam (`stok` tersedia berkurang).
     - *Rusak Berat / Permanen*: buku dikeluarkan permanen dari aset (`stok_tercatat` dan `stok` tersedia berkurang).
   - Isi **Keterangan**, lalu klik **Catat Buku Rusak**.
2. **Saat Pengembalian Buku oleh Siswa (Bacaan maupun Paket):**
   - Pada form pengembalian, ubah dropdown **Kondisi** dari `Baik` ke `Rusak (Perbaikan)` atau `Rusak Berat`, lalu isi keterangan singkat.
   - Sistem otomatis mencatat peminjamnya ke histori kerusakan dan tidak memasukkan buku tersebut ke stok tersedia.
3. **Filter Kondisi di Katalog:**
   - Gunakan dropdown **Semua Kondisi → Ada Eksemplar Rusak** di toolbar katalog untuk melacak buku mana saja yang memiliki eksemplar rusak.

---

## 5. Alur Sirkulasi Buku Bacaan (Pinjam 3 Hari + Denda)
**Menu:** `Katalog & Sirkulasi` → `Sirkulasi & Peminjaman`

1. **Tab Peminjaman Baru:**
   - Cari nama/NISN siswa atau scan kartu siswa.
   - Tentukan **Tanggal Kembali** (default otomatis +3 hari sesuai pengaturan).
   - Scan **No Barcode** buku bacaan (bisa beberapa buku sekaligus, sistem memblokir jika buku berjenis Buku Paket, stok habis, batas maksimal buku tercapai, atau siswa masih punya tunggakan denda).
   - Klik **Simpan Peminjaman**.
2. **Tab Pengembalian:**
   - Scan **No Barcode** buku yang dikembalikan (atau cari nama siswa).
   - Pilih **Kondisi** (`Baik` / `Rusak (Perbaikan)` / `Rusak Berat`).
   - Klik **Simpan Pengembalian**. Jika terlambat melewati jatuh tempo, sistem otomatis menghitung denda (mengecualikan hari libur yang terdaftar) dan memberi notifikasi nominal denda.
3. **Tab Daftar Peminjaman, Perpanjangan & Hapus Massal:**
   - Gunakan tombol **Perpanjang** pada pinjaman aktif jika ingin memperpanjang jatuh tempo.
   - Untuk **Hapus / Batalkan Massal**, centang beberapa transaksi pada tabel → klik **Hapus Terpilih** → konfirmasi pada dialog. Stok buku yang dibatalkan otomatis dikembalikan.
4. **Tab Denda:**
   - Cari siswa yang memiliki tagihan denda, lalu klik **Bayar** (lunas) atau **Dispensasi** (dibebaskan).

---

## 6. Alur Sirkulasi Buku Paket / BOS (1 Tahun Ajaran, Tanpa Denda)
**Menu:** `Katalog & Sirkulasi` → `Sirkulasi Buku Paket`

1. **Tab Peminjaman Paket:**
   - Cari siswa (Nama / NISN).
   - **Jatuh Tempo** otomatis terisi tanggal akhir **Tahun Ajaran aktif** (tanpa denda keterlambatan).
   - Scan barcode buku paket atau pilih dari dropdown judul buku paket, lalu klik **Tambah** dan **Simpan Peminjaman Paket**.
   - *(Kuota buku paket terpisah dari kuota buku bacaan, dan 1 siswa tidak bisa meminjam judul paket yang sama dua kali secara bersamaan).*
2. **Tab Pengembalian Paket (Ceklis Massal):**
   - Cari nama/NISN siswa → sistem menampilkan semua buku paket yang sedang dipinjam siswa tersebut.
   - Centang buku yang dikembalikan, pilih **Kondisi Kembali** (`Baik` / `Rusak Ringan` / `Rusak Berat`), lalu klik **Dikembalikan**.
3. **Tab Riwayat & Daftar Pinjaman + Export:**
   - Gunakan filter **Cari**, **Status** (`Dipinjam` / `Kembali`), **Dari Tanggal**, **Sampai Tanggal**, atau klik tombol cepat **Hari Ini** untuk melihat transaksi hari ini.
   - Klik **Export Excel** untuk mengunduh laporan peminjaman buku paket sesuai filter yang aktif (termasuk filter **Hari Ini** atau rentang tanggal).

---

## 7. Alur Buku Tamu (Kunjungan Perpustakaan)
**Menu:** `Kunjungan` → `Buku Tamu`

1. Buka halaman **Kiosk Scan** saat siswa masuk perpustakaan — siswa cukup scan kartu anggota (NISN) untuk mencatat kehadiran otomatis.
2. Di halaman **Log Buku Tamu**, petugas dapat memantau daftar pengunjung, mencatat waktu keluar, menambah pengunjung manual (misal tamu/guru), melakukan **Hapus Massal** (centang baris → klik **Hapus Terpilih** → konfirmasi), atau **Export Excel**.

---

## 8. Alur Rekap Laporan & Export PDF/Excel
**Menu:** `Laporan` → `Rekap Laporan`

1. Pilih filter yang diinginkan:
   - **Bulan & Tahun**, atau isi **Dari Tanggal – Sampai Tanggal** untuk rentang tanggal bebas.
   - **Kategori Buku** (`Semua`, `Buku Bacaan`, `Buku Paket`).
   - **Kondisi** (`Semua`, `Baik`, `Rusak`).
   - **Tingkat Kelas**, **Jurusan**, dan **Status Transaksi**.
2. Klik **Tampilkan** untuk melihat 4 bagian laporan:
   - **1. Rekapitulasi Sirkulasi** (pinjam, tepat waktu, terlambat, belum kembali).
   - **2. Rekapitulasi Keuangan (Denda)** (terhitung, terbayar, dispensasi, piutang).
   - **3. Statistik & Tren** (Top 10 buku, anggota, kelas).
   - **4. Rekapitulasi Stok Koleksi** (Total Stok Tercatat, Tersedia, Dipinjam, Rusak Perbaikan, Rusak Berat, Hilang, serta Daftar Catatan Buku Rusak).
3. Klik **Cetak PDF** (berkop surat resmi + tanda tangan) atau **Excel / CSV** — hasil export otomatis mengikuti seluruh filter yang sedang aktif.

---

## 9. Pengaturan, Akun & Backup Database
**Menu:** `Setting` → `Pengaturan Perpustakaan` & `Manajemen Pengguna`

1. **Profil & Aturan:** Ubah nama sekolah, kepala sekolah/pustakawan (untuk kop PDF laporan), lama pinjam bacaan, batas maksimal buku, dan tarif denda per hari.
2. **Hari Libur & Tahun Ajaran:** Tambahkan tanggal merah agar tidak dihitung sebagai hari keterlambatan denda, serta kelola Tahun Ajaran aktif untuk buku paket.
3. **Cadangan Database (Backup):** Buat dan unduh file backup database secara berkala langsung dari tab **Cadangan**.
4. **Akun, Peran & Log Aktivitas:** Kelola akun Admin/Petugas/Auditor (termasuk **Hapus Massal** akun dengan centang baris → **Hapus Terpilih** → konfirmasi; akun sendiri dilindungi agar tidak ikut terhapus), atur izin granular per peran, dan pantau audit log aktivitas sistem.
