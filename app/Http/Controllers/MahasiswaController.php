<?php

namespace App\Http\Controllers;

use App\Models\Mahasiswa;
use App\Services\GoogleWorkspaceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class MahasiswaController extends Controller
{
    protected GoogleWorkspaceService $google;

    public function __construct()
    {
        $this->google = new GoogleWorkspaceService();
    }

    public function index(Request $request)
    {
        $query = Mahasiswa::query();

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('nama', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%");
            });
        }

        if ($request->filled('status') && $request->status !== 'all') {
            $query->where('status', $request->status);
        }

        $mahasiswas = $query->orderBy('nama')->paginate(25)->withQueryString();
        
        return view('mahasiswa.index', compact('mahasiswas'));
    }

    public function create()
    {
        return view('mahasiswa.create');
    }

    public function store(Request $request)
    {
        Log::info('=== STORE REQUEST START ===', [
            'email' => $request->email,
            'nama' => $request->nama,
        ]);

        $validated = $request->validate([
            'email' => 'required|email|unique:mahasiswas,email',
            'nama' => 'required|string|max:255',
            'status' => 'required|in:Aktif,Non-aktif',
            'org_unit' => 'nullable|string|max:255',
        ]);

        try {
            if ($this->google->emailExists($validated['email'])) {
                return back()->withErrors(['email' => 'Email sudah terdaftar di Google Workspace!'])->withInput();
            }
        } catch (\Exception $e) {
            Log::warning('Google email check failed: ' . $e->getMessage());
        }

        DB::beginTransaction();
        
        try {
            $mahasiswa = Mahasiswa::create([
                'email' => $validated['email'],
                'nama' => $validated['nama'],
                'nama_depan' => explode(' ', $validated['nama'])[0],
                'nama_belakang' => implode(' ', array_slice(explode(' ', $validated['nama']), 1)) ?: null,
                'status' => $validated['status'],
                'org_unit' => $validated['org_unit'] ?? '/',
                'sync_status' => 'pending',
            ]);

            $googleUserId = $this->google->createUser([
                'email' => $validated['email'],
                'nama' => $validated['nama'],
                'password' => null,
                'org_unit' => $validated['org_unit'] ?? '/',
            ]);

            $mahasiswa->update([
                'google_user_id' => $googleUserId,
                'sync_status' => 'synced',
                'last_synced_at' => now(),
            ]);

            DB::commit();
            Log::info('=== STORE SUCCESS ===', ['email' => $validated['email']]);

            return redirect()->route('mahasiswa.index')
                ->with('success', '✅ Mahasiswa berhasil ditambahkan & akun Google dibuat!');

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('=== STORE FAILED ===', [
                'message' => $e->getMessage(),
                'email' => $validated['email'] ?? 'unknown',
            ]);
            
            return back()->withErrors(['error' => 'Gagal: ' . $e->getMessage()])->withInput();
        }
    }

    public function edit(Mahasiswa $mahasiswa)
    {
        return view('mahasiswa.edit', compact('mahasiswa'));
    }

    public function update(Request $request, Mahasiswa $mahasiswa)
    {
        Log::info('=== UPDATE START ===', [
            'id' => $mahasiswa->id,
            'old_nama' => $mahasiswa->nama,
            'new_nama' => $request->nama,
        ]);

        $validated = $request->validate([
            'email' => 'required|email|unique:mahasiswas,email,' . $mahasiswa->id,
            'nama' => 'required|string|max:255',
            'status' => 'required|in:Aktif,Non-aktif',
            'org_unit' => 'nullable|string|max:255',
        ]);

        if ($validated['email'] !== $mahasiswa->email) {
            return back()->withErrors(['email' => 'Email tidak dapat diubah'])->withInput();
        }

        try {
            $mahasiswa->update([
                'nama' => $validated['nama'],
                'nama_depan' => explode(' ', $validated['nama'])[0],
                'nama_belakang' => implode(' ', array_slice(explode(' ', $validated['nama']), 1)) ?: null,
                'status' => $validated['status'],
                'org_unit' => $validated['org_unit'] ?? '/',
            ]);

            Log::info('✅ Database updated', ['nama' => $mahasiswa->nama]);

            if ($mahasiswa->google_user_id) {
                try {
                    Log::info('🔄 Syncing to Google...');
                    $this->google->updateUser($mahasiswa->email, [
                        'nama' => $validated['nama'],
                        'status' => $validated['status'],
                        'org_unit' => $validated['org_unit'] ?? '/',
                    ]);
                    
                    $mahasiswa->update(['last_synced_at' => now()]);
                    Log::info('✅ Google synced');
                    
                    $message = '✅ Data berhasil diupdate & disinkron ke Google!';
                } catch (\Exception $googleError) {
                    Log::error('❌ Google sync failed: ' . $googleError->getMessage());
                    $message = '⚠️ Data tersimpan di database, tapi gagal sync ke Google: ' . $googleError->getMessage();
                }
            } else {
                Log::warning('⚠️ No google_user_id, skip Google sync');
                $message = '✅ Data tersimpan (lokal saja - belum tersinkron Google)';
            }

            return redirect()->route('mahasiswa.index')
                ->with('success', $message);

        } catch (\Exception $e) {
            Log::error('=== UPDATE FAILED ===', ['error' => $e->getMessage()]);
            return back()->withErrors(['error' => 'Gagal update database: ' . $e->getMessage()])->withInput();
        }
    }

    public function destroy(Mahasiswa $mahasiswa)
    {
        Log::info('=== DELETE REQUEST START ===', [
            'id' => $mahasiswa->id,
            'email' => $mahasiswa->email,
            'has_google_id' => $mahasiswa->google_user_id ? 'YES' : 'NO',
        ]);

        DB::beginTransaction();

        try {
            if ($mahasiswa->google_user_id) {
                Log::info('Suspending Google user...', ['email' => $mahasiswa->email]);
                $this->google->deleteUser($mahasiswa->email, true);
                Log::info('Google user suspended');
            } else {
                Log::warning('No google_user_id, skipping Google suspend');
            }

            $mahasiswa->delete();

            DB::commit();
            Log::info('=== DELETE SUCCESS ===');

            $message = $mahasiswa->google_user_id 
                ? '✅ Akun di-suspend di Google & dihapus dari database!'
                : '⚠️ Akun dihapus dari database (tidak ada google_user_id, skip Google suspend)';

            return redirect()->route('mahasiswa.index')
                ->with('success', $message);

        } catch (\Exception $e) {
            DB::rollBack();
            
            Log::error('=== DELETE FAILED ===', [
                'message' => $e->getMessage(),
                'email' => $mahasiswa->email,
            ]);
            
            return back()->withErrors(['error' => 'Gagal hapus: ' . $e->getMessage()]);
        }
    }
} // ← ✅ INI PENUTUP CLASS YANG WAJIB ADA