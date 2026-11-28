<?php

namespace App\Services;

use App\Models\Mahasiswa;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class RestoreStudentService
{
    public function __construct(
        protected GoogleWorkspaceService $googleService,
        protected EmailGeneratorService  $emailService,
    ) {}

    /**
     * Restore mahasiswa ke status Aktif.
     *
     * SKENARIO A — Google account masih ada (suspended_at < 20 hari):
     *   → unsuspend akun Google (reactive email)
     *   → mahasiswa bisa login langsung
     *
     * SKENARIO B — Google account sudah dihapus (> 20 hari):
     *   → buat akun Google BARU dengan email yang sama (jika tersedia)
     *     atau email baru jika email lama sudah tidak bisa dipakai
     *   → restore soft-delete di DB
     *
     * BLOKIR Alumni — tidak bisa di-restore sama sekali.
     *
     * @throws \RuntimeException Jika alumni atau kondisi tidak valid
     */
    public function restore(Mahasiswa $student): Mahasiswa
    {
        // Guard absolut: alumni tidak bisa di-restore
        if ($student->status === 'Lulus') {
            throw new \RuntimeException(
                "Alumni tidak dapat di-restore. Status 'Lulus' bersifat final."
            );
        }

        if ($student->status === 'Aktif' && $student->suspended_at === null) {
            throw new \RuntimeException("Akun ini sudah aktif.");
        }

        return DB::transaction(function () use ($student) {
            if ($student->google_deleted_at === null && !empty($student->google_user_id)) {
                // ─── SKENARIO A: Akun Google masih ada (suspended) ───────────
                return $this->restoreViaSuspend($student);
            } else {
                // ─── SKENARIO B: Akun Google sudah dihapus ───────────────────
                return $this->restoreViaNewAccount($student);
            }
        });
    }

    /**
     * Skenario A: Unsuspend akun Google yang ada.
     * Paling cepat, tidak ada API call berat.
     */
    protected function restoreViaSuspend(Mahasiswa $student): Mahasiswa
    {
        Log::info("[Restore] Skenario A — Unsuspend: Student #{$student->id} ({$student->nim})");

        // Reactive email di Google Workspace: suspended → false
        $this->googleService->unsuspendUser($student->google_user_id);

        // Pulihkan record DB
        $student->update([
            'status'           => 'Aktif',
            'suspended_at'     => null,
            'google_suspended_at' => null,
            'warning_sent_at'  => null,
            'suspended_reason' => null,
            'google_deleted_at' => null,
        ]);

        // Restore soft-delete jika ada
        if ($student->trashed()) {
            $student->restore();
        }

        Log::info("[Restore] ✅ Skenario A selesai: {$student->email} kembali aktif.");
        return $student->fresh();
    }

    /**
     * Skenario B: Buat akun Google baru.
     * Digunakan jika akun sudah dihapus (>20 hari).
     *
     * Email dipertahankan jika masih tersedia di Google.
     * Jika tidak tersedia, generate email baru.
     */
    protected function restoreViaNewAccount(Mahasiswa $student): Mahasiswa
    {
        Log::info("[Restore] Skenario B — Buat akun baru: Student #{$student->id} ({$student->nim})");

        // Coba pertahankan email lama jika tersedia
        $email = $student->email;
        if (!$this->emailService->isAvailable($email)) {
            // Email lama tidak tersedia di Google → generate baru
            Log::warning("[Restore] Email {$email} tidak tersedia lagi. Generate email baru.");
            $email = $this->emailService->generate(
                $student->nama,
                $student->angkatan,
                $student->fakultas
            );
        }

        // Buat akun Google baru
        $result = $this->googleService->createUser([
            'email'      => $email,
            'first_name' => explode(' ', $student->nama)[0],
            'last_name'  => implode(' ', array_slice(explode(' ', $student->nama), 1)) ?: $student->nama,
            'password'   => $student->nim, // Password default = NIM
            'org_unit'   => '/Students',
        ]);

        // Update DB
        $student->update([
            'email'            => $email,
            'google_user_id'   => $result['google_user_id'],
            'status'           => 'Aktif',
            'suspended_at'     => null,
            'google_suspended_at' => null,
            'warning_sent_at'  => null,
            'suspended_reason' => null,
            'google_deleted_at' => null,
        ]);

        // Restore soft-delete
        if ($student->trashed()) {
            $student->restore();
        }

        Log::info("[Restore] ✅ Skenario B selesai: Akun baru {$email} untuk Student #{$student->id}.");
        return $student->fresh();
    }
}