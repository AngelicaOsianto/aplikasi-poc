<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mahasiswas', function (Blueprint $table) {
            // Hanya tambah google_user_id karena kolom lain sudah ada
            if (!Schema::hasColumn('mahasiswas', 'google_user_id')) {
                $table->string('google_user_id')->nullable()->after('id');
                $table->index('google_user_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('mahasiswas', function (Blueprint $table) {
            if (Schema::hasColumn('mahasiswas', 'google_user_id')) {
                $table->dropIndex(['google_user_id']);
                $table->dropColumn(['google_user_id']);
            }
        });
    }
};