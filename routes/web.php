<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\MahasiswaController;

// Route utama → MahasiswaController
Route::get('/', [MahasiswaController::class, 'index'])->name('mahasiswa.index');

Route::get('/test', function() {return "Laravel berjalan!";});

Route::get('/test-manual', function() {return "Laravel BERJALAN! Server OK.";});

Route::get('/debug-controller', function() {
    try {
        $controller = new \App\Http\Controllers\MahasiswaController();
        return $controller->index();
    } catch (\Exception $e) {
        return "ERROR di Controller:<br>" . $e->getMessage() . "<br><pre>" . $e->getTraceAsString() . "</pre>";
    }
});

Route::get('/test-view-sederhana', function() {
    return view('test-sederhana');
});

use App\Http\Controllers\TestMahasiswaController;

Route::get('/test-mahasiswa', [TestMahasiswaController::class, 'index']);