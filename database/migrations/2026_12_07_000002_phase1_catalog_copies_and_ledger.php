<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class Phase1CatalogCopiesAndLedger extends Migration
{
    public function up()
    {
        Schema::table('buku', function (Blueprint $table) {
            if (!Schema::hasColumn('buku', 'type')) {
                $table->string('type', 30)->nullable()->after('kategori_id');
            }
            if (!Schema::hasColumn('buku', 'collection_type')) {
                $table->string('collection_type', 20)->default('bacaan')->index()->after('kategori_id');
            }
            if (!Schema::hasColumn('buku', 'mapel')) {
                $table->string('mapel', 100)->nullable()->after('collection_type');
            }
            if (!Schema::hasColumn('buku', 'kelas_sasaran')) {
                $table->string('kelas_sasaran', 30)->nullable()->index()->after('mapel');
            }
            if (!Schema::hasColumn('buku', 'stok_tercatat')) {
                $table->unsignedInteger('stok_tercatat')->default(0)->after('stok');
            }
            if (!Schema::hasColumn('buku', 'deleted_at')) {
                $table->softDeletes();
            }
        });

        if (!Schema::hasTable('book_copies')) {
            Schema::create('book_copies', function (Blueprint $table) {
                $table->id();
                $table->foreignId('title_id')->constrained('buku')->cascadeOnDelete();
                $table->string('barcode', 60)->unique();
                $table->unsignedInteger('copy_number')->default(1);
                $table->string('status', 30)->default('tersedia')->index();
                $table->string('condition', 30)->default('baik');
                $table->unsignedBigInteger('source_invoice_id')->nullable()->index();
                $table->unsignedBigInteger('source_invoice_line_id')->nullable()->index();
                $table->date('received_at')->nullable();
                $table->timestamp('retired_at')->nullable();
                $table->string('retired_reason', 255)->nullable();
                $table->timestamps();

                $table->index(['title_id', 'status']);
                $table->unique(['title_id', 'copy_number']);
            });
        }

        if (!Schema::hasTable('stock_mutations')) {
            Schema::create('stock_mutations', function (Blueprint $table) {
                $table->id();
                $table->foreignId('title_id')->constrained('buku')->cascadeOnDelete();
                $table->foreignId('copy_id')->nullable()->constrained('book_copies')->nullOnDelete();
                $table->string('type', 35)->index();
                $table->integer('qty_delta');
                $table->integer('stok_before');
                $table->integer('stok_after');
                $table->string('reference_type', 60);
                $table->unsignedBigInteger('reference_id');
                $table->string('idempotency_key', 120)->nullable()->unique();
                $table->timestamp('occurred_at')->index();
                $table->unsignedBigInteger('user_id')->nullable()->index();
                $table->string('reason', 255)->nullable();
                $table->json('meta')->nullable();
                $table->timestamp('created_at')->useCurrent();

                $table->index(['title_id', 'occurred_at']);
                $table->index(['reference_type', 'reference_id']);
            });
        }
    }

    public function down()
    {
        Schema::dropIfExists('stock_mutations');
        Schema::dropIfExists('book_copies');

        Schema::table('buku', function (Blueprint $table) {
            $cols = ['collection_type', 'mapel', 'kelas_sasaran', 'stok_tercatat', 'deleted_at'];
            $drop = array_values(array_filter($cols, fn ($c) => Schema::hasColumn('buku', $c)));
            if ($drop) {
                $table->dropColumn($drop);
            }
        });
    }
}
