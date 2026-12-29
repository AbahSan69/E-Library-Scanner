<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('book_damage_logs')) {
            return;
        }

        Schema::create('book_damage_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('buku_id')->constrained('buku')->cascadeOnDelete();
            $table->foreignId('book_copy_id')->nullable()->constrained('book_copies')->nullOnDelete();
            $table->foreignId('siswa_id')->nullable()->constrained('siswa')->nullOnDelete();
            $table->unsignedInteger('qty')->default(1);
            $table->date('tanggal')->index();
            $table->string('jenis_kerusakan', 30)->default('ringan_perbaikan')->index(); // ringan_perbaikan | berat_permanen
            $table->string('sumber', 30)->default('manual'); // manual | pengembalian_bacaan | pengembalian_paket
            $table->string('keterangan', 255);
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('book_damage_logs');
    }
};
