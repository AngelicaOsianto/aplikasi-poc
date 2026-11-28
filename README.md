# Aplikasi PoC Pengelolaan Akun Mahasiswa

Aplikasi Laravel ini mengelola data mahasiswa lokal dan akun Google Workspace. Database produksi harus dikonfigurasi melalui `.env`; jangan mengasumsikan database dari `.env.example` sama dengan database aktif.

## Alur sistem

1. Admin membuat atau memperbarui data mahasiswa dari halaman web.
2. Saat pembuatan mahasiswa, aplikasi membuat akun Google Workspace lalu menyimpan data dan Google User ID ke tabel `mahasiswas`.
3. Command `google:sync-users` membaca daftar pengguna Google Workspace dan melakukan upsert ke database lokal. **Command ini mengubah database lokal**; jangan jalankan untuk pemeriksaan read-only.
4. Saat admin menghapus mahasiswa melalui web, record lokal di-soft-delete dan job menjadwalkan suspend akun Google.
5. Record penghapusan menunggu 20 hari. Reminder email dijadwalkan pada hari ke-17.
6. Cleanup terjadwal saat ini hanya menjalankan dry-run. Penghapusan permanen Google tidak aktif secara default.

## Persyaratan

- PHP 8.3 atau lebih baru
- Composer
- Database yang sesuai dengan konfigurasi lingkungan
- Untuk operasi Google Workspace: service account Google Admin SDK dengan domain-wide delegation, file kredensial lokal, dan email administrator yang didelegasikan

## Setup lokal

1. Install dependency dengan `composer install`.
2. Salin `.env.example` ke `.env`, lalu isi konfigurasi database dan aplikasi.
3. Simpan service account JSON secara lokal di `storage/app/google/service-account.json`. Jangan commit file tersebut.
4. Atur `GOOGLE_ADMIN_EMAIL` ke akun admin Workspace yang didelegasikan. Atur domain bila berbeda dari nilai default di `.env.example`.
5. Jalankan migrasi **hanya pada database lokal/test yang dipastikan benar**. Jangan menjalankannya terhadap data-PoC/produksi tanpa backup dan persetujuan.
6. Jalankan aplikasi dengan `php artisan serve`.

## Konfigurasi Google Workspace

Variabel yang digunakan:

| Variabel | Kegunaan |
|---|---|
| `GOOGLE_ADMIN_EMAIL` | Admin Workspace untuk domain-wide delegation |
| `GOOGLE_DOMAIN` | Domain Workspace |
| `GOOGLE_STUDENT_DOMAIN` | Suffix email mahasiswa; fallback ke `GOOGLE_DOMAIN` |
| `GOOGLE_APPLICATION_CREDENTIALS` | Opsional: path lokal ke JSON service account |
| `storage/app/google/service-account.json` | Kredensial service account lokal; rahasia, jangan commit |

`google:sync-users` melakukan upsert ke database lokal. Validasi konfigurasi atau pemeriksaan Google harus memakai operasi baca-saja; jangan gunakan sinkronisasi sebagai audit.

Untuk pemeriksaan baca-saja, gunakan:

```text
php artisan google:diagnose
php artisan google:audit-sync --max-pages=2
```

Audit awal membaca maksimal dua halaman Google. Audit penuh (tanpa opsi `--max-pages`) membaca semua halaman dan dapat memakan waktu serta kuota API. Opsi `--query` membatasi akun yang dibaca dan hasilnya tetap dianggap parsial. Opsi `--csv` menulis identitas mahasiswa dan Google ke `storage/app/audit`; file itu diabaikan Git tetapi tetap harus dijaga aksesnya. Jangan mengirim CSV atau output berisi data pribadi melalui chat.

## Email dan queue

Reminder penghapusan dikirim ke alamat mahasiswa menggunakan mail transport Laravel. Konfigurasikan `MAIL_MAILER`, host, port, sender, dan kredensial di `.env` atau secret manager deployment. Jangan masukkan kredensial ke source control.

`MAIL_MAILER=log` atau `array` bukan transport pengiriman eksternal; reminder tidak akan ditandai terkirim dengan konfigurasi tersebut. Jalankan worker queue pada queue default agar job reminder dapat diproses:

```text
php artisan queue:work
```

`warning_sent_at` baru dicatat setelah pengiriman berhasil. Jika email gagal, job akan dicoba ulang dan kegagalan dicatat tanpa menampilkan alamat email di log.
Aktifkan pemrosesan reminder dengan `MAIL_REMINDERS_ENABLED=true` hanya setelah mail transport dan worker siap. Nilai default `false` mencegah scheduler menambahkan job ke queue sebelum konfigurasi tersedia.

## Scheduler dan penghapusan

Lihat jadwal tanpa menjalankannya:

```text
php artisan schedule:list
```

Scheduler menjalankan preview `mahasiswa:cleanup-pending --dry-run` setiap hari pukul 01:00, memproses antrean reminder pukul 09:00, dan menjalankan health check setiap enam jam. Untuk deployment, Laravel scheduler memerlukan pemanggilan `schedule:run` setiap menit.

Penghapusan permanen akun Google **tidak aktif secara default**. `AUTO_DELETE_ENABLED=false` mencegah cleanup dan pemrosesan alumni menghapus akun Google. Command cleanup juga memiliki batas maksimum 100 akun per eksekusi, memerlukan konfirmasi atau `--force` eksplisit, dan memperlakukan jadwal aktif hanya sebagai dry-run. Jangan mengubah flag ke `true` sebelum kebijakan disetujui dan alur diuji di staging.

Jangan jalankan `schedule:run`, `mahasiswa:cleanup-pending` tanpa `--dry-run`, atau `google:sync-users` pada database/akun nyata untuk validasi.

## Pengujian

Jalankan:

```text
php artisan test
```

Konfigurasi PHPUnit menggunakan SQLite in-memory. Tes tidak memerlukan database aplikasi atau Google Workspace.

## Status dan batasan integrasi

- CRUD dan sinkronisasi Google sudah memiliki implementasi, tetapi sinkronisasi belum diverifikasi menyeluruh terhadap Workspace.
- Reminder memiliki queue job; pengiriman eksternal memerlukan `MAIL_REMINDERS_ENABLED=true`, mail transport, dan worker yang dikonfigurasi.
- Auto-delete masih dry-run pada scheduler dan dijaga `AUTO_DELETE_ENABLED=false`.
- Integrasi DB/API Super Apps ditunda sampai tim terkait memberikan kontrak, skema, dan kebutuhan akses. Jangan kirim credential melalui chat atau commit.
