<?php

namespace App\Observers;

use App\Jobs\ProcessAlumniJob;
use App\Models\Mahasiswa;
use Illuminate\Support\Facades\Log;

class StudentObserver
{
    /**
     * Dipanggil setelah record Mahasiswa berhasil di-update.
     *
     * ╔══════════════════════════════════════════════════════════════╗
     * ║  ATURAN BARU LIFECYCLE:                                     ║
     * ║                                                              ║
     * ║  Non-Aktif → TIDAK ada aksi ke Google Workspace             ║
     * ║  Aktif     → TIDAK ada aksi ke Google Workspace             ║
     * ║  Lulus     → Dispatch ProcessAlumniJob (suspend + delete)   ║
     * ║                                                              ║
     * ║  Suspend Google HANYA terjadi saat admin klik "Hapus"       ║
     * ║  di MahasiswaController::destroy(), BUKAN di sini.          ║
     * ╚══════════════════════════════════════════════════════════════╝
     */
    public function updated(Mahasiswa $mahasiswa): void
    {
        // Skip jika status tidak berubah
        if (!$mahasiswa->wasChanged('status')) {
            return;
        }

        $oldStatus = $mahasiswa->getOriginal('status');
        $newStatus = $mahasiswa->status;

        Log::info("[Observer] #{$mahasiswa->id} ({$mahasiswa->nim}): '{$oldStatus}' → '{$newStatus}'");

        match ($newStatus) {
            /*
             * NON-AKTIF: Hanya catat timestamp di DB.
             * Google Workspace TIDAK disentuh — mahasiswa masih bisa login.
             * (berbeda dari sistem lama yang langsung suspend)
             */
            'Non-Aktif' => $this->handleNonAktif($mahasiswa),

            /*
             * AKTIF (dari Non-Aktif): Reset timestamp di DB.
             * Google Workspace TIDAK disentuh — memang sudah aktif.
             */
            'Aktif' => $this->handleAktif($mahasiswa, $oldStatus),

            /*
             * LULUS: Satu-satunya transisi yang men-trigger aksi Google.
             * Dispatch ProcessAlumniJob untuk suspend + hard delete.
             */
            'Lulus' => $this->handleLulus($mahasiswa),

            default => Log::warning("[Observer] Status tidak dikenal: '{$newStatus}'"),
        };
    }

    // ─────────────────────────────────────────────────────────────────────────

    private function handleNonAktif(Mahasiswa $mahasiswa): void
    {
        // Hanya update suspended_at jika belum diisi
        // (bisa jadi sudah Non-Aktif sebelumnya, jangan overwrite)
        if ($mahasiswa->suspended_at === null) {
            // Matikan timestamps agar updated_at tidak berubah hanya karena ini
            $mahasiswa->timestamps = false;
            $mahasiswa->updateQuietly(['suspended_at' => now()]);
            $mahasiswa->timestamps = true;
        }

        Log::info("[Observer] {$mahasiswa->nim} → Non-Aktif | Google TETAP AKTIF | suspended_at dicatat.");
    }

    private function handleAktif(Mahasiswa $mahasiswa, string $oldStatus): void
    {
        // Hanya reset suspended_at jika transisi dari Non-Aktif
        if ($oldStatus === 'Non-Aktif') {
            $mahasiswa->timestamps = false;
            $mahasiswa->updateQuietly(['suspended_at' => null]);
            $mahasiswa->timestamps = true;

            Log::info("[Observer] {$mahasiswa->nim} → Aktif dari Non-Aktif | Google TETAP AKTIF | suspended_at di-reset.");
        }
    }

    private function handleLulus(Mahasiswa $mahasiswa): void
    {
        // Guard: jangan dispatch ulang jika sudah diproses
        if ($mahasiswa->google_deleted_at !== null) {
            Log::info("[Observer] {$mahasiswa->nim} Google sudah dihapus. Skip ProcessAlumniJob.");
            return;
        }

        /*
         * Delay 5 detik: memberi waktu DB transaction di controller selesai
         * commit sepenuhnya sebelum job mulai jalan dan query record ini.
         */
        ProcessAlumniJob::dispatch($mahasiswa->id)
            ->onQueue('graduates')
            ->delay(now()->addSeconds(5));

        Log::info("[Observer] {$mahasiswa->nim} → Lulus | ProcessAlumniJob dispatched ke queue 'graduates'.");
    }
}