# Panduan & Aturan Deployment (GarudaCBT)

Dokumen ini menjadi acuan tunggal untuk pengembangan lokal dan deployment otomatis **GarudaCBT** ke hosting production Hostinger hPanel, mengikuti pola yang sama dengan Laravel Workspace (`app/docs/deployment.md`).

> **Referensi Pendamping:** Prosedur migrasi SQL aditif, konfigurasi HMAC, pemulihan admin darurat, dan operasional outbox tersedia di [`docs/integration-operations.md`](integration-operations.md).

## 1. Peta Lingkungan

| Lingkungan | URL | Keterangan |
|---|---|---|
| **Lokal (Development)** | `http://garudacbt.test` | Lingkungan lokal (Laravel Herd) tempat mengerjakan dan menguji perubahan. |
| **Production (Hosting)** | `https://lms.mtsn1trenggalek.sch.id` | Hostinger / hPanel (akun `u728122759`, terhubung melalui `.hostinger/site.json`). |
| **Workspace Terintegrasi** | `https://mtsn1trenggalek.sch.id` | Laravel Workspace (`app`) pada akun hPanel `u728122759` (runtime PHP **8.3+** terpisah). |

## 2. Alur Kerja Standar

1. **Kerjakan semua perubahan di lokal** (`http://garudacbt.test`).
2. **Jangan deploy langsung ke hosting** (`lms.mtsn1trenggalek.sch.id` / Hostinger hPanel), kecuali diminta secara eksplisit untuk kebutuhan darurat.
3. **Jalankan pemeriksaan lokal** sebelum push:
   - `php -l` pada file plain-PHP integrasi & skrip yang diubah
   - `php tests/run_all.php`
4. **Rilis lewat `git push origin master`** (workflow juga mendukung branch `main` dan pemicu manual `workflow_dispatch`):
   - GitHub Actions menjalankan [`.github/workflows/tests.yml`](../.github/workflows/tests.yml) untuk CI checks (lint plain-PHP & integration test suite).
   - GitHub Actions menjalankan [`.github/workflows/deploy.yml`](../.github/workflows/deploy.yml) untuk auto-verify & auto-deploy ke Hostinger:
     1. Menjalankan `php -l` pada file integrasi/skrip plain-PHP dan `php tests/run_all.php`.
     2. Sinkronisasi file aplikasi ke Hostinger melalui `rsync -az --delete` over SSH (tanpa menimpa konfigurasi server, unggahan, backup, cache, log, `.well-known/`, dan tanpa mengirim `installer/`, `tests/`, maupun file Docker).
     3. Menjalankan tugas pasca-deploy di Hostinger:
        - Memastikan direktori runtime (`uploads/*`, `backups`, `application/cache/sessions`, `application/logs`) tersedia.
        - Menjalankan migrasi CBT **aditif** (`php scripts/migrate_cbt_integration.php`) jika `application/config/database.php` sudah terkonfigurasi dan bukan placeholder `%DATABASE%`.
        - Menjalankan flush ringan outbox (`php scripts/integration_retry_outbox.php --limit=50`) jika `application/config/integration.local.php` sudah tersedia.

## 3. Aturan Cron Job di Hostinger hPanel

Pasang **1 cron permanen** di Hostinger hPanel agar retry outbox hasil CBT ke Workspace dan pembersihan nonce anti-replay berjalan otomatis setiap 2 menit:

```sh
*/2 * * * * cd /home/u728122759/domains/lms.mtsn1trenggalek.sch.id/public_html && /opt/alt/php82/usr/bin/php scripts/integration_retry_outbox.php >> /dev/null 2>&1
```

*(Sesuaikan path binary PHP 8.2 dan direktori root domain jika berbeda di hPanel.)*

## 4. Aturan Database & Perlindungan Data Production

- **Migrasi Wajib Aditif:** `scripts/migrate_cbt_integration.php` berjalan otomatis saat deploy bila `application/config/database.php` sudah siap. Jangan pernah menambahkan `DROP TABLE`, `DROP COLUMN`, atau penghapusan data ke migrasi.
- **Jangan Menjalankan `installer/` di Production:** Folder `installer/` dikecualikan dari `rsync` agar tidak dapat diakses ulang setelah aplikasi berjalan.
- **Data & Konfigurasi Production yang Dilindungi dari `rsync --delete`:**
  - `application/config/database.php` (kredensial DB production)
  - `application/config/integration.local.php` (secret HMAC, `encryption_key`, dan `workspace_url` production)
  - `.env` dan `.env.*`
  - `uploads/` (file soal, foto siswa, materi, tugas, profil)
  - `backups/`
  - `application/cache/` (termasuk sesi aktif `ci_session`)
  - `application/logs/`
  - `.well-known/` dan `cgi-bin/`
  - `installer/`, `tests/`, `docker/`, `Dockerfile`, `docker-compose.yml`, `DOCKER_GUIDE.md`
  - `*.sqlite*`, `*.log`, `*.iml`
