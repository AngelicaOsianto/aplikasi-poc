<?php

use App\Jobs\ProcessAlumniJob;
use App\Models\Mahasiswa;
use App\Services\GoogleWorkspaceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;

uses(RefreshDatabase::class);

it('registers the pending-deletion page and restore action before resource routing', function () {
    expect(Route::has('mahasiswa.pending-deletion'))->toBeTrue()
        ->and(Route::has('mahasiswa.restore-pending'))->toBeTrue();
});

it('opens account management through the existing mahasiswa page', function () {
    $target = route('mahasiswa.index', ['main_tab' => 'akun', 'tab' => 'alumni']);

    $this->get(route('accounts.index', ['tab' => 'alumni']))
        ->assertRedirect($target);

    $this->get($target)
        ->assertOk()
        ->assertSee('Kelola Akun');
});

it('paginates filtered Google audits without modifying local records', function () {
    Mahasiswa::factory()->create(['email' => 'sample@student.unhas.ac.id']);
    $initialCount = DB::table('mahasiswas')->count();

    $this->google->shouldReceive('listUsersPage')
        ->once()
        ->with(null, 'orgUnitPath=/Students')
        ->andReturn(['users' => [], 'next' => 'next-page']);
    $this->google->shouldReceive('listUsersPage')
        ->once()
        ->with('next-page', 'orgUnitPath=/Students')
        ->andReturn(['users' => [], 'next' => null]);

    $this->artisan('google:audit-sync', ['--query' => 'orgUnitPath=/Students'])
        ->expectsOutputToContain('Mode parsial')
        ->assertExitCode(0);

    expect(DB::table('mahasiswas')->count())->toBe($initialCount);
});

/*
 * Google API tidak boleh tersentuh oleh test mana pun. Mock bersifat ketat:
 * memanggil method yang tidak diharapkan akan membuat test gagal.
 *
 * Catatan: test ini mengasumsikan kolom suspended_at, google_suspended_at,
 * google_deleted_at, tahun_lulus, dan deleted_at ada di migrasi. Jika sebuah
 * test error karena kolom tidak ada, itu artinya migrasi lifecycle belum lengkap.
 */
beforeEach(function () {
    $this->google = Mockery::mock(GoogleWorkspaceService::class);
    $this->app->instance(GoogleWorkspaceService::class, $this->google);
});

// ── Observer ────────────────────────────────────────────────────────────────

it('Non-Aktif hanya mencatat suspended_at dan tidak menyentuh Google atau queue', function () {
    Queue::fake();
    $m = Mahasiswa::factory()->create(['status' => 'Aktif']);

    $m->update(['status' => 'Non-Aktif']);

    expect($m->fresh()->suspended_at)->not->toBeNull();
    Queue::assertNothingPushed();
});

it('Non-Aktif kembali Aktif me-reset suspended_at', function () {
    $m = Mahasiswa::factory()->create(['status' => 'Non-Aktif', 'suspended_at' => now()->subDays(3)]);

    $m->update(['status' => 'Aktif']);

    expect($m->fresh()->suspended_at)->toBeNull();
});

it('Lulus mendispatch ProcessAlumniJob ke queue graduates', function () {
    Queue::fake();
    $m = Mahasiswa::factory()->create(['status' => 'Aktif']);

    $m->update(['status' => 'Lulus']);

    Queue::assertPushedOn('graduates', ProcessAlumniJob::class);
});

// ── ProcessAlumniJob ────────────────────────────────────────────────────────

it('ProcessAlumniJob: suspend, lalu hard delete, lalu soft delete di DB', function () {
    config(['lifecycle.auto_delete_enabled' => true]);
    $m = Mahasiswa::factory()->create(['status' => 'Lulus', 'google_user_id' => 'gid-123']);

    $this->google->shouldReceive('suspendUser')->once()->with('gid-123')->andReturnTrue()->ordered();
    $this->google->shouldReceive('hardDeleteUser')->once()->with('gid-123')->andReturnTrue()->ordered();

    (new ProcessAlumniJob($m->id))->handle();

    $fresh = Mahasiswa::withTrashed()->find($m->id);
    expect($fresh->trashed())->toBeTrue()
        ->and($fresh->google_deleted_at)->not->toBeNull()
        ->and($fresh->tahun_lulus)->not->toBeNull();
});

