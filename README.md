# LMS-Matsanesaga / Garuda CBT

Repository ini adalah implementasi Garuda CBT untuk ekosistem LMS Matsanesaga. Aplikasi mengelola ujian, e-learning, nilai rapor, data sekolah, login terpadu, dan sinkronisasi CBT dengan workspace terpisah.

## Fitur Utama

- Manajemen tahun pelajaran, jurusan, mata pelajaran, siswa, guru, kelas, dan rombel
- Bank soal serta jadwal, sesi, ruang, token, dan alokasi waktu ujian
- Pelaksanaan ujian pilihan ganda, isian, menjodohkan, kompleks, dan essai
- E-learning: jadwal pelajaran, materi, tugas, dan nilai harian
- Kehadiran, rekap nilai, analisis soal, hasil ujian, dan cetak dokumen
- Manajemen rapor, nilai rapor, buku induk, dan alumni
- Backup dan restore database dari aplikasi maupun phpMyAdmin
- Antarmuka modern untuk administrator, guru, dan siswa
- SSO/ticket login untuk siswa, guru, dan portal dari workspace eksternal
- Sinkronisasi jadwal ujian, data master, penautan peserta, dan hasil CBT
- Retry outbox hasil CBT serta perlindungan nonce/HMAC untuk API integrasi
- Dukungan peserta eksternal terisolasi untuk **Matsanesaga Talenta** (`competition_event` / `competition_participant`, kelas virtual `TALENTA-*`, kode `TLTYYYYXXXXXX`) dan **Seleksi PPDB** (`ppdb_selection` / `ppdb_applicant`, kelas virtual `PPDB-*`, mapel `PPDB - `, kode `PPDBYYYYXXXXXX`) dengan masa akses sementara (`Asia/Jakarta`) dan penonaktifan otomatis pasca-event tanpa mencemari data siswa reguler MTsN

## Arsitektur Integrasi

Garuda CBT dapat terhubung ke Laravel Workspace melalui API integrasi:

- Workspace mengirim jadwal dan data master ke Garuda CBT.
- Siswa atau guru masuk dengan SSO berdasarkan tiket yang ditandatangani.
- Peserta ujian ditautkan ke siswa atau pengguna Garuda CBT yang sesuai.
- Jadwal, sesi, token, dan hasil ujian dipetakan ke workspace.
- Hasil CBT dikirim kembali melalui outbox dengan mekanisme retry.
- API menerima permintaan melalui HMAC, toleransi waktu, allowlist IP, dan nonce.

Komponen integrasi utama berada pada `application/controllers/Integration_api.php`, `application/controllers/Sso.php`, `application/models/Integration_model.php`, dan `application/hooks/Integration_hooks.php`.

### Isolasi Peserta Eksternal (Matsanesaga Talenta & Seleksi PPDB)

Untuk peserta eksternal kelas 5–6 SD/MI pada **Matsanesaga Talenta** (`event_source = competition_event`, `participant_type = competition_participant`) maupun **Seleksi PPDB** (`event_source = ppdb_selection`, `participant_type = ppdb_applicant`), integrasi berjalan dengan `audience_type = external_participant` tanpa mengubah file inti terobfuskasi maupun menambah migrasi SQL baru:

- Kode peserta wajib berprefiks huruf (`TLT2026000001` untuk Talenta, `PPDB2026000001` untuk PPDB; 4–32 karakter) sehingga tidak pernah bentrok dengan NISN 10 digit siswa reguler MTsN.
- Setiap event eksternal diikat ke satu kelas virtual terisolasi (`virtual_class_id`, nama `TALENTA-*` atau `PPDB-*`) dan mata pelajaran berprefiks `TALENTA - ` / `PPDB - ` (`<= 50` karakter, kode `TLT-*` / `PPDB-*`).
- Akun peserta ditandai sementara (`is_temporary = 1`) dengan batas waktu `expires_at` zona waktu `Asia/Jakarta`; `Sso::launchPortal()` menolak peserta eksternal dari portal LMS/CBT umum, dan `Integration_hooks::enforceStudentScope()` memblokir serta mengakhiri sesi (`sess_destroy()`) begitu akses berakhir.
- `sync_master` siswa reguler MTsN menolak `competition_participant` maupun `ppdb_applicant`, dan `deactivate_event` menonaktifkan peserta temporer (`is_active = 0`, `users.active = 0`, `buku_induk.status = 4`) hanya jika tidak lagi terdaftar pada event aktif lain.
- **Catatan konfigurasi produksi:** Pastikan `application/config/integration.local.php` di server tidak menimpa `enabled_event_sources` atau `enabled_participant_types` kembali ke nilai Tahap 1 — bila dioverride, wajib menyertakan `competition_event`, `ppdb_selection`, `competition_participant`, dan `ppdb_applicant`.

## Persyaratan

### Docker

- Docker Engine atau Docker Desktop
- Docker Compose v2

### Instalasi Web Server Manual

- PHP 7.4 sampai 8.3
- PHP extensions: `mysqli`, `gd`, `zip`, `fileinfo`, `calendar`, `intl`, `bcmath`, dan `dom`
- MariaDB/MySQL
- Apache dengan `mod_rewrite`

## Instalasi Cepat dengan Docker

Salin konfigurasi lingkungan bila perlu mengubah port atau kredensial:

```bash
cp .env.example .env
```

Jalankan aplikasi:

```bash
docker compose up -d
```

Buka:

| Layanan | Alamat | Kredensial bawaan |
|---|---|---|
| Garuda CBT | http://localhost:8080 | Dibuat saat instalasi pertama |
| phpMyAdmin | http://localhost:8081 | `garudacbt` / `garuda123` |

