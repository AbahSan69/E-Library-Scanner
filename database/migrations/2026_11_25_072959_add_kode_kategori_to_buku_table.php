<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('buku', 'kode_buku')) {
            Schema::table('buku', function (Blueprint $table) {
                $table->string('kode_buku', 30)->nullable()->unique()->after('no_barcode');
            });
        }

        if (!Schema::hasColumn('buku', 'kategori_id')) {
            Schema::table('buku', function (Blueprint $table) {
                $table->unsignedBigInteger('kategori_id')->nullable()->after('lokasi_rak');
                $table->foreign('kategori_id')->references('id')->on('kategori_buku')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::table('buku', function (Blueprint $table) {
            $table->dropForeign(['kategori_id']);
            $table->dropUnique(['kode_buku']);
            $table->dropColumn(['kode_buku', 'kategori_id']);
        });
    }
};
