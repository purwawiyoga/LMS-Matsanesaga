# GarudaCBT Integration Operations & Recovery Guide

Dokumen ini memandu instalasi, konfigurasi, migrasi aditif, penjadwalan cron outbox, diagnostik, dan pemulihan operasional pada **GarudaCBT (`garudacbt`)** yang terintegrasi dengan **Laravel Workspace (`app`)**.

> **Referensi Pendamping:** Panduan sisi Laravel Workspace (manajemen periode/jadwal, penugasan guru CBT, resolusi konflik NISN, penutupan penilaian, dan rilis nilai resmi) tersedia pada `app/docs/cbt-integration.md`.

---

## 1. Arsitektur & Batasan Extension Point

### 1.1 Zero-Edit File Terobfuskasi & Plain-PHP Extension Points

Integrasi dibangun sepenuhnya di luar 67 controller/model bawaan yang terobfuskasi menggunakan komponen plain-PHP berikut:

| Komponen | Lokasi File | Peran |
|---|---|---|
| Konfigurasi & Hardening | `application/config/config.php`, `application/config/integration.php`, `application/config/hooks.php` | Mengaktifkan hooks (`enable_hooks = TRUE`), cookie HttpOnly/Secure/SameSite, pengecualian CSRF `integration_api/.*`, serta eksternalisasi secret & `encryption_key`. |
| Library Klien & Verifikasi HMAC | `application/libraries/Integration_client.php` | Menandatangani panggilan keluar ke Workspace (`consumeSsoTicket`, `sendResult`) dan memverifikasi request HMAC masuk + anti-replay `integration_nonces`. |
| Model Integrasi | `application/models/Integration_model.php` | Sinkronisasi idempoten `syncMaster`, `syncEvent`, `renameClass`, `deactivateEvent`, manajemen tautan siswa/guru/event (termasuk tautan manual `garuda_entity_id` / `GARUDA-{id}`), pencatatan `integration_cbt_attempts` (UUIDv4), arsip sebelum reset (+ antrean `reset_archived`), outbox transaksi, backoff, status `permanent_failed`, dan pembersihan nonce. |
| Controller SSO | `application/controllers/Sso.php` | Menangani `GET /sso/launch?ticket=...`, konsumsi tiket server-to-server, portal SSO (`portal_lms`/`portal_cbt`), penolakan akses siswa saat `grading_closed = 1`, pembentukan sesi Ion Auth, dan redirect siswa ke `siswa/konfirmasi/{id_jadwal}` (token 6 digit tetap wajib) atau guru ke `cbtbanksoal`. |
| Controller Integration API | `application/controllers/Integration_api.php` | Endpoint `POST /integration_api/sync_master`, `POST /integration_api/sync_event`, `POST /integration_api/rename_class`, `POST /integration_api/deactivate_event`, `GET /integration_api/health`, `POST /integration_api/retry_outbox`. |
| Lifecycle & Security Hooks | `application/hooks/Integration_hooks.php` | `pre_controller` (fail-closed `503` jika DB tak terjangkau pada auth lokal, blokir auth lokal non-admin & arsip percobaan sebelum `Siswa/ulangiUjian` atau `Siswa/applyAction`), `post_controller_constructor` (scope guru/siswa berbasis live DB), `post_controller` (finalisasi/re-grade & flush outbox; guard `Db_log` untuk `Integration_api`/`Sso`). |
| Skrip CLI | `scripts/migrate_cbt_integration.php`, `scripts/integration_retry_outbox.php` | Migrasi database aditif + `LPAD` NISN, serta cron retry outbox & purge nonce. |

### 1.2 Batasan Isolasi & Data

