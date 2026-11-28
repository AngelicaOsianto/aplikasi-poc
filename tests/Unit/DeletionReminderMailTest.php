<?php

use App\Mail\DeletionReminderMail;
use Carbon\Carbon;
use Tests\TestCase;

uses(TestCase::class);

test('deletion reminder contains the planned date and student name', function () {
    $mail = new DeletionReminderMail(
        'Nama Contoh',
        Carbon::parse('2026-12-10'),
    );

    $mail
        ->assertHasSubject('Pengingat: jadwal penghapusan akun Google Workspace')
        ->assertSeeInHtml('Nama Contoh')
        ->assertSeeInHtml('10/12/2026');
});