Konfigurasi bawaan dapat diubah melalui `.env`. Pastikan database, pengguna, dan kata sandi disesuaikan secara konsisten.

Pada kunjungan pertama, aplikasi akan membuka wizard instalasi untuk profil sekolah dan akun administrator.

## Instalasi Manual

1. Unduh atau clone repository ini.
2. Letakkan source code pada direktori web server, misalnya `htdocs` untuk XAMPP atau `www` untuk Laragon.
3. Buat database baru.
4. Impor `assets/app/db/master.sql` ke database.
5. Sesuaikan koneksi database pada `application/config/database.php`.
6. Pastikan folder berikut dapat ditulis Apache/PHP:
   - `uploads/`
   - `backups/`
   - `application/cache/`
   - `application/logs/`
7. Aktifkan `mod_rewrite` dan buka aplikasi melalui domain atau alamat lokal.
8. Ikuti wizard instalasi yang tampil saat aplikasi dijalankan pertama kali.

Panduan Docker yang lebih lengkap tersedia di [DOCKER_GUIDE.md](DOCKER_GUIDE.md).

## Perintah Docker

```bash
# Lihat status
docker compose ps

# Lihat log aplikasi
docker compose logs -f app

# Hentikan layanan
docker compose stop

# Jalankan kembali layanan
docker compose start

# Hapus container dan jaringan
docker compose down
```

Perintah `docker compose down` tidak menghapus volume database `db_data`.

## Backup dan Restore

### Melalui phpMyAdmin

1. Buka http://localhost:8081.
2. Login sebagai `garudacbt` dengan kata sandi `garuda123`, atau sebagai `root` dengan kata sandi `rootsecret`.
3. Pilih database `garudacbt`.
4. Gunakan tab **Export** untuk backup atau **Import** untuk restore.

### Melalui Terminal

```bash
# Backup
docker exec garudacbt_db mariadb-dump -u garudacbt -pgaruda123 garudacbt > backup_garuda.sql

# Restore
docker exec -i garudacbt_db mariadb -u garudacbt -pgaruda123 garudacbt < backup_garuda.sql
```

Simpan backup di luar folder proyek dan uji hasil restore sebelum mengganti database produksi.

## Integrasi Eksternal

Konfigurasi produksi disarankan disimpan pada `application/config/integration.local.php` agar tidak ditimpa deployment. Konfigurasi lingkungan berikut juga didukung:

| Variabel | Fungsi |
|---|---|
| `CBT_WORKSPACE_URL` | Alamat workspace eksternal |
| `CBT_INTEGRATION_KEY` | Kunci integrasi bawaan |
| `CBT_HMAC_SECRET` | Rahasia HMAC bawaan |
| `CBT_HMAC_SECRETS_JSON` | Beberapa pasangan kunci dan rahasia HMAC dalam JSON |
| `CBT_ALLOWED_IPS` | Daftar IP yang diizinkan |
| `CBT_HMAC_TOLERANCE_SECONDS` | Toleransi waktu tanda tangan |
| `CBT_HTTP_TIMEOUT_SECONDS` | Timeout permintaan HTTP |
| `CBT_VERIFY_SSL` | Aktifkan atau nonaktifkan verifikasi SSL |
| `GARUDACBT_ENCRYPTION_KEY` | Kunci enkripsi sesi/integrasi |

Gunakan secret acak yang kuat dan sama antara Garuda CBT serta workspace. Jangan menaruh secret production pada README, commit, atau file contoh.

> **Catatan Allowlist Produksi:** Default `application/config/integration.php` telah mengaktifkan `competition_event`, `external_participant`, dan `competition_participant` di samping tipe Stage-1 (`exam_schedule`, `internal_student`, `student`). Pastikan `application/config/integration.local.php` di server produksi tidak meng-override ketiga kunci allowlist tersebut kembali ke nilai Stage-1 saja.

Dokumentasi operasional lengkap tersedia di [docs/integration-operations.md](docs/integration-operations.md). Aturan deployment, file produksi yang dilindungi, cron, dan workflow GitHub Actions tersedia di [docs/deployment.md](docs/deployment.md).

## Pengembangan

Proyek menggunakan CodeIgniter 3 dan Composer untuk dependency PHP.

```bash
composer install
```

Dependency utama mencakup PhpSpreadsheet, PhpWord, DomPDF, dan ekstensi PHP yang tercantum pada `composer.json`.

### Pemeriksaan Lokal

```bash
php -l application/config/integration.php
php -l application/controllers/Integration_api.php
php -l application/controllers/Sso.php
php -l application/models/Integration_model.php
php -l application/hooks/Integration_hooks.php
php tests/run_all.php
```

Suite `php tests/run_all.php` menjalankan 6 file pengujian terisolasi berbasis SQLite `:memory:` termasuk `tests/ExternalCompetitionIntegrationTest.php`.

Jangan menjalankan migrasi atau seeder database langsung pada database development/production tanpa persetujuan dan backup. Migrasi integrasi bersifat aditif; jalur deployment otomatis atau skrip migrasi hanya boleh dijalankan menurut [aturan deployment](docs/deployment.md).

## Lisensi

Garuda CBT menggunakan lisensi MIT. Teks lengkap lisensi tersedia pada [license.txt](license.txt).

Aplikasi disediakan gratis tanpa syarat berbayar dari pengembang. Pengguna yang memodifikasi aplikasi bertanggung jawab atas perubahan dan operasionalnya.
