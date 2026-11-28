<?php

/*
 * Pengaman koneksi database untuk test.
 *
 * Aplikasi ini terhubung ke MySQL "data-PoC" berisi 99.000+ mahasiswa.
 * Test yang memakai RefreshDatabase menjalankan migrate:fresh, yang MENGHAPUS
 * semua tabel pada koneksi yang aktif. Berkas ini menghentikan proses test
 * sebelum itu terjadi jika koneksi test bukan sqlite in-memory.
 *
 * CARA PAKAI: require file ini dari tests/Pest.php:
 *
 *     require __DIR__ . '/Pest.guard.php';
 *
 * Pastikan phpunit.xml memuat:
 *     <env name="DB_CONNECTION" value="sqlite"/>
 *     <env name="DB_DATABASE" value=":memory:"/>
 */

$phpunitConfig = simplexml_load_file(dirname(__DIR__) . '/phpunit.xml');
$configuredEnv = [];
if ($phpunitConfig !== false) {
    foreach ($phpunitConfig->php->env as $variable) {
        $configuredEnv[(string) $variable['name']] = (string) $variable['value'];
    }
}

$resolveTestSetting = static function (string $key) use ($configuredEnv) {
    $value = $_ENV[$key] ?? $_SERVER[$key] ?? getenv($key);

    return $value === false || $value === null ? ($configuredEnv[$key] ?? null) : $value;
};

$conn = $resolveTestSetting('DB_CONNECTION');
$db = $resolveTestSetting('DB_DATABASE');

if ($conn !== 'sqlite' || $db !== ':memory:') {
    fwrite(STDERR, "\n[PENGAMAN] Test dihentikan: DB_CONNECTION=" . var_export($conn, true)
        . ", DB_DATABASE=" . var_export($db, true) . ".\n"
        . "Tambahkan ke phpunit.xml: DB_CONNECTION=sqlite dan DB_DATABASE=:memory:\n"
        . "agar test tidak menyentuh database MySQL data-PoC.\n\n");
    exit(1);
}
