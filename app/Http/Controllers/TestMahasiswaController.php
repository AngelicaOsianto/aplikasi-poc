<?php

namespace App\Http\Controllers;

class TestMahasiswaController extends Controller
{
    public function index()
    {
        // Data dummy sederhana
        $mahasiswa = [
            ['nama' => 'Budi Santoso', 'email' => 'budi@test.com'],
            ['nama' => 'Siti Aminah', 'email' => 'siti@test.com'],
        ];
        
        // Kirim ke view
        return view('mahasiswa.index', compact('mahasiswa'));
    }
}