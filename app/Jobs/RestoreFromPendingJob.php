<?php

namespace App\Jobs;

use App\Models\Mahasiswa;
use App\Services\GoogleWorkspaceService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class RestoreFromPendingJob implements ShouldQueue
{
    use Queueable, InteractsWithQueue, SerializesModels;

    public int $tries   = 5;
    public int $backoff = 30;
    public int $timeout = 60;

    public function __construct(
        private readonly int $mahasiswaId
    ) {}

    /**
     * Batalkan penghapusan dan aktifkan kembali akun.
     *
     * Langkah:
     * 1. Unsuspend Google account (reactive email — bisa login lagi)
     * 2. Restore soft-delete di DB
     * 3. Reset semua kolom terkait penghapusan
     * 4. Set status kembali ke 'Aktif'
     */
    public function handle(GoogleWorkspaceService $googleService): void
    {
        $mahasiswa = Mahasiswa::withTrashed()->findOrFail($this->mahasiswaId);

        // Guard: harus dalam state pending deletion yang valid
        if (!$mahasiswa->can_restore) {
            Log::warning("[RestoreFromPending] #{$this->mahasiswaId}: Tidak bisa di-restore. " .
                         "can_restore = false.");
            return;
        }

        // Guard idempotent: sudah di-restore sebelumnya
        if (!$mahasiswa->trashed()) {
            Log::info("[RestoreFromPending] #{$this->mahasiswaId}: Sudah aktif. Skip.");
            return;
        }

        // Unsuspend Google account jika ada google_user_id
        if (!empty($mahasiswa->google_user_id)) {
            /*
             * Cara reactive email di Google Workspace:
             * Panggil users.update dengan { suspended: false }
             * Mahasiswa bisa login kembali dalam hitungan menit.
             * Password, email, semua data Google tetap sama.
             */
            $googleService->unsuspendUser($mahasiswa->google_user_id);
        } else {
            Log::warning("[RestoreFromPending] #{$this->mahasiswaId}: Tidak punya google_user_id. " .
                         "Hanya restore DB.");
        }

        // Restore DB dalam satu transaction
        DB::transaction(function () use ($mahasiswa) {
            // Restore soft-delete
            $mahasiswa->restore();

            // Reset semua kolom yang terkait dengan proses penghapusan
            $mahasiswa->update([
                'status'               => 'Aktif',
                'suspended_at'         => null, // Reset Non-Aktif marker
                'google_suspended_at'  => null, // Reset pending deletion marker
                'google_deleted_at'    => null,
                'suspended_reason'     => null,
            ]);
        });

        Log::info("[RestoreFromPending] ✅ #{$this->mahasiswaId} ({$mahasiswa->nim}) " .
                  "berhasil di-restore. Email: {$mahasiswa->email}");
    }

    public function failed(\Throwable $exception): void
    {
        Log::error("[RestoreFromPending] ❌ Permanent fail #{$this->mahasiswaId}: " .
                   $exception->getMessage());
    }
}