public function up(): void
{
    Schema::table('mahasiswas', function (Blueprint $table) {
        $table->boolean('needs_sync')->default(true)->after('updated_at');
        $table->enum('sync_status', ['pending', 'synced', 'error'])->default('pending')->after('needs_sync');
        $table->text('sync_error')->nullable()->after('sync_status');
        $table->timestamp('last_synced_at')->nullable()->after('sync_error');
    });
}

public function down(): void
{
    Schema::table('mahasiswas', function (Blueprint $table) {
        $table->dropColumn(['needs_sync', 'sync_status', 'sync_error', 'last_synced_at']);
    });
}