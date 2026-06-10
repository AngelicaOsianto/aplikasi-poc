<?php

namespace App\Services;

use Google\Client as GoogleClient;
use Google\Service\Directory;
use Google\Service\Directory\User as GoogleUser;
use Google\Service\Directory\UserName;
use Illuminate\Support\Facades\Log;

class GoogleWorkspaceService
{
    protected GoogleClient $client;
    protected Directory $service;

    public function __construct()
    {
        $this->client = new GoogleClient();
        $this->client->setAuthConfig(storage_path('app/google/service-account.json'));
        $this->client->setScopes([Directory::ADMIN_DIRECTORY_USER]);
        $this->client->setSubject(env('GOOGLE_ADMIN_EMAIL'));
        
        // Timeout agar tidak hang
        $this->client->setHttpClient(new \GuzzleHttp\Client([
            'timeout' => 30,
            'connect_timeout' => 10,
            'http_errors' => false,
        ]));
        
        $this->service = new Directory($this->client);
    }

    public function createUser(array $data): string
    {
        Log::info('Creating Google user', ['email' => $data['email']]);
        
        $user = new GoogleUser();
        $user->setPrimaryEmail($data['email']);
        
        $namaParts = $this->splitNama($data['nama']);
        $name = new UserName();
        $name->setGivenName($namaParts['first']);
        $name->setFamilyName($namaParts['last']);
        $user->setName($name);

        $password = $data['password'] ?? $this->generatePassword();
        $user->setPassword($password);
        $user->setChangePasswordAtNextLogin(true);
        
        // Handle org_unit dengan fallback
        $orgUnit = $this->sanitizeOrgUnit($data['org_unit'] ?? '/');
        $user->setOrgUnitPath($orgUnit);

        try {
            $createdUser = $this->service->users->insert($user);
            Log::info('Google user created', ['google_id' => $createdUser->getId()]);
            return $createdUser->getId();
        } catch (\Google\Service\Exception $e) {
            // Fallback ke root jika OU invalid
            if (str_contains($e->getMessage(), 'INVALID_OU_ID')) {
                Log::warning('Invalid OU, retrying with root');
                $user->setOrgUnitPath('/');
                $createdUser = $this->service->users->insert($user);
                return $createdUser->getId();
            }
            throw new \Exception('Google API Error: ' . $e->getMessage(), $e->getCode());
        }
    }

    public function updateUser(string $email, array $data): void
    {
        Log::info('Updating Google user', ['email' => $email]);
        
        try {
            $user = $this->service->users->get($email);

            if (isset($data['nama'])) {
                $namaParts = $this->splitNama($data['nama']);
                $name = new UserName();
                $name->setGivenName($namaParts['first']);
                $name->setFamilyName($namaParts['last']);
                $user->setName($name);
            }

            if (isset($data['status'])) {
                $user->setSuspended($data['status'] === 'Non-aktif');
            }

            if (isset($data['org_unit'])) {
                $orgUnit = $this->sanitizeOrgUnit($data['org_unit']);
                try {
                    $user->setOrgUnitPath($orgUnit);
                } catch (\Exception $ouError) {
                    Log::warning('Invalid OU in update, using root');
                    $user->setOrgUnitPath('/');
                }
            }

            $this->service->users->update($email, $user);
            Log::info('Google user updated', ['email' => $email]);
            
        } catch (\Google\Service\Exception $e) {
            if ($e->getCode() === 404) {
                Log::warning('User not found in Google', ['email' => $email]);
                return;
            }
            throw new \Exception('Google API Error: ' . $e->getMessage(), $e->getCode());
        }
    }

    public function deleteUser(string $email, bool $suspendOnly = true): void
    {
        Log::info('Deleting Google user', ['email' => $email, 'suspend' => $suspendOnly]);
        
        try {
            if ($suspendOnly) {
                $user = $this->service->users->get($email);
                $user->setSuspended(true);
                $this->service->users->update($email, $user);
                Log::info('Google user suspended', ['email' => $email]);
            } else {
                $this->service->users->delete($email);
                Log::info('Google user deleted', ['email' => $email]);
            }
        } catch (\Google\Service\Exception $e) {
            if ($e->getCode() === 404) {
                Log::warning('User not found in Google (already deleted?)', ['email' => $email]);
                return;
            }
            throw new \Exception('Google API Error: ' . $e->getMessage(), $e->getCode());
        }
    }

    public function emailExists(string $email): bool
    {
        try {
            $this->service->users->get($email);
            return true;
        } catch (\Google\Service\Exception $e) {
            return $e->getCode() !== 404;
        }
    }

    private function splitNama(string $nama): array
    {
        $parts = explode(' ', trim($nama), 2);
        return [
            'first' => $parts[0] ?: 'User',
            'last' => $parts[1] ?? '-',
        ];
    }

    private function generatePassword(int $length = 12): string
    {
        $chars = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKMNPQRSTUVWXYZ23456789!@#$';
        $password = '';
        for ($i = 0; $i < $length; $i++) {
            $password .= $chars[random_int(0, strlen($chars) - 1)];
        }
        return $password;
    }

    /**
     * Sanitize org_unit path untuk Google API
     */
    private function sanitizeOrgUnit(?string $orgUnit): string
    {
        if (!$orgUnit || $orgUnit === '/') {
            return '/';
        }
        // Pastikan diawali dengan /
        return strpos($orgUnit, '/') === 0 ? $orgUnit : '/' . $orgUnit;
    }
}