- **GarudaCBT tidak pernah terhubung ke database RDM** (`mysql_rdm` hanya dibaca secara read-only oleh Laravel Workspace).
- **Isolasi Sesi & Kredensial:** GarudaCBT tidak pernah menerima atau memverifikasi password Laravel. Pengguna yang disinkronkan dibuat dengan hash bcrypt acak yang tidak dapat dipakai untuk login lokal.
- **Tanpa Jawaban Siswa di Callback:** `Integration_model::buildResultPayload` hanya mengirim skor komponen (`pg`, `kompleks`, `jodohkan`, `isian`, `esai`, `total`) dan metadata percobaan ke `POST /api/v1/cbt/results`.
- **Stage-3 Allowlist:** `Integration_api::validateStage1Allowlist` dan `Sso::launch` mendukung `event_source` (`exam_schedule`, `competition_event`, `ppdb_selection`, ditambah portal SSO `portal_lms`/`portal_cbt`), `audience_type` (`internal_student`, `external_participant`), dan `participant_type` (`student`, `competition_participant`, `ppdb_applicant`). Tipe lain di luar allowlist ditolak dengan HTTP `422`. Skema `integration_student_links` (`participant_type`, `workspace_participant_id`, `is_temporary`, `expires_at`) dan `integration_exam_events` (`virtual_class_id`, `grading_closed`) mengelola isolasi peserta eksternal maupun status penutupan penilaian.

---

## 2. Pemisahan Runtime PHP & Pengaturan HTTPS

### 2.1 Runtime PHP 8.2

- **GarudaCBT** berjalan pada **PHP 8.2** (target container `php:8.2-apache` atau pool `php8.2-fpm` terpisah), sedangkan **Laravel Workspace** berjalan pada **PHP 8.3+**.
- Gunakan domain/subdomain terpisah (mis. `https://cbt.sekolah.sch.id` untuk GarudaCBT dan `https://app.sekolah.sch.id` untuk Workspace) agar sesi (`ci_session`) dan versi runtime PHP sepenuhnya terisolasi.

### 2.2 Konfigurasi HTTPS & Reverse Proxy

`application/config/config.php` mendeteksi HTTPS secara otomatis dari variabel server berikut:
- `$_SERVER['HTTPS'] == 'on'`
- `$_SERVER['HTTP_X_FORWARDED_PROTO'] == 'https'`
- `$_SERVER['HTTP_X_FORWARDED_SSL'] == 'on'`
- `$_SERVER['SERVER_PORT'] == 443`

Ketika terdeteksi HTTPS:
- `$config['base_url']` otomatis menggunakan `https://`.
- `$config['cookie_secure'] = TRUE`, `$config['cookie_httponly'] = TRUE`, `$config['cookie_samesite'] = 'Lax'`, dan `$config['sess_samesite'] = 'Lax'`.

Pastikan reverse proxy meneruskan header `X-Forwarded-Proto` dan `X-Forwarded-For`, serta server dapat menjangkau `CBT_WORKSPACE_URL` melalui HTTPS (`CBT_VERIFY_SSL=true`) dengan jam server tersinkronisasi NTP (toleransi HMAC `±300s`).

---

## 3. Konfigurasi Secret, URL, & Kontrak HMAC-SHA256

### 3.1 Konfigurasi Environment / `integration.local.php`

`application/config/integration.php` dan `application/config/config.php` membaca variabel lingkungan via `getenv()`, lalu menggabungkannya dengan `application/config/integration.local.php` jika file tersebut ada. File `application/config/integration.local.php` dan `.env` sudah masuk ke `.gitignore` agar tidak pernah ter-commit ke repository.

#### Opsi A — Environment Variables (Docker / PHP-FPM / Systemd)

```dotenv
GARUDACBT_ENCRYPTION_KEY=<random-32plus-char-key>
CBT_WORKSPACE_URL=https://app.sekolah.sch.id
CBT_INTEGRATION_KEY=garudacbt-prod
CBT_HMAC_SECRET=<random-64-hex-secret>
# Opsional untuk rotasi multi-key:
# CBT_HMAC_SECRETS_JSON={"garudacbt-prod":"<secret-1>","garudacbt-next":"<secret-2>"}
# Opsional pembatasan IP server Workspace yang memanggil /integration_api/* (mendukung CIDR):
CBT_ALLOWED_IPS=10.10.1.10,127.0.0.1
# Opsional daftar reverse proxy tepercaya agar CF-Connecting-IP / X-Forwarded-For hanya dibaca dari proxy ini:
CBT_TRUSTED_PROXIES=127.0.0.1,10.10.0.0/16
CBT_HMAC_TOLERANCE_SECONDS=300
CBT_HTTP_TIMEOUT_SECONDS=10
CBT_VERIFY_SSL=true
```

