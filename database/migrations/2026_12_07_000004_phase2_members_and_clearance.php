<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class Phase2MembersAndClearance extends Migration
{
    public function up()
    {
        Schema::table('siswa', function (Blueprint $table) {
            if (!Schema::hasColumn('siswa', 'nis')) {
                $table->string('nis', 25)->nullable()->index()->after('id');
            }
            if (!Schema::hasColumn('siswa', 'barcode')) {
                $table->string('barcode', 40)->nullable()->unique()->after('nisn');
            }
            if (!Schema::hasColumn('siswa', 'foto_path')) {
                $table->string('foto_path', 255)->nullable()->after('no_hp');
            }
            if (!Schema::hasColumn('siswa', 'graduated_at')) {
                $table->timestamp('graduated_at')->nullable()->after('tahun_lulus');
            }
            if (!Schema::hasColumn('siswa', 'deleted_at')) {
                $table->softDeletes();
            }
        });

        // Deduplikasi nisn bila ada data lama kembar sebelum memasang index unik pada nisn
        $dups = DB::table('siswa')
            ->select('nisn', DB::raw('COUNT(*) as c'))
            ->whereNotNull('nisn')
            ->groupBy('nisn')
            ->havingRaw('COUNT(*) > 1')
            ->pluck('nisn')
            ->all();

        foreach ($dups as $dupNisn) {
            $rows = DB::table('siswa')->where('nisn', $dupNisn)->orderBy('id')->get(['id', 'nisn']);
            foreach ($rows->slice(1) as $idx => $r) {
                $suffix = substr((string) $r->id, -3);
                $newNisn = substr((string) $r->nisn, 0, max(1, 11 - strlen($suffix))) . '-' . $suffix;
                DB::table('siswa')->where('id', $r->id)->update(['nisn' => $newNisn]);
            }
        }

        // Tambahkan unique index pada nisn dan composite index (kelas, status) bila belum ada
        try {
            Schema::table('siswa', function (Blueprint $table) {
                $table->unique('nisn', 'siswa_nisn_unique');
                $table->index(['kelas', 'status'], 'siswa_kelas_status_idx');
            });
        } catch (\Throwable $e) {
            // Abaikan bila index sudah terpasang sebelumnya
        }

        // Backfill barcode unik (format SIS-{NIS/NISN}) untuk seluruh siswa existing
        DB::table('siswa')->whereNull('barcode')->orderBy('id')->chunk(200, function ($rows) {
            foreach ($rows as $row) {
                $rawCode = preg_replace('/[^A-Za-z0-9]/', '', (string) ($row->nis ?: $row->nisn ?: $row->id));
                if ($rawCode === '') {
                    $rawCode = str_pad((string) $row->id, 5, '0', STR_PAD_LEFT);
                }
                $barcode = 'SIS-' . $rawCode;
                if (DB::table('siswa')->where('barcode', $barcode)->where('id', '!=', $row->id)->exists()) {
                    $barcode = 'SIS-' . $rawCode . '-' . $row->id;
                }

                $upd = ['barcode' => $barcode];
                if ($row->status === 'graduated' && empty($row->graduated_at)) {
                    $upd['graduated_at'] = $row->status_changed_at ?: now();
                }

                DB::table('siswa')->where('id', $row->id)->update($upd);
            }
        });

        // Tabel riwayat penerbitan Kartu / Surat Bebas Perpus
        if (!Schema::hasTable('clearance_certificates')) {
            Schema::create('clearance_certificates', function (Blueprint $table) {
                $table->id();
                $table->foreignId('siswa_id')->constrained('siswa')->cascadeOnDelete();
                $table->unsignedBigInteger('academic_year_id')->nullable()->index();
                $table->string('certificate_number', 80)->unique();
                $table->string('status', 30)->default('valid')->index(); // valid, draft_unsettled, revoked
                $table->json('obligation_snapshot')->nullable();
                $table->timestamp('issued_at')->index();
                $table->unsignedBigInteger('issued_by')->nullable()->index();
                $table->string('notes', 255)->nullable();
                $table->timestamps();

                $table->index(['siswa_id', 'status']);
            });
        }

        // Backfill riwayat bebas pustaka lama dari siswa_status_log bila ada
        if (Schema::hasTable('siswa_status_log')) {
            $activeYearId = Schema::hasTable('academic_years')
                ? DB::table('academic_years')->where('is_active', true)->value('id')
                : null;

            $legacyLogs = DB::table('siswa_status_log')
                ->where('tipe', 'bebas_pustaka')
                ->whereNotNull('nomor_surat')
                ->orderBy('id')
                ->get();

            foreach ($legacyLogs as $log) {
                if (!DB::table('siswa')->where('id', $log->siswa_id)->exists()) {
                    continue;
                }
                if (DB::table('clearance_certificates')->where('certificate_number', $log->nomor_surat)->exists()) {
                    continue;
                }
                DB::table('clearance_certificates')->insert([
                    'siswa_id'            => $log->siswa_id,
                    'academic_year_id'    => $activeYearId,
                    'certificate_number'  => $log->nomor_surat,
                    'status'              => 'valid',
                    'obligation_snapshot' => json_encode(['legacy_backfill' => true]),
                    'issued_at'           => $log->created_at ?: now(),
                    'issued_by'           => $log->user_id,
                    'notes'               => $log->alasan ?: 'Migrasi riwayat bebas pustaka',
                    'created_at'          => $log->created_at ?: now(),
                    'updated_at'          => $log->updated_at ?: now(),
                ]);
            }
        }
    }

    public function down()
    {
        Schema::dropIfExists('clearance_certificates');

        try {
            Schema::table('siswa', function (Blueprint $table) {
                $table->dropUnique('siswa_nisn_unique');
                $table->dropIndex('siswa_kelas_status_idx');
            });
        } catch (\Throwable $e) {
        }

        Schema::table('siswa', function (Blueprint $table) {
            $cols = ['nis', 'barcode', 'foto_path', 'graduated_at', 'deleted_at'];
            $drop = array_values(array_filter($cols, fn ($c) => Schema::hasColumn('siswa', $c)));
            if ($drop) {
                $table->dropColumn($drop);
            }
        });
    }
}
