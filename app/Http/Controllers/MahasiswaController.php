<?php

namespace App\Http\Controllers;

use App\Jobs\RestoreFromPendingJob;
use App\Jobs\SuspendForDeletionJob;
use App\Models\Mahasiswa;
use App\Services\GoogleWorkspaceService;
use App\Services\EmailGeneratorService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

class MahasiswaController extends Controller
{
    protected GoogleWorkspaceService $google;
    protected EmailGeneratorService $emailService;

    public function __construct(
        GoogleWorkspaceService $google,
        EmailGeneratorService $emailService
    ) {
        $this->google = $google;
        $this->emailService = $emailService;
    }

    // =========================================================================
    // METHOD: index() — TIDAK BERUBAH
    // =========================================================================

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): View
    {
        set_time_limit(300); // Untuk database 99k+ record

        $query = Mahasiswa::query();

        // Search filter
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('nama', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%")
                  ->orWhere('org_unit', 'like', "%{$search}%")
                  ->orWhere('nim', 'like', "%{$search}%");
            });
        }

        // Status filter
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        $mahasiswas = $query->orderBy('nama')->paginate(25);

        // Data untuk tab Kelola Akun
        $nonaktifList = Mahasiswa::nonAktifRestorable()
            ->orderBy('suspended_at')
            ->paginate(20, ['*'], 'nonaktif_page');

        $deletedList = Mahasiswa::nonAktifDeleted()
            ->orderBy('suspended_at')
            ->paginate(20, ['*'], 'deleted_page');

        $alumniList = Mahasiswa::alumni()
            ->orderByDesc('tahun_lulus')
            ->paginate(20, ['*'], 'alumni_page');

        $tab = $request->input('tab', 'nonaktif');
        if (! in_array($tab, ['nonaktif', 'deleted', 'alumni'], true)) {
            $tab = 'nonaktif';
        }
        $mainTab = $request->input('main_tab', 'mahasiswa');
        if (! in_array($mainTab, ['mahasiswa', 'akun'], true)) {
            $mainTab = 'mahasiswa';
        }

        return view('mahasiswa.index', compact(
            'mahasiswas',
            'nonaktifList',
            'deletedList',
            'alumniList',
            'tab',
            'mainTab'
        ));
    }

    // =========================================================================
    // METHOD: create() — TIDAK BERUBAH
    // =========================================================================

    /**
     * Show the form for creating a new resource.
     */
    public function create(): View
    {
        return view('mahasiswa.create');
    }

    // =========================================================================
    // METHOD: store() — TIDAK BERUBAH
    // =========================================================================

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'nim'      => 'required|unique:mahasiswas,nim',
            'nama'     => 'required|string|max:255',
            'email'    => 'nullable|email',
            'fakultas' => 'nullable|string|max:100',
            'angkatan' => 'nullable|integer|min:2000|max:2099',
            'org_unit' => 'nullable|string|max:100',
            'status'   => 'nullable|in:Aktif,Non-Aktif,Lulus',
        ]);

        DB::beginTransaction();
        try {
            // Generate email jika tidak diisi manual
            $email = $validated['email'] ?? null;
            if (empty($email) && !empty($validated['fakultas']) && !empty($validated['angkatan'])) {
                $email = $this->emailService->generate(
                    $validated['nama'],
                    (int) $validated['angkatan'],
                    $validated['fakultas']
                );
            } elseif (empty($email)) {
                // Fallback: pakai NIM sebagai email
                $domain = config('services.google.student_domain', 'student.unhas.ac.id');
                $email = strtolower($validated['nim']) . '@' . $domain;
            }

            // Cek ketersediaan email di Google
            if ($this->google->checkEmailExists($email)) {
                DB::rollBack();
                return back()
                    ->withInput()
                    ->withErrors(['email' => 'Email sudah terdaftar di Google Workspace.']);
            }

            // Buat akun Google
            $namaParts = explode(' ', $validated['nama'], 2);
            $result = $this->google->createUser([
                'email'      => $email,
                'first_name' => $namaParts[0],
                'last_name'  => $namaParts[1] ?? $namaParts[0],
                'password'   => $validated['nim'],
                'org_unit'   => $validated['org_unit'] ?? '/Students',
            ]);

            // Simpan ke database
            $mahasiswa = Mahasiswa::create([
                'nim'            => $validated['nim'],
                'nama'           => $validated['nama'],
                'email'          => $email,
                'fakultas'       => $validated['fakultas'] ?? null,
                'angkatan'       => $validated['angkatan'] ?? null,
                'org_unit'       => $validated['org_unit'] ?? null,
                'status'         => $validated['status'] ?? 'Aktif',
                'google_user_id' => $result['google_user_id'],
            ]);

            DB::commit();

            return redirect()
                ->route('mahasiswa.index')
                ->with('success', 'Mahasiswa berhasil ditambahkan.');

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('[MahasiswaController] Gagal membuat mahasiswa.', [
                'exception' => get_class($e),
            ]);
            return back()
                ->withInput()
                ->withErrors(['error' => 'Gagal membuat akun. Silakan coba lagi atau hubungi administrator.']);
        }
    }

    // =========================================================================
    // METHOD: show() — TIDAK BERUBAH
    // =========================================================================

    /**
     * Display the specified resource.
     */
    public function show(Mahasiswa $mahasiswa): View
    {
        return view('mahasiswa.show', compact('mahasiswa'));
    }

    // =========================================================================
    // METHOD: edit() — TIDAK BERUBAH
    // =========================================================================

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Mahasiswa $mahasiswa): View
    {
        return view('mahasiswa.edit', compact('mahasiswa'));
    }

    // =========================================================================
    // METHOD: update() — DIUPDATE (Logic suspend dihapus)
    // =========================================================================

    /**
     * Update the specified resource in storage.
     *
     * PERUBAHAN:
     * - Logic suspend/unsuspend Google saat status berubah DIHAPUS
     * - Karena dengan logic baru, Non-Aktif TIDAK langsung suspend Google
     * - Hanya update nama, fakultas, angkatan, org_unit, dan status di DB
     */
    public function update(Request $request, Mahasiswa $mahasiswa): RedirectResponse
    {
        $validated = $request->validate([
            'nama'     => 'required|string|max:255',
            'fakultas' => 'nullable|string|max:100',
            'angkatan' => 'nullable|integer|min:2000|max:2099',
            'org_unit' => 'nullable|string|max:100',
            'status'   => 'nullable|in:Aktif,Non-Aktif,Lulus',
        ]);

        DB::beginTransaction();
        try {
            // Update Google Workspace jika ada google_user_id
            if (!empty($mahasiswa->google_user_id)) {
                $namaParts = explode(' ', $validated['nama'], 2);
                $updateData = [
                    'first_name' => $namaParts[0],
                    'last_name'  => $namaParts[1] ?? $namaParts[0],
                ];

                // ❌ DIHAPUS: Logic suspend/unsuspend otomatis
                // Karena Non-Aktif sekarang TIDAK suspend Google

                // Hanya update org_unit jika ada perubahan
                if (!empty($validated['org_unit'])) {
                    $updateData['org_unit'] = $validated['org_unit'];
                }

                // Hanya panggil API jika ada data yang perlu diupdate
                if (count($updateData) > 0) {
                    $this->google->updateUser($mahasiswa->google_user_id, $updateData);
                }
            }

            // Update database
            $mahasiswa->update($validated);

            DB::commit();

            return redirect()
                ->route('mahasiswa.index')
                ->with('success', 'Data mahasiswa berhasil diperbarui.');

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('[MahasiswaController] Gagal memperbarui mahasiswa.', [
                'exception' => get_class($e),
            ]);
            return back()
                ->withInput()
                ->withErrors(['error' => 'Gagal memperbarui data. Silakan coba lagi atau hubungi administrator.']);
        }
    }

    // =========================================================================
    // METHOD: destroy() — DIUPDATE TOTAL
    // =========================================================================

    /**
     * Hapus mahasiswa dari sistem.
     *
     * FLOW BARU:
     * 1. Validasi: alumni tidak bisa dihapus | sudah pending tidak bisa dobel
     * 2. DB Transaction: soft-delete + set google_suspended_at
     * 3. Dispatch SuspendForDeletionJob → suspend Google (background)
     * 4. Redirect ke halaman pending deletion
     *
     * Kenapa Google suspend di background (job)?
     * → Google API bisa lambat (100–3000ms). Request HTTP tidak boleh terlalu lama.
     * → Jika API error, job akan retry otomatis. Soft-delete DB tetap aman.
     */
    public function destroy(Request $request, Mahasiswa $mahasiswa): RedirectResponse
    {
        // ── Guard 1: Alumni tidak bisa dihapus via flow ini ──────────────────
        if ($mahasiswa->status === 'Lulus') {
            return back()->withErrors([
                'delete' => 'Alumni tidak dapat dihapus. Status Lulus bersifat final.',
            ]);
        }

        // ── Guard 2: Sudah dalam pending deletion ─────────────────────────────
        if ($mahasiswa->trashed()) {
            return back()->withErrors([
                'delete' => 'Akun ini sudah dalam antrean penghapusan.',
            ]);
        }

        // ── Konfirmasi tambahan untuk keamanan (opsional) ─────────────────────
        if ($request->filled('confirm_nim') && $request->confirm_nim !== $mahasiswa->nim) {
            return back()->withErrors([
                'delete' => 'NIM konfirmasi tidak cocok. Penghapusan dibatalkan.',
            ]);
        }

        // ── Eksekusi dalam DB Transaction ─────────────────────────────────────
        DB::transaction(function () use ($mahasiswa, $request) {
            /*
             * Set google_suspended_at SEBELUM soft-delete.
             * Ini adalah T=0 untuk countdown 20 hari.
             * Cron cleanup akan menghitung dari kolom ini.
             */
            $mahasiswa->update([
                'google_suspended_at' => now(),
                'suspended_reason'    => $request->input('reason', 'Dihapus oleh admin'),
            ]);

            // Soft-delete record
            $mahasiswa->delete();
        });

        /*
         * Dispatch job untuk suspend Google.
         * Job ini berjalan di background (queue 'default').
         * Jika gagal, akan retry otomatis hingga 5 kali.
         */
        SuspendForDeletionJob::dispatch($mahasiswa->id)->onQueue('default');

        Log::info('[MahasiswaController] Permintaan penghapusan diproses; job suspend dijadwalkan.');

        return redirect()
            ->route('mahasiswa.pending-deletion')
            ->with('success',
                "Akun ditandai untuk dihapus. Penghapusan permanen dari Google dijadwalkan pada " .
                now()->addDays(20)->format('d F Y') . ". " .
                "Bisa dibatalkan sebelum tanggal tersebut."
            );
    }

    // =========================================================================
    // METHOD: pendingDeletion() — BARU
    // =========================================================================

    /**
     * Halaman "Antrean Penghapusan" — daftar akun dalam masa tunggu 20 hari.
     *
     * Menampilkan:
     * - Countdown sisa hari (dengan warna)
     * - Tanggal penghapusan permanen
     * - Tombol restore per baris
     *
     * Performance note:
     * - paginate(25) karena bisa ada banyak record
     * - Query menggunakan index idx_pending_deletion
     * - orderBy google_suspended_at ASC → yang paling urgent di atas
     */
    public function pendingDeletion(Request $request): View
    {
        set_time_limit(300); // Untuk database besar

        $search = $request->input('search');

        $pending = Mahasiswa::pendingDeletion()
            ->when($search, function ($q) use ($search) {
                $q->where(function ($inner) use ($search) {
                    $inner->where('nim', 'like', "%{$search}%")
                          ->orWhere('nama', 'like', "%{$search}%")
                          ->orWhere('email', 'like', "%{$search}%");
                });
            })
            ->orderBy('google_suspended_at', 'asc') // Yang hampir expire tampil dulu
            ->paginate(25)
            ->withQueryString();

        // Stats untuk summary card
        $stats = [
            'total'    => Mahasiswa::pendingDeletion()->count(),
            'critical' => Mahasiswa::pendingDeletion()
                            ->where('google_suspended_at', '<=', now()->subDays(17))
                            ->count(),
            'warning'  => Mahasiswa::pendingDeletion()
                            ->where('google_suspended_at', '>', now()->subDays(17))
                            ->where('google_suspended_at', '<=', now()->subDays(13))
                            ->count(),
        ];

        return view('mahasiswa.pending-deletion', compact('pending', 'stats', 'search'));
    }

    // =========================================================================
    // METHOD: restoreFromPending() — BARU
    // =========================================================================

    /**
     * Batalkan penghapusan dan aktifkan kembali akun mahasiswa.
     *
     * Hanya bisa dilakukan jika:
     * - Record masih soft-deleted
     * - google_deleted_at masih NULL (belum melewati 20 hari + cron)
     * - Status bukan 'Lulus' (alumni tidak bisa restore)
     */
    public function restoreFromPending(int $id): RedirectResponse
    {
        // withTrashed() karena record sudah soft-deleted
        $mahasiswa = Mahasiswa::withTrashed()->findOrFail($id);

        // ── Validasi ──────────────────────────────────────────────────────────
        if ($mahasiswa->status === 'Lulus') {
            return back()->withErrors([
                'restore' => 'Alumni tidak dapat di-restore. Status Lulus bersifat final.',
            ]);
        }

        if (!$mahasiswa->can_restore) {
            $reason = $mahasiswa->google_deleted_at !== null
                ? 'Akun sudah dihapus permanen dari Google (melewati batas 20 hari).'
                : 'Akun tidak dalam status antrean penghapusan.';

            return back()->withErrors(['restore' => $reason]);
        }

        // ── Dispatch restore job ───────────────────────────────────────────────
        RestoreFromPendingJob::dispatch($mahasiswa->id)->onQueue('default');

        Log::info('[MahasiswaController] Permintaan pemulihan diproses; job restore dijadwalkan.');

        return redirect()
            ->route('mahasiswa.pending-deletion')
            ->with('success',
                "Akun sedang di-restore. " .
                "Akan aktif kembali dalam beberapa menit."
            );
    }

    // =========================================================================
    // METHOD: restore() — LEGACY (untuk backward compatibility)
    // =========================================================================

    /**
     * Restore akun yang di-suspend (legacy method).
     *
     * CATATAN: Method ini dipertahankan untuk backward compatibility.
     * Untuk restore dari pending deletion, gunakan restoreFromPending().
     * Method ini hanya untuk kasus khusus di mana status berubah tapi belum soft-delete.
     */
    public function restore(int $id): RedirectResponse
    {
        $mahasiswa = Mahasiswa::withTrashed()->findOrFail($id);

        if ($mahasiswa->status === 'Lulus') {
            return back()->withErrors(['restore' => 'Alumni tidak dapat di-restore.']);
        }

        DB::beginTransaction();
        try {
            if (!empty($mahasiswa->google_user_id) && $mahasiswa->google_deleted_at === null) {
                // Unsuspend akun Google
                $this->google->unsuspendUser($mahasiswa->google_user_id);
            }

            $mahasiswa->update([
                'status'            => 'Aktif',
                'suspended_at'      => null,
                'warning_sent_at'   => null,
                'suspended_reason'  => null,
                'google_deleted_at' => null,
            ]);

            if ($mahasiswa->trashed()) {
                $mahasiswa->restore();
            }

            DB::commit();

            return redirect()
                ->route('mahasiswa.index')
                ->with('success', 'Akun mahasiswa berhasil diaktifkan kembali.');

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('[MahasiswaController] Gagal memulihkan mahasiswa.', [
                'exception' => get_class($e),
            ]);
            return back()->withErrors([
                'restore' => 'Gagal memulihkan akun. Silakan coba lagi atau hubungi administrator.',
            ]);
        }
    }
}