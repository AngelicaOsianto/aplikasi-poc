<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mahasiswas', function (Blueprint $table) {
            $table->timestamp('suspended_at')->nullable()->after('status');
            $table->timestamp('warning_sent_at')->nullable()->after('suspended_at');
            $table->timestamp('google_deleted_at')->nullable()->after('warning_sent_at');
            $table->string('suspended_reason', 255)->nullable()->after('google_deleted_at');
            $table->string('fakultas')->nullable()->after('suspended_reason');
            $table->year('angkatan')->nullable()->after('fakultas');
            $table->year('tahun_lulus')->nullable()->after('angkatan');
            $table->index(['status', 'suspended_at', 'google_deleted_at'], 'idx_lifecycle');
        });
    }

    public function down(): void
    {
        Schema::table('mahasiswas', function (Blueprint $table) {
            $table->dropIndex('idx_lifecycle');
            $table->dropColumn([
                'suspended_at', 'warning_sent_at', 'google_deleted_at',
                'suspended_reason', 'fakultas', 'angkatan', 'tahun_lulus',
            ]);
        });
    }
};