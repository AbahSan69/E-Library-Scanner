<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class Phase3CirculationCopiesAndRenewals extends Migration
{
    public function up()
    {
        Schema::table('peminjaman', function (Blueprint $table) {
            if (!Schema::hasColumn('peminjaman', 'renewal_count')) {
                $table->unsignedTinyInteger('renewal_count')->default(0)->after('status');
            }
            if (!Schema::hasColumn('peminjaman', 'renewed_at')) {
                $table->timestamp('renewed_at')->nullable()->after('renewal_count');
            }
        });

        if (!Schema::hasTable('detail_peminjaman_copies')) {
            Schema::create('detail_peminjaman_copies', function (Blueprint $table) {
                $table->id();
                $table->foreignId('detail_peminjaman_id')->constrained('detail_peminjaman')->cascadeOnDelete();
                $table->foreignId('book_copy_id')->constrained('book_copies')->restrictOnDelete();
                $table->string('status', 20)->default('dipinjam')->index(); // dipinjam | kembali
                $table->timestamp('returned_at')->nullable();
                $table->timestamps();

                $table->index(['detail_peminjaman_id', 'status'], 'dpc_detail_status_idx');
                $table->index(['book_copy_id', 'status'], 'dpc_copy_status_idx');
            });
        }
    }

    public function down()
    {
        Schema::dropIfExists('detail_peminjaman_copies');

        Schema::table('peminjaman', function (Blueprint $table) {
            $drop = array_values(array_filter(
                ['renewal_count', 'renewed_at'],
                fn ($c) => Schema::hasColumn('peminjaman', $c)
            ));
            if ($drop) {
                $table->dropColumn($drop);
            }
        });
    }
}