#### Opsi B — `application/config/integration.local.php` (Shared Hosting / Virtual Host)

```php
<?php

return [
    'encryption_key' => '<random-32plus-char-key>',
    'workspace_url' => 'https://app.sekolah.sch.id',
    'integration_key' => 'garudacbt-prod',
    'hmac_secret' => '<random-64-hex-secret>',
    // 'hmac_secrets' => [
    //     'garudacbt-prod' => '<secret-1>',
    // ],
    'allowed_ips' => ['10.10.1.10'],
    'trusted_proxies' => ['127.0.0.1', '10.10.0.0/16'],
    'hmac_tolerance_seconds' => 300,
    'http_timeout_seconds' => 10,
    'verify_ssl' => true,
];
```

Pastikan `CBT_INTEGRATION_KEY` dan `CBT_HMAC_SECRET` persis sama dengan konfigurasi di Workspace (`CBT_INTEGRATION_KEY`, `CBT_HMAC_SECRET`, dan entri `IntegrationApiClient` di Filament dengan `app_type = cbt`, `integration_key`, serta scope `cbt:sso:consume`, `cbt:results:write`, `cbt:sync`).

### 3.2 Hardening CodeIgniter pada `application/config/config.php`

Pastikan pengaturan berikut tetap aktif di production:
- `$config['enable_hooks'] = TRUE;`
- `$config['cookie_httponly'] = TRUE;`
- `$config['csrf_protection'] = TRUE;`
- `$config['csrf_exclude_uris']` menyertakan `'integration_api/.*'` agar panggilan server-to-server bertanda tangan HMAC ke `/integration_api/*` tidak terblokir cookie CSRF.
- `$config['encryption_key']` **wajib terisi** dari `GARUDACBT_ENCRYPTION_KEY` atau `integration.local.php`.

### 3.3 Endpoint & Penandatanganan HMAC-SHA256

#### Endpoint yang Disediakan GarudaCBT (`Integration_api` & `Sso`)

| Endpoint | Method | Penjelasan |
|---|---|---|
| `/integration_api/sync_master` | `POST` | Lapis 1: sinkronisasi master semester aktif (`classes`, `subjects`, `teachers`, `students`, `timetables`, `class_renames`, dan opsi `deactivate_missing_students`). |
| `/integration_api/sync_event` | `POST` | Menerima payload event (`exam_schedule`, `competition_event`, `ppdb_selection`), validasi term aktif, upsert guru/siswa (termasuk tautan manual `garuda_entity_id`/`GARUDA-{id}`), ruang/sesi/pengawas, draft 1-to-1 `cbt_bank_soal` & `cbt_jadwal`, serta pencabutan peserta/guru yang dihapus. Konflik `nisn_conflict`/`manual_link_not_found` dilaporkan per siswa pada array `conflicts`. |
| `/integration_api/rename_class` | `POST` | Mengubah nama kelas secara in-place pada semester aktif (atau merge non-destruktif ke target yang sudah ada). |
| `/integration_api/deactivate_event` | `POST` | Menonaktifkan jadwal & bank soal hasil sinkron secara non-destruktif ketika event dihapus/dinonaktifkan di Workspace. |
| `/integration_api/health` | `GET` | Mengembalikan `php_version`, `app_version`, `active_term`, serta jumlah outbox `pending`, `failed`, `permanent_failed`, dan `sent`. |
| `/integration_api/retry_outbox` | `POST` | Menjalankan retry outbox atas permintaan Workspace (parameter JSON opsional `force`, `attempt_id`, `limit`), memakai `http_timeout_seconds` konfigurasi. |
| `/sso/launch?ticket=<token>` | `GET` | Endpoint browser untuk siswa/guru/admin dari Workspace (ujian maupun portal `portal_lms`/`portal_cbt`). Memanggil `POST /api/v1/cbt/sso/consume`, mendukung fallback tautan manual `GARUDA-{id}`, menolak siswa jika `grading_closed = 1`, lalu membentuk sesi Ion Auth. |

#### Endpoint Workspace yang Dipanggil GarudaCBT

