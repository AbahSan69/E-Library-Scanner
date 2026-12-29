<?php

use App\Enums\CollectionType;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('buku', 'sub_kategori')) {
            Schema::table('buku', function (Blueprint $table) {
                $table->string('sub_kategori', 100)->nullable()->after('kategori_id');
            });
        }

        $now = now();

        // 1. Pastikan hanya ada 2 kategori resmi di kategori_buku: "Buku Bacaan" & "Buku Paket"
        $paketRow = DB::table('kategori_buku')->whereIn('nama', ['Buku Paket', 'Buku Paket / Teks'])->first();
        if ($paketRow) {
            if ($paketRow->nama !== 'Buku Paket') {
                DB::table('kategori_buku')->where('id', $paketRow->id)->update([
                    'nama'       => 'Buku Paket',
                    'updated_at' => $now,
                ]);
            }
            $paketId = $paketRow->id;
        } else {
            $paketId = DB::table('kategori_buku')->insertGetId([
                'nama'       => 'Buku Paket',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $bacaanRow = DB::table('kategori_buku')->where('nama', 'Buku Bacaan')->first();
        if ($bacaanRow) {
            $bacaanId = $bacaanRow->id;
        } else {
            $bacaanId = DB::table('kategori_buku')->insertGetId([
                'nama'       => 'Buku Bacaan',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        // 2. Pindahkan nama kategori lama (Fiksi, Non-Fiksi, Referensi, dll.) ke kolom sub_kategori agar tidak hilang
        $oldCategories = DB::table('kategori_buku')
            ->whereNotIn('id', [$bacaanId, $paketId])
            ->get();

        foreach ($oldCategories as $oldCat) {
            DB::table('buku')
                ->where('kategori_id', $oldCat->id)
                ->where(function ($q) {
                    $q->whereNull('sub_kategori')->orWhere('sub_kategori', '');
                })
                ->update(['sub_kategori' => $oldCat->nama]);

            // Arahkan buku dari kategori non-paket lama ke Buku Bacaan
            DB::table('buku')
                ->where('kategori_id', $oldCat->id)
                ->update([
                    'kategori_id'     => $bacaanId,
                    'collection_type' => CollectionType::BACAAN,
                ]);
        }

        // Hapus kategori lama yang sudah tidak dipakai
        DB::table('kategori_buku')
            ->whereNotIn('id', [$bacaanId, $paketId])
            ->delete();

        // 3. Sinkronkan buku yang sudah bertipe paket atau kategori_id = Buku Paket
        DB::table('buku')
            ->where(function ($q) use ($paketId) {
                $q->where('kategori_id', $paketId)
                  ->orWhere('collection_type', CollectionType::PAKET)
                  ->orWhereNotNull('mapel')
                  ->orWhere('judul', 'like', '%modul pembelajaran%')
                  ->orWhere('judul', 'like', '%buku paket%')
                  ->orWhere('judul', 'like', '%buku teks%');
            })
            ->update([
                'kategori_id'     => $paketId,
                'collection_type' => CollectionType::PAKET,
            ]);

        // 4. Sisa buku yang belum berkategori -> Buku Bacaan
        DB::table('buku')
            ->where(function ($q) use ($paketId) {
                $q->whereNull('kategori_id')
                  ->orWhere('kategori_id', '!=', $paketId);
            })
            ->update([
                'kategori_id'     => $bacaanId,
                'collection_type' => CollectionType::BACAAN,
            ]);

        // 5. Samakan kode_buku = no_barcode untuk buku lama yang kode_buku-nya masih kosong
        DB::table('buku')
            ->where(function ($q) {
                $q->whereNull('kode_buku')->orWhere('kode_buku', '');
            })
            ->whereNotNull('no_barcode')
            ->where('no_barcode', '!=', '')
            ->update(['kode_buku' => DB::raw('no_barcode')]);
    }

    public function down(): void
    {
        if (Schema::hasColumn('buku', 'sub_kategori')) {
            Schema::table('buku', function (Blueprint $table) {
                $table->dropColumn('sub_kategori');
            });
        }
    }
};
