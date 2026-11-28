<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Mahasiswa extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'mahasiswas';

    protected $fillable = [
        'nim',
        'nama',
        'email',
        'fakultas',
        'angkatan',
        'status',                  // Aktif | Non-Aktif | Lulus
        'google_user_id',
        'suspended_at',            // Kapan status jadi Non-Aktif (DB only, Google tidak berubah)
        'google_suspended_at',     // Kapan Google account di-SUSPEND oleh aksi hapus admin
        'google_deleted_at',       // Kapan Google account di-HARD DELETE permanen
        'warning_sent_at',
        'suspended_reason',
        'tahun_lulus',
    ];

    protected $casts = [
        'suspended_at'        => 'datetime',
        'google_suspended_at' => 'datetime',
        'google_deleted_at'   => 'datetime',
        'warning_sent_at'     => 'datetime',
        'angkatan'            => 'integer',
        'tahun_lulus'         => 'integer',
    ];

    protected static function booted(): void
    {
        static::observe(\App\Observers\StudentObserver::class);
    }

    // =========================================================================
    // SCOPES
    // =========================================================================

    /**
     * Mahasiswa aktif (Google aktif, DB tidak dihapus).
     */
    public function scopeAktif($query)
    {
        return $query->where('status', 'Aktif')->whereNull('deleted_at');
    }

    /**
     * Mahasiswa Non-Aktif.
     * PENTING: Google account mereka MASIH AKTIF (tidak di-suspend).
     * suspended_at hanya timestamp kapan status berubah di DB.
     */
    public function scopeNonAktif($query)
    {
        return $query->where('status', 'Non-Aktif')->whereNull('deleted_at');
    }

    /**
     * PENDING DELETION — akun yang sudah dihapus admin dan masih dalam masa tunggu 20 hari.
     *
     * Kondisi:
     *  ✓ deleted_at   IS NOT NULL  → sudah soft-deleted di DB (admin klik hapus)
     *  ✓ google_suspended_at IS NOT NULL → Google sudah di-suspend
     *  ✓ google_deleted_at   IS NULL     → Google BELUM di-hard-delete (masih bisa restore)
     *
     * Gunakan withTrashed() karena record sudah soft-deleted.
     */
    public function scopePendingDeletion($query)
    {
        return $query
            ->withTrashed()
            ->whereNotNull('deleted_at')
            ->whereNotNull('google_suspended_at')
            ->whereNull('google_deleted_at');
    }

    /**
     * Alumni — sudah lulus, Google account sudah dihapus permanen.
     */
    public function scopeAlumni($query)
    {
        return $query->withTrashed()->where('status', 'Lulus');
    }

    // =========================================================================
    // COMPUTED ATTRIBUTES
    // =========================================================================

    /**
     * Sisa hari sebelum akun dihapus permanen dari Google.
     *
     * Dihitung dari: google_suspended_at + 20 hari - sekarang
     *
     * Return NULL jika:
     *   - Bukan dalam pending deletion
     *   - Sudah di-hard-delete
     *
     * Return 0 jika sudah lewat 20 hari (harusnya sudah dihapus oleh cron).
     */

    // =========================================================================
    // SCOPES TAMBAHAN (untuk tab Kelola Akun)
    // =========================================================================

    /**
     * Mahasiswa Non-Aktif yang MASIH BISA di-restore.
     *
     * Kondisi:
     * - status = 'Non-Aktif'
     * - Belum di-soft-delete (deleted_at IS NULL)
     * - TIDAK dalam pending deletion
     *
     * Digunakan untuk tab "Non-Aktif" di halaman Kelola Akun.
     */
    public function scopeNonAktifRestorable($query)
    {
        return $query
            ->where('status', 'Non-Aktif')
            ->whereNull('deleted_at')
            ->whereNull('google_suspended_at');
    }

    /**
     * Mahasiswa Non-Aktif yang SUDAH dihapus dari database.
     *
     * Kondisi:
     * - status = 'Non-Aktif'
     * - Sudah di-soft-delete (deleted_at IS NOT NULL)
     *
     * Digunakan untuk tab "Dihapus" di halaman Kelola Akun.
     */
    public function scopeNonAktifDeleted($query)
    {
        return $query
            ->withTrashed()
            ->where('status', 'Non-Aktif')
            ->whereNotNull('deleted_at');
    }
    public function getDaysUntilDeletionAttribute(): ?int
    {
        if ($this->google_suspended_at === null || $this->google_deleted_at !== null) {
            return null;
        }

        $secondsRemaining = $this->google_suspended_at->copy()->addDays(20)->getTimestamp()
            - now()->getTimestamp();

        return max(0, (int) ceil($secondsRemaining / 86400));
    }

    /**
     * Warna countdown untuk UI.
     * Merah < 3 hari | Kuning < 7 hari | Hijau >= 7 hari
     */
    public function getCountdownColorAttribute(): string
    {
        $days = $this->days_until_deletion;

        return match (true) {
            $days === null   => 'gray',
            $days < 3        => 'red',
            $days < 7        => 'yellow',
            default          => 'green',
        };
    }

    /**
     * Tanggal penghapusan permanen yang direncanakan.
     */
    public function getScheduledDeletionDateAttribute(): ?\Carbon\Carbon
    {
        return $this->google_suspended_at?->copy()->addDays(20);
    }

    /**
     * Apakah masih bisa di-restore dari pending deletion?
     * True jika: dalam pending deletion DAN google_deleted_at masih NULL.
     */
    public function getCanRestoreAttribute(): bool
    {
        return $this->trashed()
            && $this->google_suspended_at !== null
            && $this->google_deleted_at === null
            && $this->status !== 'Lulus'; // Alumni tidak bisa restore
    }
}