- `POST /api/v1/cbt/sso/consume` (oleh `Integration_client::consumeSsoTicket`)
- `POST /api/v1/cbt/results` (oleh `Integration_client::sendResult`)

#### Format Canonical String & Header HMAC

Setiap request server-to-server menyertakan header:
- `X-Integration-Key`
- `X-Integration-Timestamp` (UTC epoch seconds, toleransi `±300s`)
- `X-Integration-Nonce` (`16..128` karakter `[A-Za-z0-9._-]+`, anti-replay via `integration_nonces` -> `409 nonce_replayed`)
- `X-Integration-Signature` (hex huruf kecil `hash_hmac('sha256', $canonical, $secret)`)

Canonical string (`Integration_client::buildCanonicalString`):

```text
METHOD\nPATH\nTIMESTAMP\nNONCE\nSHA256_HEX(RAW_BODY)
```

---

## 4. Migrasi Database Aditif & Upgrade `master_siswa.nisn`

> **Aturan Mutlak:** Semua migrasi bersifat **aditif murni**. Jangan pernah menjalankan `DROP TABLE`, `DROP COLUMN`, atau wipe database pada database lokal/production.

### 4.1 Langkah Backup & Migrasi

1. **Backup database MySQL/MariaDB terlebih dahulu:**
   ```bash
   mysqldump --single-transaction --routines --triggers -u <db_user> -p <db_name> > backup_garudacbt_$(date +%F_%H%M%S).sql
   ```
2. **Dry-run migrasi menggunakan skrip resmi:**
   ```bash
   php scripts/migrate_cbt_integration.php --dry-run
   ```
   Skrip otomatis membaca konfigurasi dari `application/config/database.php` (atau flag `--host=`, `--port=`, `--database=`, `--username=`, `--password=` maupun env `GARUDACBT_DB_*`).
3. **Jalankan migrasi aditif:**
   ```bash
   php scripts/migrate_cbt_integration.php
   ```
   *(File SQL ekivalen tersedia di `database/migrations/2026_12_21_000001_cbt_integration_additive.sql`.)*

### 4.2 Verifikasi `master_siswa.nisn` & Tabel Integrasi

1. Pastikan kolom `master_siswa.nisn` telah berubah menjadi `VARCHAR(32) NOT NULL` tanpa menghilangkan data atau indeks:
   ```sql
   SHOW COLUMNS FROM master_siswa LIKE 'nisn';
   SHOW INDEX FROM master_siswa;
   ```
   - `master_siswa.nisn` kini menampung NISN 10 digit `>= 4300000000`, NISN berawalan nol (`0012345678`), maupun kode prefiks non-siswa di masa depan (`EXT-...`).
   - Skrip migrasi otomatis menjalankan `LPAD(m.nisn, 10, '0')` untuk baris berdigit `1..9` hasil konversi `INT(10) UNSIGNED ZEROFILL` selama tidak terjadi duplikasi (`lpad_updated_rows` pada output JSON).
2. Verifikasi keberadaan 6 tabel baru:
   - `integration_student_links`
   - `integration_teacher_links`
   - `integration_exam_events`
   - `integration_cbt_attempts`
   - `integration_result_outbox`
   - `integration_nonces`

---

## 5. Cron Retry Outbox & Pembersihan Nonce

### 5.1 Pengaturan Cron (Setiap 1–5 Menit)

Tambahkan entri crontab berikut di server GarudaCBT (sesuaikan path binary PHP 8.2 dan path direktori aplikasi):

```cron
*/2 * * * * /usr/bin/php8.2 /path/to/garudacbt/scripts/integration_retry_outbox.php >> /var/log/garudacbt-outbox.log 2>&1
```

Opsi CLI yang didukung oleh `scripts/integration_retry_outbox.php`:
- `--limit=50` (rentang `1..500`, default `50`)
- `--attempt-id=<uuid>` (memproses 1 `attempt_id` spesifik)
- `--force` (mengabaikan `next_retry_at` agar langsung dicoba ulang)

### 5.2 Mekanisme Exponential Backoff & Nonce Purge

