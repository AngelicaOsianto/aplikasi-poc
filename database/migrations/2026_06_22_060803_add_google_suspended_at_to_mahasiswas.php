<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mahasiswas', function (Blueprint $table) {
            // Tambah kolom google_suspended_at
            $table->timestamp('google_suspended_at')
                  ->nullable()
                  ->after('suspended_at')
                  ->comment('Kapan akun Google di-suspend (T=0 countdown 20 hari)');
        });

        // Tambah index secara TERPISAH (setelah kolom dipastikan ada)
        Schema::table('mahasiswas', function (Blueprint $table) {
            // Hanya index kolom yang PASTI ada
            $table->index(['google_suspended_at', 'google_deleted_at'], 'idx_pending_deletion');
        });
    }

    public function down(): void
    {
        Schema::table('mahasiswas', function (Blueprint $table) {
            $table->dropIndex('idx_pending_deletion');
            $table->dropColumn('google_suspended_at');
        });
    }
};