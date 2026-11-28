<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Mahasiswa;
use Illuminate\Support\Facades\Log;
use Throwable;

class SyncGoogleUsers extends Command
{
    protected $signature = 'google:sync-users';
    protected $description = 'Sync Google Workspace users to local MySQL database';

    public function handle()
    {
        $this->info('🔄 Starting Google Workspace → MySQL Sync...');
        
        try {
            $client = new \Google_Client();
            $client->setApplicationName('Laravel-Google-Sync');
            $client->setScopes(['https://www.googleapis.com/auth/admin.directory.user.readonly']);
            $credentialsPath = config('services.google.credentials_path')
                ?: (getenv('GOOGLE_APPLICATION_CREDENTIALS') ?: storage_path('app/google/service-account.json'));
            $client->setAuthConfig($credentialsPath);
            $client->setSubject(config('services.google.admin_email'));
            
            $client->setHttpClient(new \GuzzleHttp\Client([
                'timeout' => 120,
                'connect_timeout' => 30,
            ]));

            $service = new \Google_Service_Directory($client);
            $pageToken = null;
            $totalProcessed = 0;
            $totalUpdated = 0;

            do {
                $results = $service->users->listUsers([
                    'customer' => 'my_customer',
                    'maxResults' => 300,
                    'orderBy' => 'email',
                    'projection' => 'basic',
                    'pageToken' => $pageToken,
                ]);

                $batch = [];
                foreach ($results->getUsers() as $user) {
                    try {
                        $rawLastLogin = $user->getLastLoginTime();
                        $rawCreatedAt = $user->getCreationTime();

                        // Konversi aman
                        $lastLogin = !empty($rawLastLogin) 
                            ? \Carbon\Carbon::parse($rawLastLogin)->format('Y-m-d H:i:s') 
                            : null;
                            
                        $createdAt = !empty($rawCreatedAt) 
                            ? \Carbon\Carbon::parse($rawCreatedAt)->format('Y-m-d H:i:s') 
                            : null;

                        // ✅ PENTING: Ambil google_user_id
                        $googleUserId = $user->getId();

                        $batch[] = [
                            'email' => $user->getPrimaryEmail(),
                            'nama' => $user->getName()->getFullName() ?: null,
                            'nama_depan' => $user->getName()->getGivenName() ?: null,
                            'nama_belakang' => $user->getName()->getFamilyName() ?: null,
                            'status' => $user->getSuspended() ? 'Non-Aktif' : 'Aktif',
                            'org_unit' => $user->getOrgUnitPath() ?: null,
                            'last_login' => $lastLogin,
                            'created_at_google' => $createdAt,
                            // ✅ TAMBAHKAN INI:
                            'google_user_id' => $googleUserId,
                            'sync_status' => 'synced',
                            'last_synced_at' => now(),
                            'updated_at' => now(),
                            'created_at' => $createdAt ?? now(), // Untuk insert baru
                        ];
                    } catch (Throwable $e) {
                        Log::warning('Skipped a Google directory entry during synchronization.', [
                            'exception' => get_class($e),
                            'code' => $e->getCode(),
                        ]);
                        continue;
                    }
                }

                if (!empty($batch)) {
                    // ✅ Update termasuk google_user_id
                    Mahasiswa::upsert($batch, ['email'], [
                        'nama', 'nama_depan', 'nama_belakang', 'status', 
                        'org_unit', 'last_login', 'created_at_google',
                        'google_user_id', 'sync_status', 'last_synced_at', // ← PENTING!
                        'updated_at'
                    ]);
                    
                    $totalProcessed += count($batch);
                    $this->info("✅ Processed {$totalProcessed} users...");
                }

                $pageToken = $results->getNextPageToken();
            } while ($pageToken);

            $this->newLine();
            $this->info('🎉 SYNC COMPLETE!');
            $this->info("Total: {$totalProcessed} users saved to MySQL");
            $this->info("Status: Semua akun sekarang memiliki google_user_id ✅");
            
            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->error('Google synchronization failed. Check the application log locally; do not share credentials or account data.');
            Log::error('Google synchronization failed.', [
                'exception' => get_class($e),
                'code' => $e->getCode(),
            ]);
            return self::FAILURE;
        }
    }
}