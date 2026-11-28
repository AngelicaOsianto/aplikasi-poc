<?php

namespace App\Console\Commands;

use App\Models\Mahasiswa;
use App\Services\GoogleWorkspaceService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Read-only reconciliation command; it never invokes a sync or write API.
 *
 * AUDIT READ-ONLY: membandingkan seluruh akun Google Workspace dengan tabel
 * mahasiswas. Tidak menulis ke database dan tidak mengubah apa pun di Google.
 * Satu-satunya tulisan adalah file CSV laporan (opsi --csv).
 *
 * Urutan aman: jalankan dulu dengan --max-pages=2, baru tanpa batas.
 */
class AuditGoogleUsersCommand extends Command
{
    protected $signature = 'google:audit-sync
                            {--max-pages=0 : Batasi jumlah halaman Google (0 = semua). Untuk uji awal pakai 2}
                            {--query= : Filter users.list (sintaks query Directory API)}
                            {--csv : Tulis semua selisih ke storage/app/audit/*.csv}';

    protected $description = 'Audit READ-ONLY: bandingkan akun Google Workspace dengan tabel mahasiswas.';

    /** @var resource|null */
    private $csv = null;

    public function handle(GoogleWorkspaceService $google): int
    {
        $maxPages = (int) $this->option('max-pages');
        if ($maxPages < 0) {
            $this->error('Option --max-pages must be zero or a positive integer.');

            return self::FAILURE;
        }

        $query = trim((string) $this->option('query'));
        $partial = $maxPages > 0 || $query !== '';
        $completeDomainScan = ! $partial;

        // ── 1) Muat sisi lokal (satu kali, streaming dengan cursor) ─────────
        $table = (new Mahasiswa())->getTable();
        $cols = ['id', 'nim', 'email', 'google_user_id', 'status', 'deleted_at'];
        foreach (['google_deleted_at'] as $optional) {
            if (Schema::hasColumn($table, $optional)) {
                $cols[] = $optional;
            }
        }

        $byGid = [];    // google_user_id => data lokal
        $byEmail = [];  // email => google_user_id lokal ('' jika kosong)
        $noGid = [];    // email => local row without google_user_id
        $localTotal = 0;
        $dupGid = 0;

        foreach (DB::table($table)->select($cols)->orderBy('id')->cursor() as $r) {
            $localTotal++;
            $email = strtolower(trim((string) $r->email));
            $row = [
                'nim'     => (string) $r->nim,
                'email'   => $email,
                'status'  => (string) $r->status,
                'trashed' => $r->deleted_at !== null,
                'gdel'    => property_exists($r, 'google_deleted_at') && $r->google_deleted_at !== null,
            ];

            $gid = trim((string) $r->google_user_id);
            if ($gid === '') {
                $noGid[$email] = $row;
            } else {
                if (! isset($byGid[$gid])) {
                    $byGid[$gid] = [];
                } elseif (count($byGid[$gid]) === 1) {
                    $dupGid++;
                }
                $byGid[$gid][] = $row;
            }
            if ($email !== '') {
                $byEmail[$email] = $gid;
            }
        }

        $this->info("Sisi lokal dimuat: {$localTotal} baris.");

        // ── 2) Telusuri Google halaman demi halaman ─────────────────────────
        $csvPath = null;
        if ($this->option('csv')) {
            $dir = storage_path('app/audit');
            if (! is_dir($dir)) {
                if (! mkdir($dir, 0700, true) && ! is_dir($dir)) {
                    $this->error('Could not create the private audit output directory.');

                    return self::FAILURE;
                }
            }
            $csvPath = $dir . '/audit-sync_' . date('Ymd_His') . '.csv';
            $this->csv = fopen($csvPath, 'x');
            if ($this->csv === false) {
                $this->csv = null;
                $this->error('Could not create the audit CSV file.');

                return self::FAILURE;
            }
            fputcsv($this->csv, ['category', 'nim', 'local_email', 'local_google_id', 'google_id', 'google_email', 'detail']);
        }

        $c = [
            'google_total' => 0, 'matched' => 0, 'email_mismatch' => 0, 'email_conflict' => 0,
            'google_unmapped' => 0, 'suspended_but_active' => 0, 'archived_but_active' => 0,
        ];
        $googleForNoGid = [];
        $ou = [];
        $token = null;
        $page = 0;

        try {
            do {
                $page++;
                $res = $google->listUsersPage($token, $query !== '' ? $query : null);

                foreach ($res['users'] as $u) {
                    $c['google_total']++;
                    $gid = $u['id'];
                    $email = strtolower($u['email']);

                    $top = '/' . explode('/', trim($u['org_unit'], '/'))[0];
                    $ou[$top] = ($ou[$top] ?? 0) + 1;

                    if (isset($byGid[$gid])) {
                        $localRows = $byGid[$gid];
                        unset($byGid[$gid]);
                        if (count($localRows) > 1) {
                            foreach ($localRows as $duplicate) {
                                $this->out(
                                    'duplicate_local_google_id',
                                    $duplicate['nim'],
                                    $duplicate['email'],
                                    $gid,
                                    $gid,
                                    $email,
                                    'Google User ID dipakai beberapa record lokal'
                                );
                            }

                            continue;
                        }

                        $l = $localRows[0];
                        if (($byEmail[$email] ?? null) === '') {
                            $googleForNoGid[$email] = $gid;
                        }
                        if ($l['email'] === $email) {
                            $c['matched']++;
                        } else {
                            $c['email_mismatch']++;
                            $this->out('email_mismatch', $l['nim'], $l['email'], $gid, $gid, $email, 'ID sama, email berbeda');
                        }

                        $active = ! $l['trashed'] && strcasecmp($l['status'], 'Aktif') === 0;
                        if ($active && $u['suspended']) {
                            $c['suspended_but_active']++;
                            $this->out('suspended_but_active', $l['nim'], $l['email'], $gid, $gid, $email, 'DB Aktif, Google suspended');
                        }
                        if ($active && $u['archived']) {
                            $c['archived_but_active']++;
                            $this->out('archived_but_active', $l['nim'], $l['email'], $gid, $gid, $email, 'DB Aktif, Google archived');
                        }
                    } elseif (isset($byEmail[$email])) {
                        if ($byEmail[$email] !== '') {
                            $c['email_conflict']++;
                            $this->out('email_conflict', '', $email, $byEmail[$email], $gid, $email, 'Email lokal menunjuk ke Google ID lain');
                        }
                        else {
                            $googleForNoGid[$email] = $gid;
                        }
                    } else {
                        $c['google_unmapped']++;
                        $this->out('google_unmapped', '', '', '', $gid, $email, 'Ada di Google, tidak ada di database lokal');
                    }
                }

                if ($page % 10 === 0) {
                    $this->line("  halaman {$page}: {$c['google_total']} akun Google dibaca");
                }

                $token = $res['next'];
                usleep(250_000); // jaga kuota baca Google
            } while ($token && ($maxPages === 0 || $page < $maxPages));
        } catch (Throwable $e) {
            if (is_resource($this->csv)) {
                fclose($this->csv);
                $this->csv = null;
            }
            $this->error('Google read failed (' . get_class($e) . ', code ' . $e->getCode() . ').');
            $this->warn('Jalankan `php artisan google:diagnose` untuk mencari penyebabnya. Jangan bagikan kredensial atau data pribadi.');

            return self::FAILURE;
        }

        // ── 3) Analisis sisi lokal (hanya valid jika seluruh Google terbaca) ─
        $missingActive = $missingExpected = $noGidFixable = $noGidLocalOnly = null;

        if ($completeDomainScan) {
            $missingActive = $missingExpected = $noGidFixable = $noGidLocalOnly = 0;

            foreach ($byGid as $gid => $localRows) {
                foreach ($localRows as $l) {
                    $expected = $l['trashed'] || $l['gdel'] || strcasecmp($l['status'], 'Lulus') === 0;
                    if ($expected) {
                        $missingExpected++;
                    } else {
                        $missingActive++;
                        $this->out('local_missing_in_google', $l['nim'], $l['email'], $gid, '', '', 'Aktif di DB, tidak ada di Google');
                    }
                }
            }

            foreach ($noGid as $email => $l) {
                if (isset($googleForNoGid[$email])) {
                    $noGidFixable++;
                    $this->out('nogid_fixable_by_sync', $l['nim'], $l['email'], '', $googleForNoGid[$email], $l['email'], 'google:sync-users dapat mengisi ID');
                } else {
                    $noGidLocalOnly++;
                    $this->out('nogid_no_google_account', $l['nim'], $l['email'], '', '', '', 'Tanpa google_user_id dan tidak ada di Google');
                }
            }
        }

        if ($this->csv) {
            fclose($this->csv);
            $this->csv = null;
        }

        // ── 4) Laporan ───────────────────────────────────────────────────────
        $this->newLine();
        $this->info('RINGKASAN (tidak ada data yang ditulis ke database)');
        $this->table(['Kategori', 'Jumlah', 'Arti'], [
            ['Baris lokal', $localTotal, 'Total tabel mahasiswas (termasuk soft-deleted)'],
            ['Akun Google dibaca', $c['google_total'], $partial ? 'PARSIAL (filter atau batas halaman)' : 'Seluruh domain'],
            ['matched', $c['matched'], 'ID dan email cocok'],
            ['email_mismatch', $c['email_mismatch'], 'ID sama tetapi email berbeda'],
            ['email_conflict', $c['email_conflict'], 'Email lokal menunjuk ke Google ID lain'],
            ['google_unmapped', $c['google_unmapped'], 'Ada di Google, tidak ada di DB (staf/admin/uji, atau mahasiswa belum tercatat)'],
            ['suspended_but_active', $c['suspended_but_active'], 'DB Aktif tetapi Google suspended'],
            ['archived_but_active', $c['archived_but_active'], 'DB Aktif tetapi Google archived'],
            ['local_missing_in_google', $missingActive ?? 'dilewati', 'Aktif di DB tetapi tidak ada di Google'],
            ['missing (diharapkan)', $missingExpected ?? 'dilewati', 'Alumni / soft-deleted / sudah dihapus Google'],
            ['nogid_fixable_by_sync', $noGidFixable ?? 'dilewati', 'Tanpa google_user_id, tetapi ada di Google (bisa diisi sync)'],
            ['nogid_no_google_account', $noGidLocalOnly ?? 'dilewati', 'Tanpa google_user_id dan tidak ada di Google'],
            ['google_user_id ganda di lokal', $dupGid, 'Harus 0'],
        ]);

        arsort($ou);
        $this->info('Sebaran OU teratas di Google (membantu membedakan mahasiswa vs staf):');
        $this->table(['OU tingkat atas', 'Akun'], array_map(
            fn ($k, $v) => [$k, $v],
            array_keys(array_slice($ou, 0, 10, true)),
            array_slice($ou, 0, 10, true)
        ));

        if ($partial) {
            $this->warn('Mode parsial: kategori "tidak ada di Google" dilewati karena data Google belum lengkap.');
        }
        if (isset($csvPath)) {
            $this->info('Audit CSV dibuat di storage/app/audit; batasi akses karena berisi data pribadi.');
        }

        return self::SUCCESS;
    }

    private function out(string $category, string $nim, string $localEmail, string $localGid, string $googleId, string $googleEmail, string $detail): void
    {
        if ($this->csv) {
            fputcsv($this->csv, [$category, $nim, $localEmail, $localGid, $googleId, $googleEmail, $detail]);
        }
    }
}
