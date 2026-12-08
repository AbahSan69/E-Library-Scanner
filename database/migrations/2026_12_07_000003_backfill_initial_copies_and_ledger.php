<?php

use App\Enums\CollectionType;
use App\Enums\CopyStatus;
use App\Enums\PermissionKey;
use App\Enums\StockMutationType;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class BackfillInitialCopiesAndLedger extends Migration
{
    public function up()
    {
        $now = now();

        // 1. Seed Roles (non-destruktif)
        $defaultRoles = [
            1 => 'Admin / Kepala Perpustakaan',
            2 => 'Petugas Perpustakaan',
            3 => 'Kepala Sekolah / Auditor',
        ];
        foreach ($defaultRoles as $id => $nama) {
            if (!DB::table('roles')->where('id', $id)->exists()) {
                DB::table('roles')->insert([
                    'id'         => $id,
                    'nama'       => $nama,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        // 2. Seed 15 Permissions & Default Role Matrix
        foreach (PermissionKey::definitions() as $key => $def) {
            DB::table('permissions')->updateOrInsert(
                ['key' => $key],
                [
                    'name'       => $def['name'],
                    'module'     => $def['module'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ]
            );
        }

        $permMap = DB::table('permissions')->pluck('id', 'key')->all();
        foreach ([1, 2, 3] as $roleId) {
            if (!DB::table('roles')->where('id', $roleId)->exists()) {
                continue;
            }
            foreach (PermissionKey::defaultPermissionsForRole($roleId) as $permKey) {
                if (!isset($permMap[$permKey])) {
                    continue;
                }
                DB::table('role_permission')->updateOrInsert([
                    'role_id'       => $roleId,
                    'permission_id' => $permMap[$permKey],
                ], []);
            }
        }

        // 3. Seed Tahun Ajaran awal bila kosong
        if (DB::table('academic_years')->count() === 0) {
            $year = (int) $now->format('Y');
            $startYear = ((int) $now->format('n') >= 7) ? $year : ($year - 1);
            $endYear   = $startYear + 1;

            DB::table('academic_years')->insert([
                'name'       => "{$startYear}/{$endYear}",
                'start_date' => "{$startYear}-07-01",
                'end_date'   => "{$endYear}-06-30",
                'is_active'  => true,
                'notes'      => 'Tahun ajaran awal hasil migrasi otomatis',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        // 4. Seed Library Settings (migrasi nilai dari system_settings & config/laporan.php)
        $legacyFine = Schema::hasTable('system_settings') ? DB::table('system_settings')->first() : null;
        $laporanCfg = config('laporan', []);

        $defaultSettings = [
            ['key' => 'school_name',                     'value' => $laporanCfg['sekolah'] ?? 'SMA NEGERI 1 CITEUREUP', 'type' => 'string', 'group' => 'profile'],
            ['key' => 'school_government',               'value' => $laporanCfg['pemerintah'] ?? 'PEMERINTAH PROVINSI JAWA BARAT', 'type' => 'string', 'group' => 'profile'],
            ['key' => 'school_department',               'value' => $laporanCfg['dinas'] ?? 'DINAS PENDIDIKAN', 'type' => 'string', 'group' => 'profile'],
            ['key' => 'school_address',                  'value' => $laporanCfg['alamat'] ?? 'Citeureup, Kabupaten Bogor', 'type' => 'string', 'group' => 'profile'],
            ['key' => 'school_city',                     'value' => $laporanCfg['kota'] ?? 'Citeureup', 'type' => 'string', 'group' => 'profile'],
            ['key' => 'school_contact',                  'value' => $laporanCfg['kontak'] ?? 'https://www.sman01citeureup.sch.id/', 'type' => 'string', 'group' => 'profile'],
            ['key' => 'school_logo_path',                'value' => $laporanCfg['logo'] ?? 'assets/oneui/media/favicons/logo_sman1citeurep.png', 'type' => 'string', 'group' => 'profile'],
            ['key' => 'head_librarian_name',             'value' => $laporanCfg['pustakawan']['nama'] ?? '', 'type' => 'string', 'group' => 'profile'],
            ['key' => 'head_librarian_nip',              'value' => $laporanCfg['pustakawan']['nip'] ?? '', 'type' => 'string', 'group' => 'profile'],
            ['key' => 'principal_name',                  'value' => $laporanCfg['kepala_sekolah']['nama'] ?? '', 'type' => 'string', 'group' => 'profile'],
            ['key' => 'principal_nip',                   'value' => $laporanCfg['kepala_sekolah']['nip'] ?? '', 'type' => 'string', 'group' => 'profile'],
            ['key' => 'reading_loan_days',               'value' => '3', 'type' => 'int', 'group' => 'circulation'],
            ['key' => 'reading_max_books',               'value' => '3', 'type' => 'int', 'group' => 'circulation'],
            ['key' => 'prevent_duplicate_textbook_title','value' => '1', 'type' => 'bool', 'group' => 'circulation'],
            ['key' => 'fine_rate_per_day',               'value' => (string) ($legacyFine->fine_rate_per_day ?? 1000), 'type' => 'int', 'group' => 'fines'],
            ['key' => 'grace_period_days',               'value' => (string) ($legacyFine->grace_period_days ?? 0), 'type' => 'int', 'group' => 'fines'],
            ['key' => 'max_fine_per_book',               'value' => '0', 'type' => 'int', 'group' => 'fines'], // 0 = tanpa plafon
            ['key' => 'exclude_saturday',                'value' => !empty($legacyFine->exclude_saturday) ? '1' : '0', 'type' => 'bool', 'group' => 'fines'],
            ['key' => 'exclude_sunday',                  'value' => !empty($legacyFine->exclude_sunday) ? '1' : '0', 'type' => 'bool', 'group' => 'fines'],
            ['key' => 'exclude_holidays',                'value' => !empty($legacyFine->exclude_holidays) ? '1' : '0', 'type' => 'bool', 'group' => 'fines'],
            ['key' => 'kiosk_identity_label',            'value' => 'NISN / Barcode Kartu', 'type' => 'string', 'group' => 'kiosk'],
            ['key' => 'kiosk_duplicate_interval_minutes','value' => '30', 'type' => 'int', 'group' => 'kiosk'],
            ['key' => 'kiosk_duplicate_scope',           'value' => 'any_purpose', 'type' => 'string', 'group' => 'kiosk'],
            ['key' => 'kiosk_pin',                       'value' => '123456', 'type' => 'string', 'group' => 'kiosk'],
            ['key' => 'visit_purposes',                  'value' => json_encode([
                'Membaca',
                'Meminjam / Mengembalikan Buku',
                'Mengerjakan Tugas',
                'Akses Komputer',
                'Diskusi Kelompok',
            ]), 'type' => 'json', 'group' => 'kiosk'],
            ['key' => 'clearance_block_if_unsettled',    'value' => '1', 'type' => 'bool', 'group' => 'clearance'],
            ['key' => 'clearance_number_pattern',        'value' => '{NNN}/BP/PERPUS/{ROMAWI}/{YYYY}', 'type' => 'string', 'group' => 'clearance'],
        ];

        foreach ($defaultSettings as $setting) {
            if (!DB::table('library_settings')->where('key', $setting['key'])->exists()) {
                DB::table('library_settings')->insert(array_merge($setting, [
                    'created_at' => $now,
                    'updated_at' => $now,
                ]));
            }
        }

        // 5. Backfill koleksi, book_copies, dan stock_mutations (saldo_awal) untuk semua buku existing
        $paketKategoriIds = Schema::hasTable('kategori_buku')
            ? DB::table('kategori_buku')->where('nama', 'like', '%Paket%')->pluck('id')->map(fn ($id) => (int) $id)->all()
            : [];

        $borrowedByBook = Schema::hasTable('detail_peminjaman')
            ? DB::table('detail_peminjaman')
                ->where('status', 'Dipinjam')
                ->groupBy('buku_id')
                ->selectRaw('buku_id, COALESCE(SUM(qty), 0) as total_borrowed')
                ->pluck('total_borrowed', 'buku_id')
                ->all()
            : [];

        DB::table('buku')->orderBy('id')->chunk(200, function ($books) use ($paketKategoriIds, $borrowedByBook, $now) {
            foreach ($books as $book) {
                // Skip jika judul ini sudah memiliki backfill saldo_awal / eksemplar
                $existingCopiesCount = DB::table('book_copies')->where('title_id', $book->id)->count();
                if ($existingCopiesCount > 0) {
                    continue;
                }

                $isPaket = in_array((int) ($book->kategori_id ?? 0), $paketKategoriIds, true)
                    || strtolower((string) ($book->type ?? '')) === CollectionType::PAKET;

                $collectionType = $isPaket ? CollectionType::PAKET : CollectionType::BACAAN;

                $availableQty = max(0, (int) ($book->stok ?? 0));
                $borrowedQty  = max(0, (int) ($borrowedByBook[$book->id] ?? 0));
                $totalRecorded = $availableQty + $borrowedQty;

                $baseCode = trim((string) ($book->kode_buku ?: ('BK-' . str_pad((string) $book->id, 5, '0', STR_PAD_LEFT))));
                $copiesToInsert = [];

                for ($i = 1; $i <= $totalRecorded; $i++) {
                    $status = ($i <= $availableQty) ? CopyStatus::TERSEDIA : CopyStatus::DIPINJAM;

                    // Eksemplar #1 mempertahankan no_barcode lama jika unik agar label fisik lama tetap terbaca
                    $candidateBarcode = ($i === 1 && !empty($book->no_barcode))
                        ? trim((string) $book->no_barcode)
                        : ($baseCode . '-' . str_pad((string) $i, 3, '0', STR_PAD_LEFT));

                    if (DB::table('book_copies')->where('barcode', $candidateBarcode)->exists()) {
                        $candidateBarcode = 'EKS-' . str_pad((string) $book->id, 6, '0', STR_PAD_LEFT) . '-' . str_pad((string) $i, 3, '0', STR_PAD_LEFT);
                    }

                    $copiesToInsert[] = [
                        'title_id'    => $book->id,
                        'barcode'     => $candidateBarcode,
                        'copy_number' => $i,
                        'status'      => $status,
                        'condition'   => 'baik',
                        'received_at' => $book->created_at ? substr((string) $book->created_at, 0, 10) : $now->toDateString(),
                        'created_at'  => $now,
                        'updated_at'  => $now,
                    ];
                }

                foreach (array_chunk($copiesToInsert, 200) as $chunk) {
                    DB::table('book_copies')->insert($chunk);
                }

                DB::table('buku')->where('id', $book->id)->update([
                    'collection_type' => $collectionType,
                    'stok_tercatat'   => $totalRecorded,
                ]);

                $idemKey = "backfill:saldo_awal:title:{$book->id}";
                if ($totalRecorded > 0 && !DB::table('stock_mutations')->where('idempotency_key', $idemKey)->exists()) {
                    DB::table('stock_mutations')->insert([
                        'title_id'        => $book->id,
                        'copy_id'         => null,
                        'type'            => StockMutationType::SALDO_AWAL,
                        'qty_delta'       => $totalRecorded,
                        'stok_before'     => 0,
                        'stok_after'      => $totalRecorded,
                        'reference_type'  => 'backfill_migration',
                        'reference_id'    => $book->id,
                        'idempotency_key' => $idemKey,
                        'occurred_at'     => $now,
                        'user_id'         => null,
                        'reason'          => 'Saldo awal otomatis dari data katalog existing',
                        'meta'            => json_encode([
                            'available_qty' => $availableQty,
                            'borrowed_qty'  => $borrowedQty,
                        ]),
                        'created_at'      => $now,
                    ]);
                }
            }
        });
    }

    public function down()
    {
        // Sengaja tidak menghapus saldo_awal / roles / settings secara destruktif saat rollback parsial;
        // penghapusan tabel dilakukan oleh down() pada migrasi pembuat tabel bila di-rollback penuh.
    }
}
