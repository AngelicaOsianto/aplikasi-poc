<?php

namespace App\Mail;

use Carbon\CarbonInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class DeletionReminderMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly string $studentName,
        public readonly CarbonInterface $scheduledDeletionAt,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Pengingat: jadwal penghapusan akun Google Workspace',
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.deletion-reminder',
            with: [
                'studentName' => $this->studentName,
                'scheduledDeletionAt' => $this->scheduledDeletionAt,
            ],
        );
    }

    public function attachments(): array
    {
        return [];
    }
}
