<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('kategori_buku')) {
            return;
        }

        Schema::create('kategori_buku', function (Blueprint $table) {
            $table->id();
            $table->string('nama')->unique();
            $table->timestamps();
        });

        // Seed awal, silakan ganti sesuai kebutuhan
        $now = now();
        DB::table('kategori_buku')->insert(array_map(
            fn ($nama) => ['nama' => $nama, 'created_at' => $now, 'updated_at' => $now],
            ['Buku Paket / Teks', 'Fiksi', 'Non-Fiksi', 'Referensi']
        ));
    }

    public function down(): void
    {
        Schema::dropIfExists('kategori_buku');
    }
};
