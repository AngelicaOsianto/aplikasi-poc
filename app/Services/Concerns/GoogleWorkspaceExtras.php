<?php

namespace App\Services\Concerns;

use Google\Service\Directory\User as DirectoryUser;
use Illuminate\Support\Facades\Log;

/**
 * Read-only directory helpers and shared Google Workspace operations.
 *
 * CARA PAKAI: di dalam class GoogleWorkspaceService tambahkan
 *
 *     use \App\Services\Concerns\GoogleWorkspaceExtras;
 *
 * Asumsi: class punya properti $this->directory (Google\Service\Directory).
 * Properti $this->domain dan method withRetry() dipakai jika ada.
 *
 * Jika class sudah punya method dengan nama yang sama (mis. suspendUser),
 * versi di class yang dipakai (aturan PHP: method class menang atas trait),
 * jadi aman ditambahkan.
 */
trait GoogleWorkspaceExtras
{
    /** Jalankan dengan retry/backoff jika withRetry() tersedia. */
    private function extrasCall(callable $fn): mixed
    {
        return method_exists($this, 'withRetry') ? $this->withRetry($fn) : $fn();
    }

    private function extrasDomain(): string
    {
        return property_exists($this, 'domain') && $this->domain
            ? $this->domain
            : (string) config('services.google.domain', 'student.unhas.ac.id');
    }

    /**
     * Suspend akun: akses dicabut seketika, data tetap ada.
     * Dipanggil oleh SuspendForDeletionJob dan ProcessAlumniJob.
     */
    public function suspendUser(string $googleUserId): bool
    {
        return $this->extrasCall(function () use ($googleUserId) {
            $user = new DirectoryUser();
            $user->setSuspended(true);

            $this->directory->users->update($googleUserId, $user);

            Log::info("[Google] User di-suspend: {$googleUserId}");

            return true;
        });
    }

    /**
     * Satu halaman users.list (READ-ONLY), untuk audit massal.
     *
     * - maxResults 500 adalah batas per halaman dari Google.
     * - 'fields' membatasi payload agar 99.000+ akun tetap ringan.
     *
     * @return array{users: array<int, array{id:string,email:string,suspended:bool,archived:bool,org_unit:string}>, next: ?string}
     */
    public function listUsersPage(?string $pageToken = null, ?string $query = null): array
    {
        $params = [
            'domain'     => $this->extrasDomain(),
            'maxResults' => 500,
            'orderBy'    => 'email',
            'fields'     => 'nextPageToken,users(id,primaryEmail,suspended,archived,orgUnitPath)',
        ];

        if ($pageToken) {
            $params['pageToken'] = $pageToken;
        }
        if ($query) {
            $params['query'] = $query;
        }

        $response = $this->extrasCall(fn () => $this->directory->users->listUsers($params));

        $users = [];
        foreach ($response->getUsers() ?? [] as $u) {
            $users[] = [
                'id'        => (string) $u->getId(),
                'email'     => (string) $u->getPrimaryEmail(),
                'suspended' => (bool) $u->getSuspended(),
                'archived'  => (bool) $u->getArchived(),
                'org_unit'  => (string) $u->getOrgUnitPath(),
            ];
        }

        return ['users' => $users, 'next' => $response->getNextPageToken()];
    }

    /**
     * Uji koneksi satu kali TANPA retry, supaya error aslinya langsung terlihat
     * (retry/backoff akan menyembunyikan penyebabnya dan membuat command lama).
     *
     * @return array{ok: bool, ms: int}
     */
    public function pingDirectory(): array
    {
        $started = microtime(true);

        $response = $this->directory->users->listUsers([
            'domain'     => $this->extrasDomain(),
            'maxResults' => 1,
            'fields'     => 'users(id)',
        ]);

        return [
            'ok' => true,
            'ms' => (int) round((microtime(true) - $started) * 1000),
        ];
    }
}
