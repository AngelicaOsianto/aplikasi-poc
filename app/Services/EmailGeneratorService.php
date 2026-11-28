<?php

namespace App\Services;

use App\Models\Mahasiswa;
use Illuminate\Support\Facades\Log;

class EmailGeneratorService
{
    public function __construct(
        protected GoogleWorkspaceService $googleService
    ) {}

    /**
     * Generate email format UNHAS berdasarkan nama.
     *
     * FORMAT:
     * - 1 nama: {nama}.{disc}{angkatan}{fakultas}
     * - 2 nama: {nama1}{nama2}.{disc}{angkatan}{fakultas}
     * - 3+ nama: {nama1}{nama2}.{inisial_nama3+}{angkatan}{fakultas}
     *
     * CONTOH:
     * - "Budi Gunawan Yunus" → budigunawan.y23d@...
     * - "Sekar" → sekar.23d@... atau sekar.s23d@...
     * - "Sekar Riyani" → sekarriyani.23d@...
     */
    public function generate(string $nama, int $angkatan, string $fakultas): string
    {
        $domain = config('services.google.student_domain', 'student.unhas.ac.id');
        $kodeFak = $this->getFacultyCode($fakultas);
        $angkatanSuffix = substr((string)$angkatan, -2) . $kodeFak;

        $words = $this->splitName($nama);
        $baseWords = array_slice($words, 0, 2);
        $remainingWords = array_slice($words, 2);
        $basePart = implode('', $baseWords);

        $candidates = $this->buildCandidates($basePart, $remainingWords, $angkatanSuffix, $domain);

        foreach ($candidates as $candidate) {
            if ($this->isAvailable($candidate)) {
                Log::info('[EmailGen] Email mahasiswa berhasil dibuat.');
                return $candidate;
            }
        }

        // Fallback absolut: hash
        $hash = substr(md5($nama . $angkatan . microtime()), 0, 4);
        $fallback = "{$basePart}.{$hash}{$angkatanSuffix}@{$domain}";
        Log::warning('[EmailGen] Menggunakan format fallback untuk membuat email mahasiswa.');
        return $fallback;
    }

    /**
     * Bangun daftar kandidat email dengan discriminator bertahap.
     */
    protected function buildCandidates(
        string $basePart,
        array $remainingWords,
        string $angkatanSuffix,
        string $domain
    ): array {
        if (!empty($remainingWords)) {
            // 3+ nama: pakai inisial dari nama ke-3+
            $discSource = implode('', $remainingWords);
            $startLen = 1; // Minimal 1 huruf
        } else {
            // 1-2 nama: pakai base itu sendiri sebagai discriminator
            $discSource = $basePart;
            $startLen = 0; // Boleh kosong (langsung .23d)
        }

        $candidates = [];
        for ($len = $startLen; $len <= strlen($discSource); $len++) {
            $disc = substr($discSource, 0, $len);
            $candidates[] = "{$basePart}.{$disc}{$angkatanSuffix}@{$domain}";
        }

        return $candidates;
    }

    /**
     * Cek ketersediaan email di DB dan Google Workspace.
     */
    public function isAvailable(string $email): bool
    {
        // Cek DB lokal (include soft-deleted)
        if (Mahasiswa::withTrashed()->where('email', $email)->exists()) {
            return false;
        }

        // Cek Google Workspace
        try {
            return !$this->googleService->checkEmailExists($email);
        } catch (\Exception $e) {
            Log::error('[EmailGen] Gagal memeriksa ketersediaan email.', [
                'exception' => get_class($e),
            ]);
            return false;
        }
    }

    /**
     * Resolve kode fakultas dari config.
     */
    public function getFacultyCode(string $fakultas): string
    {
        $map = config('faculty.codes', []);
        $key = strtolower(trim($fakultas));

        if (isset($map[$key])) {
            return $map[$key];
        }

        // Partial match
        foreach ($map as $pattern => $code) {
            if (str_contains($key, $pattern) || str_contains($pattern, $key)) {
                return $code;
            }
        }

        return config('faculty.default_code', 'x');
    }

    /**
     * Split nama menjadi array kata (lowercase, tanpa simbol).
     */
    public function splitName(string $nama): array
    {
        $ascii = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $nama) ?: $nama;
        $clean = strtolower(preg_replace('/[^a-zA-Z\s]/', '', $ascii));

        return array_values(
            array_filter(
                explode(' ', trim($clean)),
                fn($w) => strlen($w) > 0
            )
        );
    }
}