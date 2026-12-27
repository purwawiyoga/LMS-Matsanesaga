<?php

declare(strict_types=1);

$rootDir = dirname(__DIR__);

if (! defined('BASEPATH')) {
    define('BASEPATH', $rootDir . DIRECTORY_SEPARATOR . 'system' . DIRECTORY_SEPARATOR);
}
if (! defined('APPPATH')) {
    define('APPPATH', $rootDir . DIRECTORY_SEPARATOR . 'application' . DIRECTORY_SEPARATOR);
}
if (! defined('ENVIRONMENT')) {
    define('ENVIRONMENT', 'testing');
}

require_once APPPATH . 'models' . DIRECTORY_SEPARATOR . 'Integration_model.php';
require_once APPPATH . 'hooks' . DIRECTORY_SEPARATOR . 'Integration_hooks.php';

$clientPath = APPPATH . 'libraries' . DIRECTORY_SEPARATOR . 'Integration_client.php';
if (is_file($clientPath)) {
    require_once $clientPath;
}

if (! function_exists('garuda_test_assert')) {
    function garuda_test_assert($condition, string $message): void
    {
        if (! $condition) {
            throw new RuntimeException('Assertion failed: ' . $message);
        }
    }
}

if (! class_exists('GarudaTestSession', false)) {
    class GarudaTestSession
    {
        /** @var array<string, mixed> */
        private array $data;

        /** @param array<string, mixed> $initial */
        public function __construct(array $initial = [])
        {
            $this->data = $initial;
        }

        public function userdata(?string $key = null)
        {
            if ($key === null) {
                return $this->data;
            }

            return $this->data[$key] ?? null;
        }

        public function set_userdata($key, $value = null): void
        {
            if (is_array($key)) {
                foreach ($key as $k => $v) {
                    $this->data[$k] = $v;
                }

                return;
            }
            $this->data[(string) $key] = $value;
        }

        public function unset_userdata($key): void
        {
            foreach ((array) $key as $k) {
                unset($this->data[$k]);
            }
        }
    }
}

if (! class_exists('GarudaTestIonAuth', false)) {
    class GarudaTestIonAuth
    {
        private bool $loggedIn;
        private bool $admin;
        /** @var array<int, string> */
        private array $groups;

        /** @param array<int, string> $groups */
        public function __construct(bool $loggedIn = true, bool $admin = false, array $groups = [])
        {
            $this->loggedIn = $loggedIn;
            $this->admin = $admin;
            $this->groups = $groups;
        }

        public function logged_in(): bool
        {
            return $this->loggedIn;
        }

        public function is_admin(): bool
        {
            return $this->admin;
        }

        public function in_group($checkGroup): bool
        {
            foreach ((array) $checkGroup as $g) {
                if (in_array((string) $g, $this->groups, true)) {
                    return true;
                }
            }

            return false;
        }
    }
}

if (! class_exists('GarudaTestCiResult', false)) {
    class GarudaTestCiResult
    {
        /** @var array<int, array<string, mixed>> */
        private array $rows;

        /** @param array<int, array<string, mixed>> $rows */
        public function __construct(array $rows)
        {
            $this->rows = $rows;
        }

        /** @return array<int, array<string, mixed>> */
        public function result_array(): array
        {
            return $this->rows;
        }

        /** @return array<string, mixed>|null */
        public function row_array(): ?array
        {
            return $this->rows[0] ?? null;
        }

        public function row(): ?object
        {
            return isset($this->rows[0]) ? (object) $this->rows[0] : null;
        }

        public function num_rows(): int
        {
            return count($this->rows);
        }
    }
}

