<?php

namespace App\Jobs;

use App\Models\Mahasiswa;
use App\Services\GoogleWorkspaceService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class SuspendForDeletionJob implements ShouldQueue
{
    use Queueable, InteractsWithQueue, SerializesModels;

    public int $tries   = 5;
    public int $backoff = 60;   // 1 menit antar retry
    public int $timeout = 60;

    public function __construct(
        private readonly int $mahasiswaId
    ) {}

    /**
     * Suspend akun Google Workspace.
     *
     * Ini adalah langkah pertama dari 2 langkah penghapusan:
     * 1. SUSPEND (job ini) → akses dicabut seketika
     * 2. HARD DELETE (cron 20 hari kemudian) → akun hilang permanen
     *
     * DB record sudah di-soft-delete sebelum job ini dipanggil.
     * Job ini hanya perlu handle sisi Google.
     */
    public function handle(GoogleWorkspaceService $googleService): void
    {
        // withTrashed() karena record sudah soft-deleted di DB
        $mahasiswa = Mahasiswa::withTrashed()->findOrFail($this->mahasiswaId);

        // Guard: pastikan memang dalam pending deletion state
        if ($mahasiswa->google_suspended_at === null || !$mahasiswa->trashed()) {
            Log::warning("[SuspendForDeletion] #{$this->mahasiswaId}: State tidak valid. Skip.");
            return;
        }

        // Guard idempotent: sudah di-suspend atau dihapus sebelumnya
        if ($mahasiswa->google_deleted_at !== null) {
            Log::info("[SuspendForDeletion] #{$this->mahasiswaId}: Sudah dihapus. Skip.");
            return;
        }

        if (empty($mahasiswa->google_user_id)) {
            Log::warning("[SuspendForDeletion] #{$this->mahasiswaId}: Tidak punya google_user_id. Skip Google.");
            return;
        }

        // Suspend Google account — akses dicabut seketika
        $googleService->suspendUser($mahasiswa->google_user_id);

        Log::info("[SuspendForDeletion] ✅ #{$this->mahasiswaId} ({$mahasiswa->nim}) " .
                  "Google suspended. Jadwal hapus permanen: " .
                  $mahasiswa->google_suspended_at->addDays(20)->format('d M Y'));
    }

    public function failed(\Throwable $exception): void
    {
        Log::error("[SuspendForDeletion] ❌ Permanent fail #{$this->mahasiswaId}: " .
                   $exception->getMessage());
    }
}