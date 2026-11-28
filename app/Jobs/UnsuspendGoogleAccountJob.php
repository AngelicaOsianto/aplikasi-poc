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

class UnsuspendGoogleAccountJob implements ShouldQueue
{
    use Queueable, InteractsWithQueue, SerializesModels;

    public int $tries   = 5;
    public int $backoff = 30;
    public int $timeout = 60;

    public function __construct(
        private readonly int $studentId
    ) {}

    /**
     * Reactive email Google Workspace.
     *
     * Cara kerja teknis di Google Workspace:
     *   users.update(userId, { suspended: false })
     *
     * Setelah operasi ini:
     * - Mahasiswa bisa login kembali dalam hitungan menit
     * - Password tidak berubah
     * - Semua data (email, drive) tetap ada
     * - Tidak perlu setup ulang apapun
     */
    public function handle(GoogleWorkspaceService $googleService): void
    {
        $student = Mahasiswa::findOrFail($this->studentId);

        // Hanya unsuspend jika status Aktif (transisi sudah terjadi)
        if ($student->status !== 'Aktif') {
            Log::warning("[Unsuspend] Student #{$this->studentId} status bukan Aktif. Skip.");
            return;
        }

        // Cek akun Google masih ada
        if (empty($student->google_user_id) || $student->google_deleted_at !== null) {
            Log::warning("[Unsuspend] Student #{$this->studentId} tidak punya akun Google aktif. Skip.");
            return;
        }

        // Reactive: unsuspend
        $googleService->unsuspendUser($student->google_user_id);

        DB::transaction(function () use ($student) {
            $student->update([
                'suspended_at'     => null,
                'google_suspended_at' => null,
                'warning_sent_at'  => null,
                'suspended_reason' => null,
                'google_deleted_at' => null,
            ]);
        });

        Log::info("[Unsuspend] ✅ Student #{$this->studentId} ({$student->nim}) akun Google di-reaktivasi.");
    }

    public function failed(\Throwable $exception): void
    {
        Log::error("[Unsuspend] ❌ Gagal untuk Student #{$this->studentId}: " . $exception->getMessage());
    }
}