if (! class_exists('GarudaTestCiDb', false)) {
    class GarudaTestCiDb
    {
        public bool $db_debug = false;
        private PDO $pdo;
        private int $lastAffected = 0;
        /** @var array{code:int, message:string} */
        private array $lastError = ['code' => 0, 'message' => ''];

        public function __construct(PDO $pdo)
        {
            $this->pdo = $pdo;
        }

        public function query(string $sql, array $params = [])
        {
            $this->lastError = ['code' => 0, 'message' => ''];
            try {
                $stmt = $this->pdo->prepare($sql);
                $stmt->execute($params);
                $this->lastAffected = $stmt->rowCount();
                if (preg_match('/^\s*(SELECT|PRAGMA|SHOW)\b/i', $sql) === 1) {
                    return new GarudaTestCiResult($stmt->fetchAll(PDO::FETCH_ASSOC));
                }

                return true;
            } catch (Throwable $e) {
                $this->lastError = ['code' => (int) $e->getCode(), 'message' => $e->getMessage()];

                return false;
            }
        }

        public function insert_id(): int
        {
            return (int) $this->pdo->lastInsertId();
        }

        public function affected_rows(): int
        {
            return $this->lastAffected;
        }

        public function trans_begin(): void
        {
            if (! $this->pdo->inTransaction()) {
                $this->pdo->beginTransaction();
            }
        }

        public function trans_commit(): void
        {
            if ($this->pdo->inTransaction()) {
                $this->pdo->commit();
            }
        }

        public function trans_rollback(): void
        {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
        }

        /** @return array{code:int, message:string} */
        public function error(): array
        {
            return $this->lastError;
        }
    }
}

