<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tabel siswa sudah punya kolom "status" sebelum fitur keanggotaan dibuat
 * (nilainya "Aktif"), jadi migration pertama melewatinya. Migration ini
 * menyeragamkan nilai lama ke nilai baru, lalu mengunci kolom jadi ENUM.
 *
 * Tidak ada baris yang dihapus. Hanya nilai kolom status yang diseragamkan.
 */
class NormalizeStatusSiswa extends Migration
{
    public function up()
    {
        if (!Schema::hasColumn('siswa', 'status')) {
            return;
        }

        $driver  = DB::getDriverName();
        $isMysql = in_array($driver, ['mysql', 'mariadb'], true);

        // Khusus SQLite (testing): bangun ulang tabel siswa agar CHECK constraint lama ('Aktif','Tidak Aktif')
        // diganti ke daftar status baru ('active','graduated','transferred','inactive') persis seperti MySQL.
        if ($driver === 'sqlite') {
            DB::statement('PRAGMA foreign_keys = OFF');

            $rows = DB::table('siswa')->get();

            Schema::drop('siswa');
            Schema::create('siswa', function (Blueprint $table) {
                $table->id();
                $table->string('nisn', 12);
                $table->string('nama', 100);
                $table->string('kelas', 100);
                $table->enum('jenis_kelamin', ['L', 'P']);
                $table->date('tanggal_lahir')->nullable();
                $table->string('alamat', 100)->nullable();
                $table->string('no_hp', 100)->nullable();
                $table->enum('status', ['active', 'graduated', 'transferred', 'inactive'])->default('active')->index();
                $table->timestamp('status_changed_at')->nullable();
                $table->string('status_note')->nullable();
                $table->unsignedSmallInteger('tahun_lulus')->nullable();
                $table->timestamps();
            });

            foreach ($rows as $row) {
                $arr = (array) $row;
                $arr['status'] = \App\Models\Concerns\StatusAnggota::normalisasiStatus($arr['status'] ?? 'active');
                DB::table('siswa')->insert($arr);
            }

            DB::statement('PRAGMA foreign_keys = ON');
            return;
        }

        // 1) Longgarkan tipe kolom supaya nilai lama dan baru bisa ada bersamaan.
        if ($isMysql) {
            DB::statement("ALTER TABLE siswa MODIFY status VARCHAR(30) NOT NULL DEFAULT 'active'");
        }

        // 2) Petakan nilai lama (tanpa membedakan huruf besar/kecil).
        $peta = [
            'active'      => ['aktif', 'active'],
            'inactive'    => ['nonaktif', 'non aktif', 'non-aktif', 'tidak aktif', 'inactive'],
            'graduated'   => ['lulus', 'alumni', 'graduated'],
            'transferred' => ['pindah', 'mutasi', 'mutasi keluar', 'transferred'],
        ];

        foreach ($peta as $baru => $lama) {
            $in = implode(',', array_fill(0, count($lama), '?'));
            DB::table('siswa')
                ->whereRaw("LOWER(TRIM(status)) IN ($in)", $lama)
                ->update(['status' => $baru]);
        }

        // 3) Nilai yang tidak dikenali dianggap aktif agar tidak ada siswa yang terkunci tanpa sengaja.
        DB::table('siswa')
            ->whereNotIn('status', ['active', 'graduated', 'transferred', 'inactive'])
            ->update(['status' => 'active']);

        // 4) Kunci jadi ENUM sesuai spesifikasi.
        if ($isMysql) {
            DB::statement("ALTER TABLE siswa MODIFY status ENUM('active','graduated','transferred','inactive') NOT NULL DEFAULT 'active'");
        }
    }

    public function down()
    {
        // Sengaja kosong: data tidak dikembalikan ke format lama.
    }
}
