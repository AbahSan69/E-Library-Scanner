<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class Phase1FoundationTables extends Migration
{
    public function up()
    {
        if (!Schema::hasTable('academic_years')) {
            Schema::create('academic_years', function (Blueprint $table) {
                $table->id();
                $table->string('name', 30)->unique(); // mis. 2026/2027
                $table->date('start_date');
                $table->date('end_date');
                $table->boolean('is_active')->default(false)->index();
                $table->text('notes')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('library_settings')) {
            Schema::create('library_settings', function (Blueprint $table) {
                $table->id();
                $table->string('key', 100)->unique();
                $table->text('value')->nullable();
                $table->string('type', 20)->default('string'); // string, int, bool, json
                $table->string('group', 50)->default('general')->index();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('permissions')) {
            Schema::create('permissions', function (Blueprint $table) {
                $table->id();
                $table->string('key', 60)->unique();
                $table->string('name', 120);
                $table->string('module', 60)->index();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('role_permission')) {
            Schema::create('role_permission', function (Blueprint $table) {
                $table->foreignId('role_id')->constrained('roles')->cascadeOnDelete();
                $table->foreignId('permission_id')->constrained('permissions')->cascadeOnDelete();
                $table->primary(['role_id', 'permission_id']);
            });
        }

        if (!Schema::hasTable('user_permissions')) {
            Schema::create('user_permissions', function (Blueprint $table) {
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('permission_id')->constrained('permissions')->cascadeOnDelete();
                $table->boolean('allowed')->default(true);
                $table->primary(['user_id', 'permission_id']);
            });
        }

        if (!Schema::hasTable('activity_logs')) {
            Schema::create('activity_logs', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->nullable()->index();
                $table->string('action', 80)->index();
                $table->string('subject_type', 100)->nullable();
                $table->unsignedBigInteger('subject_id')->nullable();
                $table->string('description', 255)->nullable();
                $table->json('before_summary')->nullable();
                $table->json('after_summary')->nullable();
                $table->string('ip_address', 45)->nullable();
                $table->string('user_agent', 255)->nullable();
                $table->timestamp('created_at')->useCurrent()->index();

                $table->index(['subject_type', 'subject_id']);
            });
        }

        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'must_change_password')) {
                $table->boolean('must_change_password')->default(false)->after('status');
            }
            if (!Schema::hasColumn('users', 'last_login_at')) {
                $table->timestamp('last_login_at')->nullable()->after('must_change_password');
            }
            if (!Schema::hasColumn('users', 'deactivated_at')) {
                $table->timestamp('deactivated_at')->nullable()->after('last_login_at');
            }
        });

        // Sinkronisasi kolom metode pada buku_tamu yang sudah dipakai model namun belum ada di migrasi awal
        if (Schema::hasTable('buku_tamu') && !Schema::hasColumn('buku_tamu', 'metode')) {
            Schema::table('buku_tamu', function (Blueprint $table) {
                $table->string('metode', 40)->nullable()->after('keperluan');
            });
        }
    }

    public function down()
    {
        if (Schema::hasTable('buku_tamu') && Schema::hasColumn('buku_tamu', 'metode')) {
            Schema::table('buku_tamu', function (Blueprint $table) {
                $table->dropColumn('metode');
            });
        }

        Schema::table('users', function (Blueprint $table) {
            $drop = array_filter(['must_change_password', 'last_login_at', 'deactivated_at'], fn ($c) => Schema::hasColumn('users', $c));
            if ($drop) {
                $table->dropColumn($drop);
            }
        });

        Schema::dropIfExists('activity_logs');
        Schema::dropIfExists('user_permissions');
        Schema::dropIfExists('role_permission');
        Schema::dropIfExists('permissions');
        Schema::dropIfExists('library_settings');
        Schema::dropIfExists('academic_years');
    }
}