if (! function_exists('garuda_test_create_sqlite_db')) {
    function garuda_test_create_sqlite_db(bool $seedDefaults = true): PDO
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

        $schemaSql = <<<'SQL'
        CREATE TABLE master_siswa (
            id_siswa INTEGER PRIMARY KEY AUTOINCREMENT,
            nisn TEXT NOT NULL UNIQUE,
            nis TEXT NOT NULL,
            nama TEXT NOT NULL,
            jenis_kelamin TEXT NULL,
            username TEXT NOT NULL,
            password TEXT NOT NULL,
            kelas_awal INTEGER NOT NULL DEFAULT 7,
            email TEXT NULL,
            nik TEXT NOT NULL DEFAULT '',
            warga_negara TEXT NOT NULL DEFAULT 'Indonesia',
            foto TEXT NULL,
            uid TEXT NOT NULL UNIQUE
        );

        CREATE TABLE buku_induk (
            id_siswa INTEGER PRIMARY KEY,
            uid TEXT NOT NULL,
            jml_saudara_kandung INTEGER NOT NULL DEFAULT 0,
            jml_saudara_tiri INTEGER NOT NULL DEFAULT 0,
            jml_saudara_angkat INTEGER NOT NULL DEFAULT 0,
            tinggal_bersama TEXT NOT NULL DEFAULT '1',
            status INTEGER DEFAULT 1
        );

        CREATE TABLE master_guru (
            id_guru INTEGER PRIMARY KEY AUTOINCREMENT,
            id_user INTEGER NULL,
            nip TEXT NOT NULL,
            nama_guru TEXT NOT NULL,
            email TEXT NULL,
            kode_guru TEXT NULL,
            username TEXT NULL,
            password TEXT NULL,
            foto TEXT NULL
        );

        CREATE TABLE master_mapel (
            id_mapel INTEGER PRIMARY KEY AUTOINCREMENT,
            nama_mapel TEXT NOT NULL,
            kode TEXT NULL,
            kelompok TEXT NOT NULL DEFAULT '-',
            bobot_p INTEGER NOT NULL DEFAULT 0,
            bobot_k INTEGER NOT NULL DEFAULT 0,
            jenjang INTEGER NOT NULL DEFAULT 0,
            urutan INTEGER NOT NULL DEFAULT 1,
            status INTEGER NOT NULL DEFAULT 1,
            deletable INTEGER NOT NULL DEFAULT 1,
            urutan_tampil INTEGER NULL
        );

        CREATE TABLE master_kelas (
            id_kelas INTEGER PRIMARY KEY AUTOINCREMENT,
            id_tp INTEGER NOT NULL,
            id_smt INTEGER NOT NULL,
            nama_kelas TEXT NOT NULL,
            kode_kelas TEXT NULL,
            jurusan_id INTEGER NULL DEFAULT 0,
            level_id INTEGER NOT NULL,
            guru_id INTEGER NULL,
            siswa_id INTEGER NULL,
            jumlah_siswa TEXT NULL,
            set_siswa TEXT DEFAULT '0'
        );

        CREATE TABLE kelas_siswa (
            id_kelas_siswa INTEGER PRIMARY KEY AUTOINCREMENT,
            id_tp INTEGER NOT NULL,
            id_smt INTEGER NOT NULL,
            id_siswa INTEGER NULL,
            id_kelas INTEGER NULL
        );

        CREATE TABLE level_kelas (
            id_level INTEGER PRIMARY KEY AUTOINCREMENT,
            level TEXT NULL
        );

        CREATE TABLE master_tp (
            id_tp INTEGER PRIMARY KEY AUTOINCREMENT,
            tahun TEXT NOT NULL,
            active INTEGER NOT NULL DEFAULT 0
        );

        CREATE TABLE master_smt (
            id_smt INTEGER PRIMARY KEY AUTOINCREMENT,
            smt TEXT NOT NULL,
            nama_smt TEXT NOT NULL,
            active INTEGER NOT NULL DEFAULT 0
        );

        CREATE TABLE users (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            ip_address TEXT NOT NULL DEFAULT '127.0.0.1',
            username TEXT NULL UNIQUE,
            password TEXT NOT NULL,
            email TEXT NULL,
            activation_selector TEXT NULL,
            activation_code TEXT NULL,
            forgotten_password_selector TEXT NULL,
            forgotten_password_code TEXT NULL,
            forgotten_password_time INTEGER NULL,
            remember_selector TEXT NULL,
            remember_code TEXT NULL,
            created_on INTEGER NOT NULL DEFAULT 0,
            last_login INTEGER NULL,
            active INTEGER NULL DEFAULT 1,
            first_name TEXT NULL,
            last_name TEXT NULL,
            company TEXT NULL,
            phone TEXT NULL
        );

        CREATE TABLE groups (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL,
            description TEXT NOT NULL
        );

        CREATE TABLE users_groups (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL,
            group_id INTEGER NOT NULL,
            UNIQUE(user_id, group_id)
        );

        CREATE TABLE cbt_jenis (
            id_jenis INTEGER PRIMARY KEY AUTOINCREMENT,
            nama_jenis TEXT NOT NULL,
            kode_jenis TEXT NOT NULL
        );

        CREATE TABLE cbt_bank_soal (
            id_bank INTEGER PRIMARY KEY AUTOINCREMENT,
            bank_jenis_id INTEGER NOT NULL DEFAULT 0,
            bank_kode TEXT NOT NULL UNIQUE,
            bank_level TEXT NOT NULL,
            bank_kelas TEXT NOT NULL,
            bank_mapel_id INTEGER NULL,
            bank_jurusan_id INTEGER NOT NULL DEFAULT 0,
            bank_guru_id INTEGER NULL,
            bank_nama TEXT NOT NULL,
            kkm INTEGER DEFAULT 0,
            jml_soal INTEGER NOT NULL DEFAULT 0,
            jml_esai INTEGER NOT NULL DEFAULT 0,
            tampil_pg INTEGER NOT NULL DEFAULT 0,
            tampil_esai INTEGER NOT NULL DEFAULT 0,
            bobot_pg INTEGER NOT NULL DEFAULT 0,
            bobot_esai INTEGER NOT NULL DEFAULT 0,
            opsi INTEGER NOT NULL DEFAULT 0,
            date TEXT DEFAULT CURRENT_TIMESTAMP,
            status INTEGER NOT NULL DEFAULT 0,
            soal_agama TEXT NULL,
            id_tp INTEGER NOT NULL,
            id_smt INTEGER NOT NULL,
            deskripsi TEXT NULL,
            jml_kompleks INTEGER NOT NULL DEFAULT 0,
            tampil_kompleks INTEGER NOT NULL DEFAULT 0,
            bobot_kompleks INTEGER NOT NULL DEFAULT 0,
            jml_jodohkan INTEGER NOT NULL DEFAULT 0,
            tampil_jodohkan INTEGER NOT NULL DEFAULT 0,
            bobot_jodohkan INTEGER NOT NULL DEFAULT 0,
            jml_isian INTEGER NOT NULL DEFAULT 0,
            tampil_isian INTEGER NOT NULL DEFAULT 0,
            bobot_isian INTEGER NOT NULL DEFAULT 0,
            status_soal INTEGER NOT NULL DEFAULT 0
        );

        CREATE TABLE cbt_jadwal (
            id_jadwal INTEGER PRIMARY KEY AUTOINCREMENT,
            id_tp TEXT NOT NULL,
            id_smt TEXT NOT NULL,
            id_bank INTEGER NULL UNIQUE,
            id_jenis INTEGER NULL,
            tgl_mulai TEXT NOT NULL,
            tgl_selesai TEXT NOT NULL,
            durasi_ujian INTEGER NOT NULL,
            pengawas TEXT NULL,
            acak_soal INTEGER NOT NULL DEFAULT 1,
            acak_opsi INTEGER NOT NULL DEFAULT 1,
            hasil_tampil INTEGER NOT NULL DEFAULT 0,
            token INTEGER NOT NULL DEFAULT 1,
            status INTEGER NOT NULL DEFAULT 0,
            ulang INTEGER NOT NULL DEFAULT 0,
            reset_login INTEGER NOT NULL DEFAULT 0,
            rekap INTEGER NOT NULL DEFAULT 0,
            jam_ke INTEGER NOT NULL DEFAULT 0,
            jarak INTEGER NOT NULL DEFAULT 0,
            time_create TEXT NULL
        );

        CREATE TABLE cbt_durasi_siswa (
            id_durasi INTEGER PRIMARY KEY AUTOINCREMENT,
            id_siswa INTEGER NULL,
            id_jadwal INTEGER NULL,
            status INTEGER NOT NULL DEFAULT 0,
            lama_ujian TEXT NULL,
            mulai TEXT NULL,
            selesai TEXT NULL,
            reset INTEGER NOT NULL DEFAULT 0,
            time_create TEXT NULL
        );

        CREATE TABLE cbt_nilai (
            id_nilai INTEGER PRIMARY KEY AUTOINCREMENT,
            pg_benar INTEGER DEFAULT 0,
            pg_nilai TEXT DEFAULT '0',
            essai_nilai TEXT DEFAULT '0',
            id_siswa INTEGER NULL,
            id_jadwal INTEGER NULL,
            kompleks_nilai TEXT DEFAULT '0',
            jodohkan_nilai TEXT DEFAULT '0',
            isian_nilai TEXT DEFAULT '0',
            dikoreksi INTEGER NOT NULL DEFAULT 0,
            time_create TEXT NULL
        );

        CREATE TABLE cbt_soal_siswa (
            id_soal_siswa TEXT PRIMARY KEY,
            id_bank INTEGER NULL,
            id_jadwal INTEGER NULL,
            id_soal INTEGER NULL,
            id_siswa INTEGER NULL,
            jenis_soal INTEGER NOT NULL,
            no_soal_alias INTEGER NOT NULL DEFAULT 1,
            opsi_alias_a TEXT NULL,
            opsi_alias_b TEXT NULL,
            opsi_alias_c TEXT NULL,
            opsi_alias_d TEXT NULL,
            opsi_alias_e TEXT NULL,
            jawaban_alias TEXT NULL,
            jawaban_siswa TEXT NULL,
            jawaban_benar TEXT NULL,
            point_essai INTEGER DEFAULT 0,
            soal_end INTEGER NOT NULL DEFAULT 0,
            point_soal TEXT NOT NULL DEFAULT '0',
            nilai_koreksi TEXT NOT NULL DEFAULT '0',
            nilai_otomatis INTEGER NOT NULL DEFAULT 0,
            time_create TEXT NULL
        );

        CREATE TABLE cbt_soal (
            id_soal INTEGER PRIMARY KEY AUTOINCREMENT,
            bank_id INTEGER NULL,
            mapel_id INTEGER DEFAULT 0,
            jenis INTEGER NOT NULL,
            nomor_soal INTEGER DEFAULT 0,
            soal TEXT NULL,
            jawaban TEXT NULL,
            tampilkan INTEGER NOT NULL DEFAULT 0,
            deskripsi TEXT NOT NULL DEFAULT ''
        );

        CREATE TABLE cbt_ruang (
            id_ruang INTEGER PRIMARY KEY AUTOINCREMENT,
            nama_ruang TEXT NOT NULL,
            kode_ruang TEXT NOT NULL
        );

        CREATE TABLE cbt_sesi (
            id_sesi INTEGER PRIMARY KEY AUTOINCREMENT,
            nama_sesi TEXT NOT NULL,
            kode_sesi TEXT NOT NULL,
            waktu_mulai TEXT NOT NULL,
            waktu_akhir TEXT NOT NULL,
            aktif INTEGER NOT NULL DEFAULT 1
        );

        CREATE TABLE cbt_sesi_siswa (
            siswa_id INTEGER PRIMARY KEY,
            kelas_id INTEGER NULL,
            ruang_id INTEGER NOT NULL,
            sesi_id INTEGER NOT NULL,
            tp_id INTEGER NOT NULL,
            smt_id INTEGER NOT NULL
        );

        CREATE TABLE cbt_nomor_peserta (
            id_nomor INTEGER PRIMARY KEY AUTOINCREMENT,
            id_siswa INTEGER NULL,
            id_tp INTEGER NOT NULL,
            id_smt INTEGER NOT NULL DEFAULT 1,
            nomor_peserta TEXT NOT NULL
        );

        CREATE TABLE cbt_token (
            token TEXT NOT NULL,
            auto INTEGER NOT NULL DEFAULT 0,
            id_token INTEGER PRIMARY KEY AUTOINCREMENT,
            jarak INTEGER NOT NULL DEFAULT 0,
            updated TEXT DEFAULT ''
        );

        CREATE TABLE integration_student_links (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            participant_type TEXT NOT NULL,
            workspace_participant_id TEXT NOT NULL,
            id_siswa INTEGER NOT NULL UNIQUE,
            participant_code TEXT NOT NULL,
            is_temporary INTEGER NOT NULL DEFAULT 0,
            expires_at TEXT NULL,
            is_active INTEGER NOT NULL DEFAULT 1,
            linked_at TEXT NOT NULL,
            updated_at TEXT NOT NULL,
            UNIQUE(participant_type, workspace_participant_id)
        );

        CREATE TABLE integration_teacher_links (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            workspace_user_id INTEGER NOT NULL UNIQUE,
            id_guru INTEGER NOT NULL UNIQUE,
            id_user INTEGER NOT NULL,
            nip_nik TEXT NOT NULL,
            is_active INTEGER NOT NULL DEFAULT 1,
            linked_at TEXT NOT NULL,
            updated_at TEXT NOT NULL
        );

        CREATE TABLE integration_exam_events (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            event_source TEXT NOT NULL,
            workspace_event_id TEXT NOT NULL,
            audience_type TEXT NOT NULL DEFAULT 'internal_student',
            id_jadwal INTEGER NOT NULL UNIQUE,
            id_bank INTEGER NOT NULL,
            id_tp INTEGER NOT NULL,
            id_smt INTEGER NOT NULL,
            virtual_class_id INTEGER NULL,
            starts_at TEXT NULL,
            ends_at TEXT NULL,
            allowed_student_ids TEXT NULL,
            allowed_teacher_ids TEXT NULL,
            require_token INTEGER NOT NULL DEFAULT 1,
            grading_closed INTEGER NOT NULL DEFAULT 0,
            last_synced_at TEXT NOT NULL,
            UNIQUE(event_source, workspace_event_id)
        );

        CREATE TABLE integration_cbt_attempts (
            attempt_id TEXT PRIMARY KEY,
            event_source TEXT NOT NULL,
            workspace_event_id TEXT NOT NULL,
            id_jadwal INTEGER NOT NULL,
            id_siswa INTEGER NOT NULL,
            participant_type TEXT NOT NULL,
            workspace_participant_id TEXT NOT NULL,
            attempt_number INTEGER NOT NULL,
            is_active INTEGER NOT NULL DEFAULT 1,
            attempt_status TEXT NOT NULL,
            grading_status TEXT NOT NULL DEFAULT 'pending_grading',
            grading_revision INTEGER NOT NULL DEFAULT 0,
            pg_nilai REAL NOT NULL DEFAULT 0,
            kompleks_nilai REAL NOT NULL DEFAULT 0,
            jodohkan_nilai REAL NOT NULL DEFAULT 0,
            isian_nilai REAL NOT NULL DEFAULT 0,
            essai_nilai REAL NOT NULL DEFAULT 0,
            total_nilai REAL NOT NULL DEFAULT 0,
            started_at TEXT NULL,
            finished_at TEXT NULL,
            graded_at TEXT NULL,
            created_at TEXT NOT NULL,
            updated_at TEXT NOT NULL,
            UNIQUE(id_jadwal, id_siswa, attempt_number)
        );

        CREATE TABLE integration_result_outbox (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            attempt_id TEXT NOT NULL,
            grading_revision INTEGER NOT NULL,
            payload_json TEXT NOT NULL,
            status TEXT NOT NULL DEFAULT 'pending',
            attempts INTEGER NOT NULL DEFAULT 0,
            next_retry_at TEXT NULL,
            last_error TEXT NULL,
            sent_at TEXT NULL,
            created_at TEXT NOT NULL,
            updated_at TEXT NOT NULL,
            UNIQUE(attempt_id, grading_revision)
        );

        CREATE TABLE integration_nonces (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            integration_key TEXT NOT NULL,
            nonce TEXT NOT NULL,
            expires_at TEXT NOT NULL,
            created_at TEXT NOT NULL,
            UNIQUE(integration_key, nonce)
        );

        CREATE TABLE level_guru (
            id_level INTEGER PRIMARY KEY AUTOINCREMENT,
            level TEXT NULL
        );

        CREATE TABLE jabatan_guru (
            id_jabatan_guru TEXT PRIMARY KEY,
            id_guru INTEGER NULL,
            id_jabatan INTEGER NOT NULL,
            id_kelas INTEGER NULL DEFAULT 0,
            mapel_kelas TEXT NULL,
            ekstra_kelas TEXT NULL,
            id_tp INTEGER NOT NULL,
            id_smt INTEGER NOT NULL
        );

        CREATE TABLE cbt_pengawas (
            id_pengawas TEXT PRIMARY KEY,
            id_jadwal TEXT NOT NULL,
            id_tp INTEGER NOT NULL,
            id_smt INTEGER NOT NULL,
            id_ruang TEXT NOT NULL,
            id_sesi TEXT NOT NULL,
            id_guru TEXT NOT NULL
        );

        CREATE TABLE kelas_jadwal_kbm (
            id_kbm INTEGER PRIMARY KEY,
            id_tp INTEGER NOT NULL,
            id_smt INTEGER NOT NULL,
            id_kelas INTEGER NULL,
            kbm_jam_pel INTEGER NOT NULL,
            kbm_jam_mulai TEXT NOT NULL,
            kbm_jml_mapel_hari INTEGER NOT NULL,
            istirahat TEXT NULL
        );

        CREATE TABLE kelas_jadwal_mapel (
            id_jadwal INTEGER PRIMARY KEY,
            id_tp INTEGER NOT NULL,
            id_smt INTEGER NOT NULL,
            id_kelas INTEGER NULL,
            id_hari INTEGER NOT NULL,
            jam_ke INTEGER NOT NULL,
            id_mapel INTEGER NULL
        );

        CREATE TABLE setting (
            id_setting INTEGER PRIMARY KEY,
            kode_sekolah TEXT NULL,
            sekolah TEXT NULL,
            npsn TEXT NULL,
            nss TEXT NULL,
            jenjang INTEGER NULL,
            kepsek TEXT NULL,
            nip TEXT NULL,
            tanda_tangan TEXT NULL,
            alamat TEXT NULL,
            desa TEXT NULL,
            kecamatan TEXT NULL,
            kota TEXT NULL,
            provinsi TEXT NULL,
            kode_pos INTEGER NULL,
            telp TEXT NULL,
            fax TEXT NULL,
            web TEXT NULL,
            email TEXT NULL,
            nama_aplikasi TEXT NULL,
            logo_kanan TEXT NULL,
            logo_kiri TEXT NULL,
            satuan_pendidikan TEXT NULL
        );
        SQL;

        $pdo->exec($schemaSql);

        if ($seedDefaults) {
            $pdo->exec("INSERT INTO groups (id, name, description) VALUES (1, 'admin', 'Administrator'), (2, 'guru', 'Pembuat Soal dan ujian'), (3, 'siswa', 'Peserta Ujian')");
            $pdo->exec("INSERT INTO level_kelas (id_level, level) VALUES (7, '7'), (8, '8'), (9, '9')");
            $pdo->exec("INSERT INTO cbt_jenis (id_jenis, nama_jenis, kode_jenis) VALUES (1, 'Penilaian Harian', 'PH'), (2, 'Penilaian Tengah Semester', 'PTS'), (3, 'Penilaian Akhir Semester', 'PAS'), (4, 'Penilaian Akhir Tahun', 'PAT'), (5, 'Ujian Madrasah Berbasis Komputer', 'UMBK'), (6, 'Try Out', 'TO'), (7, 'Simulasi', 'SIML')");
            $pdo->exec("INSERT INTO master_tp (id_tp, tahun, active) VALUES (1, '2026/2027', 1)");
            $pdo->exec("INSERT INTO master_smt (id_smt, smt, nama_smt, active) VALUES (1, 'Ganjil', 'I (satu)', 1), (2, 'Genap', 'II (dua)', 0)");
            $pdo->exec("INSERT INTO cbt_ruang (id_ruang, nama_ruang, kode_ruang) VALUES (1, 'Ruang 1', 'R1')");
            $pdo->exec("INSERT INTO cbt_sesi (id_sesi, nama_sesi, kode_sesi, waktu_mulai, waktu_akhir, aktif) VALUES (1, 'Sesi 1', 'S1', '07:00:00', '17:00:00', 1)");
            $pdo->exec("INSERT INTO level_guru (id_level, level) VALUES (1, 'Kepala Sekolah'), (2, 'Wakil Kepala Sekolah'), (3, 'Bimbingan Konseling'), (4, 'Walikelas'), (5, 'Guru')");
            $pdo->exec("INSERT INTO setting (id_setting, sekolah, nama_aplikasi) VALUES (1, 'MTsN Default', 'GarudaCBT')");
        }

        return $pdo;
    }
}