- **Batas RDM:** GarudaCBT tidak pernah terhubung ke database RDM.

## 5. Setup Satu Kali di Hostinger hPanel & GitHub

Lakukan langkah berikut satu kali agar GitHub Actions (`.github/workflows/deploy.yml`) mengambil alih seluruh auto-deploy repo `purwawiyoga/LMS-Matsanesaga` ke `lms.mtsn1trenggalek.sch.id`:

1. **Atur Versi PHP 8.2 Khusus Domain `lms.mtsn1trenggalek.sch.id`:**
   - Di hPanel → **Advanced → PHP Configuration**, pilih **PHP 8.2** untuk domain `lms.mtsn1trenggalek.sch.id` (terpisah dari `mtsn1trenggalek.sch.id` yang menggunakan **PHP 8.3+**).
   - Pastikan ekstensi `mysqli`, `pdo_mysql`, `curl`, `mbstring`, `gd`, `zip`, `xml`, `fileinfo`, `intl`, dan `bcmath` aktif.
2. **Matikan Auto-Deploy Git Bawaan hPanel:**
   - Di hPanel → **Git**, nonaktifkan auto-deploy bawaan pada branch `master`/`main` agar hPanel tidak menimpa server secara paralel dengan GitHub Actions.
3. **Siapkan File Konfigurasi Production di Server:**
   - Pastikan dua file berikut sudah dibuat manual di `/home/u728122759/domains/lms.mtsn1trenggalek.sch.id/public_html/` (keduanya dikecualikan dari `rsync`):
     - `application/config/database.php`: kredensial MySQL/MariaDB GarudaCBT production.
     - `application/config/integration.local.php`:
       ```php
       <?php

       return [
           'encryption_key' => '<random-32plus-char-key>',
           'workspace_url' => 'https://mtsn1trenggalek.sch.id',
           'integration_key' => 'garudacbt-prod',
           'hmac_secret' => '<random-64-hex-secret-sama-dengan-workspace>',
           // 'allowed_ips' => ['<ip-server-workspace>'],
           'hmac_tolerance_seconds' => 300,
           'http_timeout_seconds' => 10,
           'verify_ssl' => true,
       ];
       ```
4. **Aktifkan Akses SSH & Cron Job di hPanel:**
   - Di hPanel → **Advanced → SSH Access**, pastikan public key deploy sudah terdaftar (boleh memakai pasangan key yang sama dengan repo `app` atau key khusus GarudaCBT).
   - Di hPanel → **Advanced → Cron Jobs**, pasang cron `integration_retry_outbox.php` setiap 2 menit (lihat Bagian 3).
5. **Tambahkan GitHub Repository Secrets di `purwawiyoga/LMS-Matsanesaga`** (*Settings → Secrets and variables → Actions → Secrets*):
   - `HOSTINGER_SSH_HOST`: IP atau hostname SSH Hostinger
   - `HOSTINGER_SSH_PORT`: port SSH Hostinger (default workflow: `65002`)
   - `HOSTINGER_SSH_USER`: `u728122759`
   - `HOSTINGER_SSH_KEY`: private key SSH (format OpenSSH) yang pasangan public key-nya sudah dipasang di hPanel
   - `HOSTINGER_DEPLOY_PATH`: `/home/u728122759/domains/lms.mtsn1trenggalek.sch.id/public_html`
6. *(Opsional)* **Tambahkan GitHub Repository Variables** (*Settings → Secrets and variables → Actions → Variables*):
   - `HOSTINGER_PHP_VERSION`: versi PHP untuk CI/verifikasi di GitHub Actions (default: `8.2`)
   - `HOSTINGER_PHP_BIN`: path binary PHP 8.2 CLI di Hostinger (default: `php`, terverifikasi `/opt/alt/php82/usr/bin/php` agar konsisten dengan versi web)
7. **Pastikan `.env` Production Workspace (`mtsn1trenggalek.sch.id`) Mengarah ke Domain Ini:**
   ```dotenv
   GARUDACBT_BASE_URL=https://lms.mtsn1trenggalek.sch.id
   CBT_INTEGRATION_KEY=garudacbt-prod
   CBT_HMAC_SECRET=<random-64-hex-secret-sama-dengan-garudacbt>
   CBT_VERIFY_SSL=true
   ```
   Lalu daftarkan klien `IntegrationApiClient` (`app_type = cbt`, `integration_key = garudacbt-prod`) di Panel Super Admin Workspace dengan scope `cbt:sso:consume`, `cbt:results:write`, dan `cbt:sync`.
