<?php

namespace App\Http\Controllers;

use App\Models\Mahasiswa;
use Illuminate\Http\Request;

class MahasiswaController extends Controller
{
    public function index(Request $request)
    {
        // 1. Query dasar ke database
        $query = Mahasiswa::query();

        // 2. Fitur Pencarian (Nama, Email, atau Unit)
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('nama', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%")
                  ->orWhere('org_unit', 'like', "%{$search}%");
            });
        }

        // 3. Filter Status (Aktif / Non-aktif)
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        // 4. Pagination (25 data per halaman) agar browser tidak lag
        $mahasiswas = $query->orderBy('nama')->paginate(25);

        // 5. Kirim ke View
        return view('mahasiswa.index', compact('mahasiswas'));
    }

    // Method STORE (Tambah Baru)
    public function store(Request $request)
    {
        $validated = $request->validate([
            'email' => 'required|email|unique:mahasiswas',
            'nama' => 'required|string',
            'status' => 'required|in:Aktif,Non-aktif',
            'org_unit' => 'nullable|string',
        ]);

        Mahasiswa::create([
            'email' => $validated['email'],
            'nama' => $validated['nama'],
            'nama_depan' => explode(' ', $validated['nama'])[0] ?? null,
            'nama_belakang' => implode(' ', array_slice(explode(' ', $validated['nama']), 1)) ?: null,
            'status' => $validated['status'],
            'org_unit' => $validated['org_unit'] ?? '/',
            'needs_sync' => true, // ← Tandai belum sync ke Google
            'sync_status' => 'pending',
        ]);

        return redirect()->route('mahasiswa.index')->with('success', 'User berhasil ditambahkan (Lokal). Siap di-sync ke Google.');
    }

    // Method UPDATE (Edit)
    public function update(Request $request, Mahasiswa $mahasiswa)
    {
        $validated = $request->validate([
            'email' => 'required|email|unique:mahasiswas,email,' . $mahasiswa->id,
            'nama' => 'required|string',
            'status' => 'required|in:Aktif,Non-aktif',
            'org_unit' => 'nullable|string',
        ]);

        $mahasiswa->update([
            'email' => $validated['email'],
            'nama' => $validated['nama'],
            'nama_depan' => explode(' ', $validated['nama'])[0] ?? null,
            'nama_belakang' => implode(' ', array_slice(explode(' ', $validated['nama']), 1)) ?: null,
            'status' => $validated['status'],
            'org_unit' => $validated['org_unit'] ?? '/',
            'needs_sync' => true, // ← Tandai perlu update di Google
            'sync_status' => 'pending',
        ]);

        return redirect()->route('mahasiswa.index')->with('success', 'Data diperbarui (Lokal). Siap di-sync ke Google.');
    }

    // Method DESTROY (Hapus)
    public function destroy(Mahasiswa $mahasiswa)
    {
        $email = $mahasiswa->email;
        $mahasiswa->delete(); // Hapus lokal
        
        // Tandai bahwa perlu dihapus di Google (opsional: buat log khusus)
        // Untuk aman, kita biarkan Google API handle delete via command terpisah nanti.
        
        return redirect()->route('mahasiswa.index')->with('success', "User {$email} dihapus dari Lokal.");
    }
}