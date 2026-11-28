<?php

namespace App\Http\Controllers;

use App\Models\Mahasiswa;
use App\Services\RestoreStudentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class AccountManagementController extends Controller
{
    public function __construct(
        protected RestoreStudentService $restoreService
    ) {}

    /**
     * Halaman utama "Kelola Akun" dengan 3 tab:
     *  - Tab 1: Dinonaktifkan (Non-Aktif, masih bisa restore)
     *  - Tab 2: Dihapus       (>20 hari, akun Google sudah tidak ada)
     *  - Tab 3: Alumni        (Lulus, tidak bisa restore)
     */
    public function index(Request $request): RedirectResponse
    {
        $tab = $request->query('tab', 'nonaktif');
        if (! in_array($tab, ['nonaktif', 'deleted', 'alumni'], true)) {
            $tab = 'nonaktif';
        }

        return redirect()->route('mahasiswa.index', [
            'main_tab' => 'akun',
            'tab' => $tab,
        ]);
    }

    /**
     * Restore satu akun ke status Aktif.
     * Berlaku untuk Non-Aktif saja. Alumni diblokir.
     */
    public function restore(Request $request, int $id)
    {
        // Query withTrashed karena akun yang sudah >20 hari sudah soft-deleted
        $student = Mahasiswa::withTrashed()->findOrFail($id);

        if ($student->status === 'Lulus') {
            return back()->withErrors(['restore' => 'Alumni tidak dapat di-restore.']);
        }

        try {
            $restored = $this->restoreService->restore($student);

            Log::info("[AccountMgmt] Restore oleh admin: Student #{$id} ({$restored->nim})");

            return redirect()
                ->route('accounts.index')
                ->with('success', "Akun {$restored->nama} ({$restored->email}) berhasil di-reaktivasi.");

        } catch (\Exception $e) {
            Log::error('[AccountMgmt] Restore failed.', [
                'mahasiswa_id' => $id,
                'exception' => get_class($e),
            ]);

            return back()->withErrors(['restore' => 'Restore gagal. Silakan coba lagi atau hubungi administrator.']);
        }
    }

    /**
     * Detail satu akun (untuk modal atau halaman detail).
     */
    public function show(int $id)
    {
        $student = Mahasiswa::withTrashed()->findOrFail($id);
        return response()->json([
            'id'              => $student->id,
            'nim'             => $student->nim,
            'nama'            => $student->nama,
            'email'           => $student->email,
            'status'          => $student->status,
            'fakultas'        => $student->fakultas,
            'angkatan'        => $student->angkatan,
            'suspended_at'    => $student->google_suspended_at?->format('d M Y H:i'),
            'days_remaining'  => $student->days_until_deletion,
            'google_exists'   => $student->google_account_exists,
            'can_restore'     => $student->can_restore,
            'tahun_lulus'     => $student->tahun_lulus,
        ]);
    }
}