1. Ketika `Siswa/selesaiujian`, `Siswa/applyaction` (`force`), atau `Cbtnilai/*` selesai memproses nilai final, `Integration_model::finalizeOrUpdateAttempt` memasukkan entry ke `integration_result_outbox` dalam transaksi database, lalu `Integration_hooks::post_controller` melakukan *best-effort flush* (timeout 3 detik). Retry manual (`POST /integration_api/retry_outbox`) dan cron CLI (`scripts/integration_retry_outbox.php`) menggunakan `http_timeout_seconds` dari konfigurasi.
2. Jika pengiriman langsung gagal atau Workspace mengembalikan HTTP non-2xx sementara (termasuk `409 grading_closed` dan `5xx`), baris berada pada status `failed` dengan pesan error lengkap (`code: message` dari JSON Workspace) dan jadwal ulang (`Integration_model::markOutboxFailed`):
   - Percobaan ke-1 gagal → tunggu **60 detik**
   - Percobaan ke-2 gagal → tunggu **300 detik** (5 menit)
   - Percobaan ke-3 gagal → tunggu **900 detik** (15 menit)
   - Percobaan ke-4+ gagal → tunggu **3600 detik** (1 jam)
3. Jika Workspace mengembalikan HTTP **`422`** (error validasi permanen) atau `payload_json` rusak, baris ditandai **`permanent_failed`** (`next_retry_at = NULL`) agar tidak mengulang tanpa henti.
4. Setiap kali `scripts/integration_retry_outbox.php` berjalan, skrip juga memanggil `Integration_model::purgeExpiredNonces()` untuk menghapus baris `integration_nonces` dengan `expires_at < UTC_NOW`.

---

## 6. Prosedur Operasional & Pemulihan Insiden

### 6.1 Prasyarat Tahun Pelajaran & Semester (`master_tp` & `master_smt`)

- Sebelum panitia melakukan sinkronisasi dari Workspace, pastikan pada GarudaCBT hanya ada 1 baris `master_tp` dengan `active = 1` dan 1 baris `master_smt` dengan `active = 1`, dan nilainya cocok dengan tahun ajaran & semester aktif di Workspace.
- Jika tidak cocok, `POST /integration_api/sync_event` mengembalikan HTTP `422` (`code: "term_mismatch"`) bersama informasi `garuda_active_term`.

### 6.2 Perilaku Sinkronisasi, Soal, & Pembatasan Peran

- **Draft Shell 1-to-1:** `sync_event` membuat `cbt_bank_soal` (`status = 0`, `bank_kode = WS-{EXAM_TYPE}-{ID}`) dan `cbt_jadwal` (`status = 0`, `hasil_tampil = 0`, `token = 1`), sekaligus memastikan setiap peserta memiliki `kelas_siswa`, `cbt_sesi_siswa`, dan `cbt_nomor_peserta`.
- **Anti-Overwrite Soal:** Menjalankan `sync_event` berulang kali hanya menyinkronkan metadata jadwal, kelas (`bank_kelas` ter-serialize sebagai string `kelas_id`), `bank_level`, guru, dan roster peserta; isi soal di `cbt_soal` **tidak pernah ditimpa**.
- **Ruang Lingkup Guru vs Admin (`Integration_hooks::post_controller_constructor`):**
  - **Admin (`$this->ion_auth->is_admin()`):** tetap memiliki akses penuh untuk membuat/mengelola bank soal, soal, dan jadwal di semua mata pelajaran.
  - **Guru (`guru`):** dibatasi secara real-time berdasarkan `allowed_teacher_ids` di `integration_exam_events` pada controller `cbtbanksoal`, `cbtjadwal`, `cbtnilai`, `cbtstatus`, `cbtanalisis`, `cbtrekap`, `cbtcetak`. Guru tidak dapat membuat bank/jadwal baru di luar Workspace (`addBank` / `add/0` diblokir `403`), dan pencabutan guru di Workspace langsung memutus akses pada request berikutnya.
  - **Siswa (`siswa`):** diarahkan ke `siswa/konfirmasi/{id_jadwal}` dan **wajib memasukkan token ujian 6 digit** (`cbt_token`). Akses halaman non-CBT (seperti `rapor` atau jadwal di luar `allowed_student_ids`) diblokir `403`.

### 6.3 Penanganan Reset Ujian, Koreksi Esai, Re-grading, & Grading Closure

