<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\MahasiswaController;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Route resource akan otomatis membuat 7 rute CRUD standar:
| GET    /mahasiswa          → index()   (Tampil semua)
| GET    /mahasiswa/create   → create()  (Form tambah)
| POST   /mahasiswa          → store()   (Proses simpan)
| GET    /mahasiswa/{id}     → show()    (Detail satu)
| GET    /mahasiswa/{id}/edit→ edit()    (Form edit)
| PUT    /mahasiswa/{id}     → update()  (Proses update)
| DELETE /mahasiswa/{id}     → destroy() (Hapus)
|
*/

// 1. Route Utama (Redirect ke halaman mahasiswa)
Route::get('/', function () {
    return redirect()->route('mahasiswa.index');
});

// 2. Route Resource untuk CRUD Mahasiswa
Route::resource('mahasiswa', MahasiswaController::class);

// 3. Route Testing Sederhana (Opsional)
Route::get('/test', function() {
    return "Laravel berjalan! Server OK.";
});

Route::get('/mahasiswa', [MahasiswaController::class, 'index'])->name('mahasiswa.index');
Route::get('/mahasiswa/create', [MahasiswaController::class, 'create'])->name('mahasiswa.create');
Route::post('/mahasiswa', [MahasiswaController::class, 'store'])->name('mahasiswa.store');
Route::get('/mahasiswa/{mahasiswa}/edit', [MahasiswaController::class, 'edit'])->name('mahasiswa.edit');
Route::put('/mahasiswa/{mahasiswa}', [MahasiswaController::class, 'update'])->name('mahasiswa.update');
Route::delete('/mahasiswa/{mahasiswa}', [MahasiswaController::class, 'destroy'])->name('mahasiswa.destroy');
