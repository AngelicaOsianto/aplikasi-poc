<?php

namespace App\Console\Commands;

use App\Services\GoogleWorkspaceService;
use Illuminate\Console\Command;
use Throwable;

/**
 * Read-only Google Workspace connectivity diagnostics.
 *
 * READ-ONLY: tidak menulis ke database dan tidak mengubah apa pun di Google.
 * Memeriksa berurutan: PHP/cURL -> file kredensial -> DNS/TCP -> satu panggilan
 * API, lalu menerjemahkan error menjadi petunjuk perbaikan.
 */
class GoogleDiagnoseCommand extends Command
{
    protected $signature = 'google:diagnose';

    protected $description = 'Diagnosa koneksi Google Workspace (read-only).';

    public function handle(): int
    {
        $this->info('1) Lingkungan PHP');
        $this->table(['Item', 'Nilai'], [
            ['PHP', PHP_VERSION],
            ['ext-curl', extension_loaded('curl') ? 'ya' : 'TIDAK ADA'],
            ['curl.cainfo', ini_get('curl.cainfo') ?: '(kosong)'],
            ['openssl.cafile', ini_get('openssl.cafile') ?: '(kosong)'],
            ['php.ini', php_ini_loaded_file() ?: '(tidak ada)'],
            ['Jam sistem (UTC)', gmdate('Y-m-d H:i:s')],
        ]);

        $this->newLine();
        $this->info('2) Konfigurasi & kredensial');
        $credPath = config('services.google.credentials_path')
            ?: (getenv('GOOGLE_APPLICATION_CREDENTIALS') ?: storage_path('app/google/service-account.json'));

        $exists = is_file($credPath);
        $json = $exists ? json_decode((string) file_get_contents($credPath), true) : null;

        $this->table(['Item', 'Nilai'], [
            ['Path kredensial dikonfigurasi', $credPath !== '' ? 'ya' : 'tidak'],
            ['File ada', $exists ? 'ya' : 'TIDAK'],
            ['JSON valid', is_array($json) ? 'ya' : 'TIDAK'],
            ['client_email tersedia', ! empty($json['client_email']) ? 'ya' : 'tidak'],
            ['client_id tersedia', ! empty($json['client_id']) ? 'ya' : 'tidak'],
            ['GOOGLE_ADMIN_EMAIL (subject) dikonfigurasi', config('services.google.admin_email') ? 'ya' : 'tidak'],
            ['Domain', config('services.google.domain') ?: '(kosong)'],
        ]);

        $this->newLine();
        $this->info('3) Jaringan (DNS + TCP 443)');
        $rows = [];
        foreach (['oauth2.googleapis.com', 'admin.googleapis.com'] as $host) {
            $ip = gethostbyname($host);
            $dnsOk = $ip !== $host;
            $tcp = 'dilewati';
            if ($dnsOk) {
                $fp = @fsockopen($host, 443, $errno, $errstr, 5);
                if ($fp) {
                    fclose($fp);
                    $tcp = 'tersambung';
                } else {
                    $tcp = 'gagal';
                }
            }
            $rows[] = [$host, $dnsOk ? 'OK' : 'GAGAL', $tcp === 'tersambung' ? 'tersambung' : $tcp];
        }
        $this->table(['Host', 'DNS', 'TCP 443'], $rows);

        $this->newLine();
        $this->info('4) Satu panggilan API read-only (users.list, 1 akun)');

        try {
            $result = app(GoogleWorkspaceService::class)->pingDirectory();
            $this->info("BERHASIL dalam {$result['ms']} ms.");

            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->error('GAGAL: ' . get_class($e) . ' (code ' . $e->getCode() . '). Detail tidak ditampilkan agar kredensial dan data akun tidak bocor.');
            $this->newLine();
            $this->warn('Petunjuk: ' . $this->hint($e));

            return self::FAILURE;
        }
    }

    private function hint(Throwable $e): string
    {
        $msg = $e->getMessage();

        return match (true) {
            str_contains($msg, 'cURL error 60:'), str_contains($msg, 'cURL error 77:')
                => 'PHP tidak menemukan sertifikat CA (sangat umum di Windows). Unduh cacert.pem dari curl.se, '
                 . 'lalu isi curl.cainfo dan openssl.cafile di php.ini (lihat jalur php.ini di atas), restart Herd/XAMPP.',
            str_contains($msg, 'cURL error 6:')
                => 'DNS gagal. Cek internet, DNS, atau pengaturan proxy/VPN kampus.',
            str_contains($msg, 'cURL error 28:'), str_contains($msg, 'timed out')
                => 'Timeout. Jaringan lambat atau diblokir firewall/proxy; coba jaringan lain.',
            str_contains($msg, 'cURL error 7:'), str_contains($msg, 'cURL error 35:')
                => 'Koneksi ditolak/diblokir. Biasanya firewall atau proxy; set HTTPS_PROXY jika kampus memakai proxy.',
            str_contains($msg, 'unauthorized_client')
                => 'Domain-wide Delegation belum mengizinkan client_id + scope ini di Admin Console '
                 . '(Security > API controls > Domain-wide delegation).',
            str_contains($msg, 'invalid_grant')
                => 'Subject (GOOGLE_ADMIN_EMAIL) bukan akun admin yang valid, atau jam komputer meleset dari waktu sebenarnya.',
            str_contains($msg, 'accessNotConfigured'), str_contains($msg, 'has not been used')
                => 'Admin SDK API belum diaktifkan di project Google Cloud pemilik service account.',
            $e->getCode() === 403, str_contains($msg, 'Not Authorized')
                => 'Akun subject tidak punya hak admin untuk membaca user, atau scope belum diotorisasi.',
            default => 'Penyebab tidak dikenali. Periksa log lokal dan pastikan tidak membagikan kredensial atau data akun.',
        };
    }
}
