<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('faktur_pembelian', function (Blueprint $table) {
            $table->id();
            $table->string('no_faktur', 100)->unique();
            $table->date('tanggal');
            $table->string('supplier', 150)->nullable(); // kosong kalau faktur dibuat dari modal "Tambah Judul Baru"
            $table->string('sumber_dana', 50);
            $table->text('catatan')->nullable();
            $table->unsignedBigInteger('total')->default(0);
            $table->timestamps();
        });

        Schema::create('faktur_pembelian_detail', function (Blueprint $table) {
            $table->id();
            $table->foreignId('faktur_id')->constrained('faktur_pembelian')->cascadeOnDelete();
            // Sengaja tanpa FK ke buku: tipe kolom buku.id belum pasti (int / bigint) dan
            // kalau beda, constraint gagal dibuat. Boleh ditambah sendiri kalau tipenya cocok.
            $table->unsignedBigInteger('buku_id')->index();
            $table->unsignedInteger('qty');
            $table->unsignedBigInteger('harga');     // harga satuan (rupiah)
            $table->unsignedBigInteger('subtotal');  // qty * harga
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('faktur_pembelian_detail');
        Schema::dropIfExists('faktur_pembelian');
    }
};
