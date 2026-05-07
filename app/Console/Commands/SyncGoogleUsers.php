<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Mahasiswa;
use Illuminate\Support\Facades\Log;

class SyncGoogleUsers extends Command
{
    protected $signature = 'google:sync-users';
    protected $description = 'Sync Google Workspace users to local MySQL database';

    public function handle()
    {
        $this->info('Starting Google Workspace → MySQL Sync...');
        
        try {
            $client = new \Google_Client();
            $client->setApplicationName('Laravel-Google-Sync');
            $client->setScopes(['https://www.googleapis.com/auth/admin.directory.user.readonly']);
            $client->setAuthConfig(storage_path('app/google/service-account.json'));
            $client->setSubject(env('GOOGLE_ADMIN_EMAIL'));
            
            $client->setHttpClient(new \GuzzleHttp\Client([
                'timeout' => 120,
                'connect_timeout' => 30,
                'verify' => false,
            ]));

            $service = new \Google_Service_Directory($client);
            $pageToken = null;
            $totalProcessed = 0;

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

                        // Konversi aman: hanya parse jika ada isinya
                        $lastLogin = !empty($rawLastLogin) 
                            ? \Carbon\Carbon::parse($rawLastLogin)->format('Y-m-d H:i:s') 
                            : null;
                            
                        $createdAt = !empty($rawCreatedAt) 
                            ? \Carbon\Carbon::parse($rawCreatedAt)->format('Y-m-d H:i:s') 
                            : null;

                        $batch[] = [
                            'email' => $user->getPrimaryEmail(),
                            'nama' => $user->getName()->getFullName() ?: null,
                            'nama_depan' => $user->getName()->getGivenName() ?: null,
                            'nama_belakang' => $user->getName()->getFamilyName() ?: null,
                            'status' => $user->getSuspended() ? 'Non-aktif' : 'Aktif',
                            'org_unit' => $user->getOrgUnitPath() ?: null,
                            'last_login' => $lastLogin,
                            'created_at_google' => $createdAt,
                            'updated_at' => now(),
                        ];
                    } catch (\Exception $e) {
                        // Skip user bermasalah agar proses tidak berhenti
                        $this->warn("Skip user {$user->getPrimaryEmail()}: " . $e->getMessage());
                        continue;
                    }
                }

                if (!empty($batch)) {
                    Mahasiswa::upsert($batch, ['email'], [
                        'nama', 'nama_depan', 'nama_belakang', 'status', 
                        'org_unit', 'last_login', 'updated_at'
                    ]);
                    $totalProcessed += count($batch);
                    $this->info("Processed {$totalProcessed} users...");
                }

                $pageToken = $results->getNextPageToken();
            } while ($pageToken);

            $this->info('SYNC COMPLETE!');
            $this->info("Total: {$totalProcessed} users saved to MySQL");
            
            return self::SUCCESS;
        } catch (\Exception $e) {
            $this->error('' . $e->getMessage());
            Log::error('GoogleSync Error: ' . $e->getMessage());
            return self::FAILURE;
        }
    }
}