- **Reset / Ulangi Ujian:** Saat pengawas/admin menjalankan reset (`Siswa/ulangiUjian` atau `Siswa/applyAction`), `Integration_hooks::pre_controller` mengarsipkan percobaan aktif terakhir menjadi `attempt_status = 'reset_archived'`, `is_active = 0` sebelum tabel `cbt_durasi_siswa`/`cbt_soal_siswa` di-reset. Jika percobaan yang diarsipkan pada event sinkron sudah pernah `submitted` atau memiliki `grading_revision > 0`, GarudaCBT menaikkan `grading_revision` dan memasukkan status `reset_archived` ke `integration_result_outbox` agar Workspace ikut mengetahui reset tersebut. Percobaan baru akan mendapat UUIDv4 baru dan `attempt_number + 1`.
- **Fail-Closed Autentikasi Lokal:** Apabila koneksi database gagal di `Integration_hooks::pre_controller` pada route `auth/cek_login`, `auth/forgot_password`, atau `auth/reset_password`, akses otomatis ditolak dengan HTTP **`503`** (fail-closed) alih-alih meloloskan request.
- **Objektif Murni vs Esai/Isian:**
  - Bank soal dengan `tampil_esai == 0 && tampil_isian == 0` langsung berstatus `grading_status = 'final'` ketika siswa menyelesaikan ujian.
  - Bank soal dengan esai/isian tetap berstatus `pending_grading` sampai guru/admin menyelesaikan koreksi (`cbt_nilai.dikoreksi == 1` via `Cbtnilai`).
- **Penolakan `409 grading_closed`:** Apabila admin Workspace mengaktifkan **Tutup Penilaian**, pengiriman hasil dari GarudaCBT ditolak dengan HTTP `409`. Outbox menyimpan pesan error di kolom `last_error` dan menunggu jadwal retry. Setelah admin Workspace mengklik **Buka Kembali Penilaian**, jalankan manual retry (`POST /integration_api/retry_outbox` atau klik **Retry Outbox Nilai CBT** di Workspace, atau jalankan `php scripts/integration_retry_outbox.php --force`).

### 6.4 Diagnostik via `/integration_api/health` & `/integration_api/retry_outbox`

- Dari Workspace: buka **Panel Administrasi Ujian → Integrasi CBT & Nilai**, lalu klik **Cek Kesehatan GarudaCBT** atau **Retry Outbox Nilai CBT**.
- Dari server GarudaCBT (pemeriksaan cepat antrean outbox di MySQL):
  ```sql
  SELECT status, COUNT(*) AS total FROM integration_result_outbox GROUP BY status;
  SELECT id, attempt_id, grading_revision, attempts, next_retry_at, last_error
  FROM integration_result_outbox
  WHERE status <> 'sent'
  ORDER BY id DESC
  LIMIT 20;
  ```
- Untuk mendorong ulang secara paksa dari CLI GarudaCBT:
  ```bash
  php scripts/integration_retry_outbox.php --force --limit=100
  ```

### 6.5 Pemulihan Admin Darurat (`admin` Group)

1. **Mengapa login & reset password lokal diblokir untuk siswa dan guru?**
   - `Integration_hooks::pre_controller` mencegat `Auth/cek_login`, `Auth/forgot_password` (request `POST`/parameter `identity`), dan `Auth/reset_password`.
   - Jika identitas target **bukan** anggota grup Ion Auth `'admin'` dengan `users.active = 1`, permintaan langsung ditolak dengan HTTP **`403 Forbidden`** (`{"status":false,"failed":"Login lokal dinonaktifkan. Gunakan SSO Workspace."}` untuk `cek_login`). Hal ini mencegah bypass SSO, kebocoran akun lokal, dan penggunaan password darurat oleh peserta/guru.
