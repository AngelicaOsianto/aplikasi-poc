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
}