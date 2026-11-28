<?php

namespace App\Services;

use Google\Client as GoogleClient;
use Google\Service\Directory;
use Google\Service\Directory\User as DirectoryUser;
use Google\Service\Directory\UserName;
use Google\Service\Exception as GoogleServiceException;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class GoogleWorkspaceService
{
    use Concerns\GoogleWorkspaceExtras;

    protected Directory $directory;
    protected string $domain;

    private const MAX_RETRIES   = 5;
    private const BASE_DELAY_MS = 1000;
    private const RETRYABLE_CODES = [429, 500, 502, 503, 504];

    public function __construct()
    {
        $client = new GoogleClient();
        $credentialsPath = config('services.google.credentials_path')
            ?: (getenv('GOOGLE_APPLICATION_CREDENTIALS') ?: storage_path('app/google/service-account.json'));
        $client->setAuthConfig($credentialsPath);
        $client->setSubject(config('services.google.admin_email'));
        $client->addScope(Directory::ADMIN_DIRECTORY_USER);

        $this->directory = new Directory($client);
        $this->domain    = config('services.google.domain', 'student.unhas.ac.id');
    }

    // ═══════════════════════════════════════════════════════════════════
    // RETRY LOGIC
    // ═══════════════════════════════════════════════════════════════════

    public function withRetry(callable $apiCall, int $maxRetries = self::MAX_RETRIES): mixed
    {
        $lastException = null;

        for ($attempt = 0; $attempt < $maxRetries; $attempt++) {
            try {
                return $apiCall();
            } catch (GoogleServiceException $e) {
                $lastException = $e;
                $code = $e->getCode();

                if ($code === 404) {
                    throw new \Exception("Resource not found: " . $e->getMessage(), 404, $e);
                }
                if ($code === 409) {
                    throw new \Exception("Resource already exists: " . $e->getMessage(), 409, $e);
                }
                if (!in_array($code, self::RETRYABLE_CODES) || $attempt >= $maxRetries - 1) {
                    throw $e;
                }
            } catch (\GuzzleHttp\Exception\ConnectException $e) {
                $lastException = $e;
                if ($attempt >= $maxRetries - 1) throw $e;
            } catch (\GuzzleHttp\Exception\RequestException $e) {
                $lastException = $e;
                $statusCode = $e->getResponse()?->getStatusCode() ?? 0;
                if (!in_array($statusCode, self::RETRYABLE_CODES) || $attempt >= $maxRetries - 1) {
                    throw $e;
                }
            }

            $baseDelay = self::BASE_DELAY_MS * (2 ** $attempt);
            $jitter    = random_int(0, (int)($baseDelay * 0.2));
            $delayMs   = $baseDelay + $jitter;

            Log::warning("Google API retry " . ($attempt + 1) . "/{$maxRetries} — delay {$delayMs}ms", [
                'exception' => $lastException !== null ? get_class($lastException) : null,
            ]);

            usleep($delayMs * 1000);
        }

        throw new RuntimeException(
            "Google API gagal setelah {$maxRetries} percobaan: " . $lastException?->getMessage(),
            0,
            $lastException
        );
    }

    // ═══════════════════════════════════════════════════════════════════
    // CHECK EMAIL EXISTS (INI YANG HILANG DI FILE ANDA!)
    // ═══════════════════════════════════════════════════════════════════

    /**
     * Cek apakah email sudah terdaftar di Google Workspace.
     *
     * @param string $email Email yang akan dicek
     * @return bool True jika email sudah ada, false jika belum
     */
    public function checkEmailExists(string $email): bool
    {
        try {
            $this->withRetry(fn() => $this->directory->users->get($email));
            return true;
        } catch (\Exception $e) {
            if ($e->getCode() === 404) return false;
            throw $e;
        }
    }

    // ═══════════════════════════════════════════════════════════════════
    // CREATE USER
    // ═══════════════════════════════════════════════════════════════════

    public function createUser(array $data): array
    {
        return $this->withRetry(function () use ($data) {
            $name = new UserName();
            $name->setGivenName($data['first_name']);
            $name->setFamilyName($data['last_name'] ?? $data['first_name']);

            $user = new DirectoryUser();
            $user->setName($name);
            $user->setPrimaryEmail($data['email']);
            $user->setPassword($data['password']);
            $user->setOrgUnitPath($data['org_unit'] ?? '/Students');
            $user->setChangePasswordAtNextLogin(true);

            $created = $this->directory->users->insert($user);

            Log::info('[Google] Akun mahasiswa berhasil dibuat.');

            return [
                'google_user_id' => $created->getId(),
                'primary_email'  => $created->getPrimaryEmail(),
            ];
        });
    }

    // ═══════════════════════════════════════════════════════════════════
    // UPDATE USER
    // ═══════════════════════════════════════════════════════════════════

    public function updateUser(string $googleUserId, array $data): bool
    {
        return $this->withRetry(function () use ($googleUserId, $data) {
            $user = new DirectoryUser();

            if (!empty($data['first_name']) || !empty($data['last_name'])) {
                $name = new UserName();
                $name->setGivenName($data['first_name'] ?? '');
                $name->setFamilyName($data['last_name'] ?? '');
                $user->setName($name);
            }

            if (array_key_exists('suspended', $data)) {
                $user->setSuspended((bool) $data['suspended']);
            }

            if (!empty($data['org_unit'])) {
                $user->setOrgUnitPath($data['org_unit']);
            }

            $this->directory->users->update($googleUserId, $user);
            return true;
        });
    }

    // ═══════════════════════════════════════════════════════════════════
    // SUSPEND USER (untuk backward compatibility)
    // ═══════════════════════════════════════════════════════════════════

    public function suspendUser(string $googleUserId): bool
    {
        return $this->withRetry(function () use ($googleUserId) {
            $user = new DirectoryUser();
            $user->setSuspended(true);
            $this->directory->users->update($googleUserId, $user);

            Log::info("[Google] User suspended: {$googleUserId}");
            return true;
        });
    }

    // ═══════════════════════════════════════════════════════════════════
    // SUSPEND + MOVE OU (untuk alumni/non-aktif)
    // ═══════════════════════════════════════════════════════════════════

    public function suspendAndMoveOU(string $googleUserId, string $ouPath = '/Alumni'): bool
    {
        return $this->withRetry(function () use ($googleUserId, $ouPath) {
            $user = new DirectoryUser();
            $user->setSuspended(true);
            $user->setOrgUnitPath($ouPath);

            $this->directory->users->update($googleUserId, $user);

            Log::info("[Google] User suspended & dipindah ke {$ouPath}: {$googleUserId}");
            return true;
        });
    }

    // ═══════════════════════════════════════════════════════════════════
    // UNSUSPEND USER (reactive email)
    // ═══════════════════════════════════════════════════════════════════

    public function unsuspendUser(string $googleUserId): bool
    {
        return $this->withRetry(function () use ($googleUserId) {
            $user = new DirectoryUser();
            $user->setSuspended(false);
            $this->directory->users->update($googleUserId, $user);

            Log::info("[Google] Akun di-reaktivasi (unsuspend): {$googleUserId}");
            return true;
        });
    }

    // ═══════════════════════════════════════════════════════════════════
    // HARD DELETE USER (PERMANEN!)
    // ═══════════════════════════════════════════════════════════════════

    public function hardDeleteUser(string $googleUserId): bool
    {
        return $this->withRetry(function () use ($googleUserId) {
            $this->directory->users->delete($googleUserId);
            Log::warning("[Google] Akun DIHAPUS dari Google Workspace: {$googleUserId}");
            return true;
        });
    }

    // ═══════════════════════════════════════════════════════════════════
    // DELETE USER (alias untuk hardDeleteUser - backward compatibility)
    // ═══════════════════════════════════════════════════════════════════

    public function deleteUser(string $googleUserId): bool
    {
        return $this->hardDeleteUser($googleUserId);
    }

    // ═══════════════════════════════════════════════════════════════════
    // CHECK STATUS USER
    // ═══════════════════════════════════════════════════════════════════

    public function isUserSuspended(string $googleUserId): ?bool
    {
        try {
            $user = $this->withRetry(fn() => $this->directory->users->get($googleUserId));
            return $user->getSuspended();
        } catch (\Exception $e) {
            if ($e->getCode() === 404) return null;
            throw $e;
        }
    }
}