2. **Cara login dan pemulihan akun Admin Darurat:**
   - Akun yang memiliki keanggotaan grup `admin` (`users_groups` → `groups.name = 'admin'`) dan `users.active = 1` **tetap diizinkan** melewati `Auth/cek_login`, `Auth/forgot_password`, dan `Auth/reset_password`.
   - Pastikan tersedia minimal 1 akun admin darurat dengan password kuat yang tersimpan aman di pengelola kata sandi sekolah.
   - **Verifikasi atau pemulihan akun admin via database (hanya jika seluruh admin terkunci):**
     1. Periksa akun admin yang ada:
        ```sql
        SELECT u.id, u.username, u.email, u.active, g.name AS group_name
        FROM users u
        INNER JOIN users_groups ug ON ug.user_id = u.id
        INNER JOIN `groups` g ON g.id = ug.group_id
        WHERE g.name = 'admin';
        ```
     2. Jika akun admin tidak aktif (`active = 0`), aktifkan kembali:
        ```sql
        UPDATE users SET active = 1 WHERE id = <id_admin>;
        ```
     3. Jika perlu mengatur ulang password admin dari CLI PHP (menghasilkan hash bcrypt yang kompatibel dengan Ion Auth):
        ```bash
        php -r "echo password_hash('PasswordBaruKuat!', PASSWORD_BCRYPT, ['cost' => 12]) . PHP_EOL;"
        ```
        Lalu perbarui pada baris `users` milik akun admin tersebut (`UPDATE users SET password = '<hash>' WHERE id = <id_admin>;`).

---

## 7. Checklist Verifikasi Deployment & Pengujian Lokal

### 7.1 Checklist Verifikasi Production

1. **Konfigurasi & Keamanan:**
   - `application/config/integration.local.php` atau env vars terpasang, `GARUDACBT_ENCRYPTION_KEY` tidak kosong, dan tidak ada secret di git (`git status` bersih).
   - `enable_hooks = TRUE`, `cookie_httponly = TRUE`, `csrf_exclude_uris` mencakup `'integration_api/.*'`.
2. **Migrasi Database:**
   - Backup database tersimpan aman.
   - `php scripts/migrate_cbt_integration.php` selesai dengan 0 error; `master_siswa.nisn` bertipe `VARCHAR(32) NOT NULL`.
3. **Cron & Outbox:**
   - `php scripts/integration_retry_outbox.php` berjalan sukses dan menghasilkan `{"status":"ok",...}`.
   - Entri cron aktif setiap 1–5 menit.
4. **End-to-End Flow:**
   - `GET /integration_api/health` dari Workspace mengembalikan `status: ok` dan `active_term` sesuai.
   - `POST /integration_api/sync_event` membuat draft `cbt_bank_soal` (`status = 0`), `cbt_jadwal` (`status = 0`), `cbt_sesi_siswa`, dan `cbt_nomor_peserta`.
   - Siswa dapat login via `/sso/launch?ticket=...`, diarahkan ke `siswa/konfirmasi/{id_jadwal}`, dan **wajib memasukkan token 6 digit**.
   - Siswa/guru ditolak (`403`) saat mencoba login lokal di `Auth/cek_login`, sedangkan admin darurat (`admin` group) berhasil login.
   - Penyelesaian ujian mengirim ringkasan nilai (tanpa jawaban siswa) ke Workspace `POST /api/v1/cbt/results`.

### 7.2 Menjalankan Suite Tes Terisolasi (Non-Destruktif)

Di dalam `garudacbt`, suite tes PHP CLI berjalan sepenuhnya menggunakan SQLite terisolasi (tanpa mengubah database MySQL nyata):

```bash
php tests/run_all.php
```

Semua berkas `*Test.php` (`HmacClientTest.php`, `IntegrationModelAndArchiveTest.php`, `IntegrationSyncEventTest.php`, `SsoAndGuardsTest.php`, `ResultOutboxAndRetryTest.php`) harus lulus dengan exit code `0`.

### 7.3 Batasan Rollback

- **Jangan pernah** menjalankan `DROP TABLE`, `DROP COLUMN`, `TRUNCATE`, atau wipe database terhadap database production/lokal.
- Jika integrasi perlu dihentikan sementara: nonaktifkan klien CBT di Filament Workspace dan hentikan sementara cron `integration_retry_outbox.php`. Data ujian bawaan (`cbt_bank_soal`, `cbt_jadwal`, `cbt_soal`, `cbt_nilai`, `master_siswa`) tetap utuh; untuk rollback penuh ke kondisi sebelum migrasi, pulihkan dari file `mysqldump` pra-migrasi.
