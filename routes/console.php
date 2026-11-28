<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;
use Illuminate\Foundation\Inspiring;
use App\Models\Mahasiswa;
use App\Jobs\SendDeletionReminderJob;

/*
|--------------------------------------------------------------------------
| Console Routes & Scheduler
|--------------------------------------------------------------------------
|
| File ini berisi:
| 1. Custom Artisan Commands (opsional)
| 2. Task Scheduler (cron jobs otomatis)
|
| PENTING: Agar scheduler berjalan, server WAJIB punya cron entry:
|   * * * * * cd /path-to-your-project && php artisan schedule:run >> /dev/null 2>&1
|
*/


// ═══════════════════════════════════════════════════════════════════
// 1. CUSTOM ARTISAN COMMANDS
// ═══════════════════════════════════════════════════════════════════

/**
 * Command inspiratif default Laravel (opsional, bisa dihapus)
 */
Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');


// ═══════════════════════════════════════════════════════════════════
// 2. TASK SCHEDULER
// ═══════════════════════════════════════════════════════════════════

/**
 * ─────────────────────────────────────────────────────────────────
 * PREVIEW PENDING DELETIONS (SAFE DRY RUN)
 * ─────────────────────────────────────────────────────────────────
 * Setiap hari jam 01:00 pagi
 */
Schedule::command('mahasiswa:cleanup-pending --dry-run --quiet')
    ->dailyAt('01:00')
    ->withoutOverlapping()
    ->onSuccess(function () {
        Log::info('[Scheduler] Pending deletion dry-run completed.');
    })
    ->onFailure(function () {
        Log::error('[Scheduler] Pending deletion dry-run failed.');
    });


/**
 * ─────────────────────────────────────────────────────────────────
 * KIRIM REMINDER H-3 (WARNING SEBELUM DIHAPUS)
 * ─────────────────────────────────────────────────────────────────
 * Setiap hari jam 09:00 pagi
 */
Schedule::call(function () {
    if (!config('lifecycle.reminders_enabled')) {
        Log::info('[Scheduler] Deletion reminders are disabled by configuration.');
        return;
    }

    if (in_array(config('mail.default'), ['log', 'array'], true)) {
        Log::warning('[Scheduler] Deletion reminders skipped because no delivery mail transport is configured.');
        return;
    }

    // Queue reminders for soft-deleted accounts still inside the 20-day window.
    Mahasiswa::withTrashed()
        ->whereNotNull('deleted_at')
        ->whereNotNull('google_suspended_at')
        ->whereNull('google_deleted_at')
        ->where('google_suspended_at', '<=', now()->subDays(17))
        ->whereNull('warning_sent_at')
        ->chunkById(100, function ($students) {
            foreach ($students as $student) {
                SendDeletionReminderJob::dispatch($student->id);
            }
        });
})
->dailyAt('09:00')
->name('send-deletion-reminders')
->withoutOverlapping()
->onFailure(function () {
    Log::error('[Scheduler] Deletion reminder dispatch failed.');
});


/**
 * ─────────────────────────────────────────────────────────────────
 * (OPSIONAL) HEALTH CHECK - MONITORING SISTEM
 * ─────────────────────────────────────────────────────────────────
 * Setiap 6 jam
 */
Schedule::call(function () {
    $issues = [];

    // Cek failed jobs (gunakan query builder dengan benar)
    try {
        $failedCount = DB::table('failed_jobs')->count();
        if ($failedCount > 0) {
            $issues[] = "Ada {$failedCount} failed jobs di queue";
        }

        // Cek pending jobs
        $pendingCount = DB::table('jobs')->count();
        if ($pendingCount > 100) {
            $issues[] = "Queue menumpuk: {$pendingCount} jobs pending";
        }
    } catch (\Throwable $e) {
        Log::warning('[HealthCheck] Queue check failed.', [
            'exception' => get_class($e),
            'code' => $e->getCode(),
        ]);
    }

    // Log hasil
    if (empty($issues)) {
        Log::info('[HealthCheck] ✅ Sistem sehat. Tidak ada masalah.');
    } else {
        Log::warning('[HealthCheck] ⚠️ Ditemukan masalah: ' . implode('; ', $issues));
        // TODO: Kirim notifikasi ke admin (email/Slack/WhatsApp)
    }
})
->everySixHours()
->name('health-check')
->withoutOverlapping();