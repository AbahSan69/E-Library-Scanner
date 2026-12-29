<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Kembalikan kode_buku menjadi NULL jika sebelumnya diisi otomatis sama persis dengan no_barcode
        DB::table('buku')
            ->whereColumn('kode_buku', 'no_barcode')
            ->update(['kode_buku' => null]);
    }

    public function down(): void
    {
        // Tidak perlu mengembalikan data duplikat
    }
};
