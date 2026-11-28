<?php

namespace App\Jobs;

use App\Mail\DeletionReminderMail;
use App\Models\Mahasiswa;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Throwable;

class SendDeletionReminderJob implements ShouldQueue, ShouldBeUnique
{
    use Queueable;

    public int $tries = 3;
    public int $backoff = 60;
    public int $uniqueFor = 86400;

    public function __construct(
        private readonly int $mahasiswaId,
    ) {}

    public function uniqueId(): string
    {
        return 'deletion-reminder:' . $this->mahasiswaId;
    }

    public function handle(): void
    {
        if (!config('lifecycle.reminders_enabled')) {
            Log::info('[DeletionReminder] Skipped because reminder delivery is disabled.');
            return;
        }

        $mahasiswa = Mahasiswa::withTrashed()->findOrFail($this->mahasiswaId);

        if (
            !$mahasiswa->trashed()
            || $mahasiswa->google_suspended_at === null
            || $mahasiswa->google_deleted_at !== null
            || $mahasiswa->warning_sent_at !== null
            || $mahasiswa->google_suspended_at->gt(now()->subDays(17))
        ) {
            return;
        }

        if (!filter_var($mahasiswa->email, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Pending-deletion record does not have a valid email address.');
        }

        if (in_array(config('mail.default'), ['log', 'array'], true)) {
            throw new RuntimeException('A delivery mail transport must be configured before sending reminders.');
        }

        Mail::to($mahasiswa->email)->send(new DeletionReminderMail(
            $mahasiswa->nama ?: 'Mahasiswa',
            $mahasiswa->google_suspended_at->copy()->addDays(20),
        ));

        $mahasiswa->forceFill(['warning_sent_at' => now()])->save();
    }

    public function failed(Throwable $exception): void
    {
        Log::error('[DeletionReminder] Mail delivery failed.', [
            'mahasiswa_id' => $this->mahasiswaId,
            'exception' => get_class($exception),
        ]);
    }
}
