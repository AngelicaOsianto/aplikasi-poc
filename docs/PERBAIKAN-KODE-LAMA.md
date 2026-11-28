# Catatan Perbaikan Kode

Temuan dan implementasi yang sudah diterapkan. Penghapusan permanen tetap dinonaktifkan secara default.

## 1. Rute pending-deletion terkena 404 (urutan rute)

`Route::resource('mahasiswa', ...)` mendaftarkan `GET /mahasiswa/{mahasiswa}`. Jika rute
`pending-deletion` didaftarkan SETELAH resource, URL `/mahasiswa/pending-deletion` ditangkap
oleh `show` dan menghasilkan 404. Rute pending deletion dan restore sekarang didaftarkan
SEBELUM resource di `routes/web.php`:

```php
Route::get('mahasiswa/pending-deletion', [MahasiswaController::class, 'pendingDeletion'])
    ->name('mahasiswa.pending-deletion');
Route::post('mahasiswa/{id}/restore-pending', [MahasiswaController::class, 'restoreFromPending'])
    ->whereNumber('id')
    ->name('mahasiswa.restore-pending');

Route::resource('mahasiswa', MahasiswaController::class); // harus SETELAH dua rute di atas
```

## 2. Statistik "kritis/peringatan" terbalik (MahasiswaController::pendingDeletion)

Kondisi lama menghitung akun yang BARU disuspend sebagai "kritis", dan "peringatan" selalu 0.
Blok `$stats` sekarang memakai batas umur akun yang benar:

```php
$stats = [
    'total'    => Mahasiswa::pendingDeletion()->count(),
    // sisa < 3 hari  = disuspend >= 17 hari lalu
    'critical' => Mahasiswa::pendingDeletion()
        ->where('google_suspended_at', '<=', now()->subDays(17))
        ->count(),
    // sisa 3 sampai 7 hari = disuspend antara 13 dan 17 hari lalu
    'warning'  => Mahasiswa::pendingDeletion()
        ->where('google_suspended_at', '>', now()->subDays(17))
        ->where('google_suspended_at', '<=', now()->subDays(13))
        ->count(),
];
```

## 3. Sisa hari salah satu hari (Carbon 3 mengembalikan float)

`diffInDays()` dapat mengembalikan pecahan pada Carbon 3. Accessor di `app/Models/Mahasiswa.php`
sekarang menghitung hari dengan pembulatan ke atas:

```php
public function getDaysUntilDeletionAttribute(): ?int
{
    if ($this->google_suspended_at === null || $this->google_deleted_at !== null) {
        return null;
    }

    $seconds = $this->google_suspended_at->copy()->addDays(20)->getTimestamp() - now()->getTimestamp();

    return max(0, (int) ceil($seconds / 86400));
}
```

## 4. Model tunggal: `Mahasiswa`

Model duplikat `Student` sudah dihapus. Controller, service restore, dan job kini memakai
`Mahasiswa` yang memetakan tabel `mahasiswas`.

- Observer lifecycle tetap terpasang pada `Mahasiswa`.
- Rute `/accounts` mengarahkan ke tab Kelola Akun pada halaman mahasiswa; tidak lagi mencari view `accounts.index` yang tidak tersedia.

## 5. Scheduler (`routes/console.php`)

Jadwal saat ini hanya menjalankan dry-run `mahasiswa:cleanup-pending`. Jangan menjadwalkan
command penghapusan permanen atau menambahkan `--force` ke scheduler:

```php
Schedule::command('mahasiswa:cleanup-pending --dry-run --quiet')
    ->dailyAt('01:00')
    ->withoutOverlapping();
```

Jadwal `alumni:export` boleh dihapus jika command-nya tidak ada.

## 6. Queue harus berjalan

`destroy()` dan observer mendorong job ke antrean. Tanpa worker, job tidak diproses.
Pastikan queue dan tabel job sudah dikonfigurasi untuk environment lokal/staging sebelum menjalankan:

```powershell
php artisan queue:work --queue=default,graduates
```
