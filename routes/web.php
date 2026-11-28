<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\MahasiswaController;
use App\Http\Controllers\AccountManagementController;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Struktur Route:
| 1. Route Utama (Redirect)
| 2. Route Resource untuk CRUD Mahasiswa (7 rute otomatis)
| 3. Route Kelola Akun (Nonaktif / Dihapus / Alumni)
| 4. Route Testing (Opsional)
|
*/

// ═══════════════════════════════════════════════════════════════════
// 1. ROUTE UTAMA
// ═══════════════════════════════════════════════════════════════════
Route::get('/', function () {
    return redirect()->route('mahasiswa.index');
})->name('home');


// ═══════════════════════════════════════════════════════════════════
// 2. ROUTE RESOURCE - CRUD MAHASISWA
// ═══════════════════════════════════════════════════════════════════
Route::get('mahasiswa/pending-deletion', [MahasiswaController::class, 'pendingDeletion'])
    ->name('mahasiswa.pending-deletion');
Route::post('mahasiswa/{id}/restore-pending', [MahasiswaController::class, 'restoreFromPending'])
    ->whereNumber('id')
    ->name('mahasiswa.restore-pending');

// Route::resource otomatis membuat 7 rute CRUD standar:
//   GET    /mahasiswa           → index()    (Tampil semua)
//   GET    /mahasiswa/create    → create()   (Form tambah)
//   POST   /mahasiswa           → store()    (Proses simpan)
//   GET    /mahasiswa/{id}      → show()     (Detail satu)
//   GET    /mahasiswa/{id}/edit → edit()     (Form edit)
//   PUT    /mahasiswa/{id}      → update()   (Proses update)
//   DELETE /mahasiswa/{id}      → destroy()  (Hapus)
Route::resource('mahasiswa', MahasiswaController::class);


// ═══════════════════════════════════════════════════════════════════
// 3. ROUTE KELOLA AKUN (Nonaktif / Dihapus / Alumni)
// ═══════════════════════════════════════════════════════════════════
Route::prefix('accounts')->name('accounts.')->group(function () {
    // Tampilkan halaman kelola akun dengan 3 tab
    Route::get('/', [AccountManagementController::class, 'index'])->name('index');

    // Detail satu akun (untuk modal/AJAX)
    Route::get('/{id}', [AccountManagementController::class, 'show'])->name('show');

    // Restore akun (reaktivasi)
    Route::post('/{id}/restore', [AccountManagementController::class, 'restore'])->name('restore');
});


// ═══════════════════════════════════════════════════════════════════
// 4. ROUTE TESTING (Opsional - bisa dihapus di production)
// ═══════════════════════════════════════════════════════════════════
Route::get('/test', function() {
    return "✅ Laravel berjalan! Server OK.";
})->name('test');


// ═══════════════════════════════════════════════════════════════════
// 5. ROUTE DEBUG (Opsional - untuk development)
// ═══════════════════════════════════════════════════════════════════
if (app()->environment('local')) {
    // Cek konfigurasi Google Workspace
    Route::get('/debug/google-config', function() {
        return response()->json([
            'admin_email_configured' => (bool) config('services.google.admin_email'),
            'domain' => config('services.google.domain'),
            'service_account_exists' => file_exists(storage_path('app/google/service-account.json')),
        ]);
    });

    // Cek semua route yang terdaftar
    Route::get('/debug/routes', function() {
        $routes = collect(app('router')->getRoutes())->map(function($route) {
            return [
                'method' => implode('|', $route->methods()),
                'uri' => $route->uri(),
                'name' => $route->getName(),
                'action' => $route->getActionName(),
            ];
        });
        return response()->json($routes);
    });
}