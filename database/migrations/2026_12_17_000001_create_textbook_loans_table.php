<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateTextbookLoansTable extends Migration
{
    public function up()
    {
        if (!Schema::hasTable('textbook_loans')) {
            Schema::create('textbook_loans', function (Blueprint $table) {
                $table->id();
                $table->foreignId('siswa_id')->constrained('siswa')->cascadeOnDelete();
                $table->foreignId('buku_id')->constrained('buku')->restrictOnDelete();
                $table->foreignId('book_copy_id')->constrained('book_copies')->restrictOnDelete();
                $table->unsignedBigInteger('academic_year_id')->nullable()->index();
                $table->date('borrowed_at');
                $table->date('due_date');
                $table->timestamp('returned_at')->nullable();
                $table->string('status', 25)->default('dipinjam')->index(); // dipinjam | diperpanjang | kembali | hilang
                $table->string('notes', 255)->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('returned_by')->nullable();
                $table->timestamps();

                $table->index(['siswa_id', 'status'], 'tl_siswa_status_idx');
                $table->index(['buku_id', 'status'], 'tl_buku_status_idx');
                $table->index(['book_copy_id', 'status'], 'tl_copy_status_idx');
            });
        }
    }

    public function down()
    {
        Schema::dropIfExists('textbook_loans');
    }
}