if (! function_exists('garuda_test_make_ci_stub')) {
    /**
     * @param array<string, mixed> $opts
     */
    function garuda_test_make_ci_stub(PDO $pdo, array $opts = []): object
    {
        $sessionData = $opts['session'] ?? [];
        $class = (string) ($opts['class'] ?? '');
        $method = (string) ($opts['method'] ?? 'index');
        $segments = $opts['segments'] ?? [];
        $loggedIn = (bool) ($opts['logged_in'] ?? true);
        $isAdmin = (bool) ($opts['is_admin'] ?? false);
        $groups = (array) ($opts['groups'] ?? []);

        $ci = new stdClass();
        $ci->db = new GarudaTestCiDb($pdo);
        $ci->session = new GarudaTestSession($sessionData);
        $ci->ion_auth = new GarudaTestIonAuth($loggedIn, $isAdmin, $groups);
        $ci->integration_model = new Integration_model($pdo);
        $ci->Integration_model = $ci->integration_model;
        if (isset($opts['integration_client'])) {
            $ci->integration_client = $opts['integration_client'];
        }

        $ci->router = new class($class, $method) {
            public string $class;
            public string $method;
            public string $directory = '';

            public function __construct(string $class, string $method)
            {
                $this->class = $class;
                $this->method = $method;
            }
        };

        $ci->uri = new class($segments) {
            /** @var array<int, string> */
            private array $segments;

            /** @param array<int, string> $segments */
            public function __construct(array $segments)
            {
                $this->segments = $segments;
            }

            public function segment(int $n): ?string
            {
                return $this->segments[$n] ?? null;
            }

            /** @return array<int, string> */
            public function segment_array(): array
            {
                return $this->segments;
            }
        };

        $ci->load = new class($ci) {
            private object $ci;

            public function __construct(object $ci)
            {
                $this->ci = $ci;
            }

            public function model(string $name): void
            {
                if (strtolower($name) === 'integration_model' && isset($this->ci->integration_model)) {
                    $this->ci->Integration_model = $this->ci->integration_model;
                }
            }
        };

        return $ci;
    }
}
