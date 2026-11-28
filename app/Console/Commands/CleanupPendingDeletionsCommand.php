<?php

namespace App\Console\Commands;

use App\Models\Mahasiswa;
use App\Services\GoogleWorkspaceService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class CleanupPendingDeletionsCommand extends Command
{
    protected $signature = 'mahasiswa:cleanup-pending
                            {--dry-run   : Tampilkan daftar tanpa menghapus}
                            {--days=20   : Batas hari countdown (default: 20)}
                            {--max=100   : Batas maksimum akun per eksekusi}
                            {--throttle=500 : Jeda antar panggilan Google API (ms)}
                            {--force     : Skip konfirmasi interaktif}';

    protected $description = 'Preview pending deletions, or hard-delete after explicit enablement and confirmation.';

    public function handle(): int
    {
        $days   = (int) $this->option('days');
        $max    = (int) $this->option('max');
        $throttle = (int) $this->option('throttle');
        if ($days < 1 || $max < 1 || $throttle < 0) {
            $this->error('Options --days and --max must be positive; --throttle cannot be negative.');

            return Command::FAILURE;
        }

        $cutoff = now()->subDays($days); // google_suspended_at <= cutoff → perlu dihapus

        $this->info("🔍 Mencari akun yang google_suspended_at ≤ {$cutoff->format('d M Y H:i')} ...");

        /*
         * Query: akun dalam pending deletion yang sudah melewati batas hari.
         *
         * Tidak pakai pendingDeletion() scope langsung karena perlu tambahan
         * filter waktu. Tulis manual agar transparan.
         */
        $query = Mahasiswa::withTrashed()
            ->whereNotNull('deleted_at')
            ->whereNotNull('google_suspended_at')
            ->whereNull('google_deleted_at')
            ->where('google_suspended_at', '<=', $cutoff);

        $total = $query->count();

        if ($total === 0) {
            $this->info('✅ Tidak ada akun yang perlu dihapus.');
            return Command::SUCCESS;
        }

        $this->warn("⚠️  Ditemukan {$total} akun untuk dihapus permanen dari Google Workspace.");

        // ── Dry run: tampilkan saja tanpa hapus ──────────────────────────────
        if ($this->option('dry-run')) {
            $this->table(
                ['ID', 'NIM', 'Nama', 'Email', 'Suspended Sejak', 'Lewat Batas'],
                $query->limit(50)->get()->map(fn($m) => [
                    $m->id,
                    $m->nim,
                    $m->nama,
                    $m->email,
                    $m->google_suspended_at->format('d M Y'),
                    $m->google_suspended_at->diffForHumans(),
                ])
            );
            $this->warn('[DRY RUN] Tidak ada yang dihapus. Eksekusi permanen memerlukan AUTO_DELETE_ENABLED=true.');
            return Command::SUCCESS;
        }

        if (!config('lifecycle.auto_delete_enabled')) {
            $this->error('Permanent Google account deletion is disabled. Set AUTO_DELETE_ENABLED=true only after approval and staging verification.');
            return Command::FAILURE;
        }

        if ($total > $max) {
            $this->error("Found {$total} eligible accounts, exceeding --max={$max}; no accounts were processed.");

            return Command::FAILURE;
        }

        if (! $this->option('force')) {
            if (! $this->isInteractive()) {
                $this->error('Non-interactive deletion requires explicit --force.');

                return Command::FAILURE;
            }

            if (!$this->confirm("Lanjutkan menghapus {$total} akun dari Google Workspace?")) {
                $this->info('Dibatalkan.');
                return Command::SUCCESS;
            }
        }

        // ── Proses dalam chunk untuk hemat memori ────────────────────────────
        $deleted = 0;
        $failed  = 0;
        $googleService = app(GoogleWorkspaceService::class);

        $query->orderBy('google_suspended_at')
            ->chunkById(50, function ($batch) use ($googleService, $throttle, &$deleted, &$failed) {
                foreach ($batch as $mahasiswa) {
                    try {
                        // Hard delete dari Google Workspace
                        if (!empty($mahasiswa->google_user_id)) {
                            try {
                                $googleService->hardDeleteUser($mahasiswa->google_user_id);
                            } catch (Throwable $e) {
                                if ($e->getCode() !== 404) {
                                    throw $e;
                                }
                            }
                        }

                        // Update DB: catat kapan di-hard-delete
                        DB::transaction(function () use ($mahasiswa) {
                            Mahasiswa::withTrashed()
                                ->whereKey($mahasiswa->id)
                                ->update(['google_deleted_at' => now()]);
                        });

                        $deleted++;
                        $this->line("  Processed record ID {$mahasiswa->id}.");
                        Log::info('[Cleanup] Google account deletion processed.', [
                            'mahasiswa_id' => $mahasiswa->id,
                        ]);
                    } catch (Throwable $e) {
                        $failed++;
                        $this->error("  Failed to process record ID {$mahasiswa->id}.");
                        Log::error('[Cleanup] Google account deletion failed.', [
                            'mahasiswa_id' => $mahasiswa->id,
                            'exception' => get_class($e),
                            'code' => $e->getCode(),
                        ]);
                    }

                    if ($throttle > 0) {
                        usleep($throttle * 1000);
                    }
                }
            });

        // ── Summary ───────────────────────────────────────────────────────────
        $this->newLine();
        $this->info("📊 Selesai: ✅ {$deleted} dihapus | ❌ {$failed} gagal dari total {$total}");

        Log::info("[Cleanup] mahasiswa:cleanup-pending selesai. " .
                  "Total: {$total} | Deleted: {$deleted} | Failed: {$failed}");

        return $failed > 0 ? Command::FAILURE : Command::SUCCESS;
    }

    /**
     * Cek apakah command dijalankan secara interaktif (terminal)
     * vs automated (scheduler/cron).
     */
    private function isInteractive(): bool
    {
        return $this->input->isInteractive();
    }
}