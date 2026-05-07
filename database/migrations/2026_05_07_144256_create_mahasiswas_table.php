<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('mahasiswas', function (Blueprint $table) {
            $table->id();
            $table->string('email')->unique();
            $table->string('nama')->nullable();
            $table->string('nama_depan')->nullable();
            $table->string('nama_belakang')->nullable();
            $table->string('status')->default('Aktif');
            $table->string('org_unit')->nullable();
            $table->datetime('last_login')->nullable();
            $table->datetime('created_at_google')->nullable();
            $table->timestamps();

            // Index agar pencarian & filter cepat
            $table->index(['status', 'org_unit']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('mahasiswas');
    }
};