it('ProcessAlumniJob idempotent: tidak memanggil Google jika sudah dihapus', function () {
    config(['lifecycle.auto_delete_enabled' => true]);
    $m = Mahasiswa::factory()->create(['status' => 'Lulus', 'google_deleted_at' => now()]);

    $this->google->shouldNotReceive('suspendUser');
    $this->google->shouldNotReceive('hardDeleteUser');

    (new ProcessAlumniJob($m->id))->handle();

    expect(true)->toBeTrue();
});

it('ProcessAlumniJob tidak menyentuh Google atau database saat penghapusan dinonaktifkan', function () {
    config(['lifecycle.auto_delete_enabled' => false]);
    $m = Mahasiswa::factory()->create(['status' => 'Lulus', 'google_user_id' => 'gid-protected']);

    $this->google->shouldNotReceive('suspendUser');
    $this->google->shouldNotReceive('hardDeleteUser');

    (new ProcessAlumniJob($m->id))->handle();

    expect(Mahasiswa::find($m->id)->google_deleted_at)->toBeNull()
        ->and(Mahasiswa::find($m->id)->trashed())->toBeFalse();
});

// ── Model: countdown & restore ──────────────────────────────────────────────

it('menghitung sisa hari dan warna countdown (regresi bug Carbon 3)', function () {
    $m = Mahasiswa::factory()->create(['google_suspended_at' => now()->subDays(18)]);
    $m->delete();

    $m = Mahasiswa::withTrashed()->find($m->id);

    expect($m->days_until_deletion)->toBe(2)
        ->and($m->countdown_color)->toBe('red');
    expect(Mahasiswa::pendingDeletion()->count())->toBe(1);
});

it('alumni tidak pernah bisa di-restore', function () {
    $m = Mahasiswa::factory()->create(['status' => 'Lulus', 'google_suspended_at' => now()->subDays(2)]);
    $m->delete();

    expect(Mahasiswa::withTrashed()->find($m->id)->can_restore)->toBeFalse();
});

// ── Command cleanup ─────────────────────────────────────────────────────────

it('cleanup menghapus akun yang lewat masa tunggu dan menandai google_deleted_at', function () {
    config(['lifecycle.auto_delete_enabled' => true]);
    $m = Mahasiswa::factory()->create(['status' => 'Non-Aktif', 'google_user_id' => 'gid-old', 'google_suspended_at' => now()->subDays(21)]);
    $m->delete();

    $this->google->shouldReceive('hardDeleteUser')->once()->with('gid-old')->andReturnTrue();

    $this->artisan('mahasiswa:cleanup-pending', ['--force' => true, '--days' => 20, '--throttle' => 0])
        ->assertExitCode(0);

    expect(Mahasiswa::withTrashed()->find($m->id)->google_deleted_at)->not->toBeNull();
});

it('cleanup TIDAK menghapus akun yang masih dalam masa tunggu', function () {
    $m = Mahasiswa::factory()->create(['status' => 'Non-Aktif', 'google_suspended_at' => now()->subDays(5)]);
    $m->delete();

    $this->google->shouldNotReceive('hardDeleteUser');

    $this->artisan('mahasiswa:cleanup-pending', ['--force' => true, '--throttle' => 0])->assertExitCode(0);

    expect(Mahasiswa::withTrashed()->find($m->id)->google_deleted_at)->toBeNull();
});

it('cleanup tidak melakukan penghapusan saat fitur dinonaktifkan', function () {
    config(['lifecycle.auto_delete_enabled' => false]);
    $m = Mahasiswa::factory()->create([
        'status' => 'Non-Aktif',
        'google_user_id' => 'gid-protected',
        'google_suspended_at' => now()->subDays(21),
    ]);
    $m->delete();

    $this->google->shouldNotReceive('hardDeleteUser');

    $this->artisan('mahasiswa:cleanup-pending', ['--force' => true])
        ->assertExitCode(1);

    expect(Mahasiswa::withTrashed()->find($m->id)->google_deleted_at)->toBeNull();
});

it('cleanup berhenti total jika target melebihi batas pengaman --max', function () {
    config(['lifecycle.auto_delete_enabled' => true]);
    foreach (range(1, 3) as $i) {
        Mahasiswa::factory()->create(['status' => 'Non-Aktif', 'google_suspended_at' => now()->subDays(30)])->delete();
    }

    $this->google->shouldNotReceive('hardDeleteUser');

    $this->artisan('mahasiswa:cleanup-pending', ['--force' => true, '--max' => 2, '--throttle' => 0])
        ->assertExitCode(1);
});
