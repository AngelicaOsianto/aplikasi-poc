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

class ProcessAlumniJob implements ShouldQueue
{
    use Queueable, InteractsWithQueue, SerializesModels;

    public int $tries   = 5;
    public int $backoff = 60;
    public int $timeout = 120;

    public function __construct(
        private readonly int $mahasiswaId
    ) {}

    /**
     * Proses alumni — BERBEDA dari penghapusan Non-Aktif:
     *
     * Non-Aktif dihapus: suspend → tunggu 20 hari → hard delete
     * Alumni (Lulus)   : suspend → hard delete LANGSUNG (tidak ada masa tunggu)
     *
     * Urutan:
     * 1. Suspend dulu (akses dicabut seketika, sebagai safety net)
     * 2. Hard delete (akun hilang dari Google)
     * 3. Update DB: google_deleted_at, soft-delete record
     */
    public function handle(): void
    {
        if (!config('lifecycle.auto_delete_enabled')) {
            Log::warning("[ProcessAlumni] #{$this->mahasiswaId}: Permanent deletion is disabled by configuration. Skip.");
            return;
        }

        $mahasiswa = Mahasiswa::withTrashed()->findOrFail($this->mahasiswaId);

        // Guard: hanya proses alumni
        if ($mahasiswa->status !== 'Lulus') {
            Log::warning("[ProcessAlumni] #{$this->mahasiswaId}: Status bukan Lulus. Skip.");
            return;
        }

        // Guard idempotent
        if ($mahasiswa->google_deleted_at !== null) {
            Log::info("[ProcessAlumni] #{$this->mahasiswaId}: Google sudah dihapus. Skip.");
            return;
        }

        $googleService = app(GoogleWorkspaceService::class);

        if (!empty($mahasiswa->google_user_id)) {
            // Step 1: Suspend dulu (proteksi jika step 2 gagal — minimal akses sudah dicabut)
            try {
                $googleService->suspendUser($mahasiswa->google_user_id);
            } catch (\Exception $e) {
                // 404 = akun tidak ada lagi di Google, lanjut ke step 2
                if ($e->getCode() !== 404) {
                    throw $e; // Re-throw untuk trigger retry
                }
                Log::warning("[ProcessAlumni] Google account sudah tidak ada: {$mahasiswa->google_user_id}");
            }

            // Step 2: Hard delete (tidak ada masa tunggu untuk alumni)
            try {
                $googleService->hardDeleteUser($mahasiswa->google_user_id);
            } catch (\Exception $e) {
                if ($e->getCode() !== 404) {
                    throw $e;
                }
                // 404 = sudah terhapus sebelumnya, OK lanjut
            }
        } else {
            Log::warning("[ProcessAlumni] #{$this->mahasiswaId}: Tidak punya google_user_id.");
        }

        // Step 3: Update DB
        DB::transaction(function () use ($mahasiswa) {
            $mahasiswa->update([
                'google_suspended_at' => $mahasiswa->google_suspended_at ?? now(),
                'google_deleted_at'   => now(),
                'tahun_lulus'         => $mahasiswa->tahun_lulus ?? now()->year,
            ]);

            if (!$mahasiswa->trashed()) {
                $mahasiswa->delete(); // Soft-delete
            }
        });

        Log::info("[ProcessAlumni] ✅ Alumni #{$this->mahasiswaId} ({$mahasiswa->nim}) " .
                  "Google dihapus, DB soft-deleted. Tahun lulus: {$mahasiswa->tahun_lulus}");
    }

    public function failed(\Throwable $exception): void
    {
        Log::error("[ProcessAlumni] ❌ Permanent fail #{$this->mahasiswaId}: " .
                   $exception->getMessage());
    }
}