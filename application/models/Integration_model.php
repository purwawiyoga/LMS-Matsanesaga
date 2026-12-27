<?php

defined('BASEPATH') || define('INTEGRATION_MODEL_STANDALONE', true);

if (! class_exists('CI_Model', false)) {
    if (defined('BASEPATH') && is_file(BASEPATH . 'core/Model.php')) {
        require_once BASEPATH . 'core/Model.php';
    } else {
        class CI_Model
        {
        }
    }
}

class IntegrationValidationException extends RuntimeException
{
    private string $errorCode;
    private int $httpStatus;
    /** @var array<string, mixed> */
    private array $context;

    /**
     * @param array<string, mixed> $context
     */
    public function __construct(string $errorCode, string $message, int $httpStatus = 422, array $context = [])
    {
        parent::__construct($message, $httpStatus);
        $this->errorCode = $errorCode;
        $this->httpStatus = $httpStatus;
        $this->context = $context;
    }

    public function getErrorCode(): string
    {
        return $this->errorCode;
    }

    public function getHttpStatus(): int
    {
        return $this->httpStatus;
    }

    /**
     * @return array<string, mixed>
     */
    public function getContext(): array
    {
        return $this->context;
    }
}

class Integration_model extends CI_Model
{
    private ?PDO $pdo = null;
    private ?mysqli $mysqli = null;
    private string $driver = 'mysql';
    private int $txDepth = 0;
    private ?string $uploadBaseDir = null;

    public function __construct($connection = null)
    {
        if ($connection !== null) {
            $this->setConnection($connection);
        }
    }

    public function setUploadBaseDir(?string $dir): self
    {
        $this->uploadBaseDir = $dir !== null && trim($dir) !== '' ? rtrim($dir, '/\\') : null;

        return $this;
    }

    private function resolveUploadBaseDir(): string
    {
        if ($this->uploadBaseDir !== null) {
            return $this->uploadBaseDir;
        }

        return dirname(dirname(__DIR__));
    }

    /**
     * Validate and persist a base64 raster image data URI under uploads/{subDir}/.
     */
    private function storeSyncedImage(string $dataUri, string $subDir, string $filePrefix, int $maxBytes): ?string
    {
        $trimmed = trim($dataUri);
        if ($trimmed === '' || preg_match('/^data:image\/(?:jpeg|jpg|png|webp|gif);base64,(.+)$/is', $trimmed, $matches) !== 1) {
            return null;
        }

        $bytes = base64_decode(preg_replace('/\s+/', '', $matches[1]) ?? '', true);
        if ($bytes === false || $bytes === '' || strlen($bytes) > $maxBytes) {
            return null;
        }

        $info = @getimagesizefromstring($bytes);
        if (! is_array($info)) {
            return null;
        }

        $extByType = [
            IMAGETYPE_JPEG => 'jpg',
            IMAGETYPE_PNG => 'png',
            IMAGETYPE_WEBP => 'webp',
            IMAGETYPE_GIF => 'gif',
        ];
        $imageType = (int) ($info[2] ?? 0);
        if (! array_key_exists($imageType, $extByType)) {
            return null;
        }

        $safeSubDir = trim((string) preg_replace('/[^a-z0-9_-]/i', '', $subDir));
        $safePrefix = trim((string) preg_replace('/[^a-z0-9_-]/i', '', $filePrefix));
        if ($safeSubDir === '' || $safePrefix === '') {
            return null;
        }

        $ext = $extByType[$imageType];
        $hash = substr(sha1($bytes), 0, 12);
        $fileName = "{$safePrefix}_{$hash}.{$ext}";
        $relativePath = "uploads/{$safeSubDir}/{$fileName}";

        $targetDir = $this->resolveUploadBaseDir() . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . $safeSubDir;
        if (! is_dir($targetDir) && ! @mkdir($targetDir, 0755, true) && ! is_dir($targetDir)) {
            return null;
        }

        $fullPath = $targetDir . DIRECTORY_SEPARATOR . $fileName;
        if (! is_file($fullPath)) {
            if (@file_put_contents($fullPath, $bytes, LOCK_EX) === false) {
                return null;
            }

            $oldFiles = @glob($targetDir . DIRECTORY_SEPARATOR . $safePrefix . '_*');
            if (is_array($oldFiles)) {
                foreach ($oldFiles as $oldFile) {
                    if (is_file($oldFile) && basename($oldFile) !== $fileName) {
                        @unlink($oldFile);
                    }
                }
            }
        }

        return $relativePath;
    }

    public function setConnection($connection): self
    {
        if ($connection instanceof PDO) {
            $this->pdo = $connection;
            $this->mysqli = null;
            $this->driver = strtolower((string) $connection->getAttribute(PDO::ATTR_DRIVER_NAME));
        } elseif ($connection instanceof mysqli) {
            $this->mysqli = $connection;
            $this->pdo = null;
            $this->driver = 'mysql';
        }

        return $this;
    }

    public function getDriver(): string
    {
        return $this->driver;
    }

    public function nowString(): string
    {
        $tz = new DateTimeZone('Asia/Jakarta');

        return (new DateTimeImmutable('now', $tz))->format('Y-m-d H:i:s');
    }

    public function utcNowString(?int $offsetSeconds = 0): string
    {
        $ts = time() + ($offsetSeconds ?? 0);

        return gmdate('Y-m-d H:i:s', $ts);
    }

    public function generateUuidV4(): string
    {
        $data = random_bytes(16);
        $data[6] = chr((ord($data[6]) & 0x0f) | 0x40);
        $data[8] = chr((ord($data[8]) & 0x3f) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
    }

    private function getCiDb(): ?object
    {
        if ($this->pdo !== null || $this->mysqli !== null) {
            return null;
        }

        if (property_exists($this, 'db') && is_object($this->db)) {
            return $this->db;
        }

        if (method_exists($this, '__get')) {
            try {
                $db = $this->__get('db');
                if (is_object($db)) {
                    return $db;
                }
            } catch (Throwable) {
                // Fall through when $this->db is not backed by an active CI instance
            }
        }

        if (function_exists('get_instance')) {
            $ci = @get_instance();
            if (is_object($ci) && isset($ci->db) && is_object($ci->db)) {
                return $ci->db;
            }
        }

        return null;
    }

    public function beginTransaction(): void
    {
        if ($this->txDepth > 0) {
            $this->txDepth++;

            return;
        }

        if ($this->pdo !== null) {
            $this->pdo->beginTransaction();
        } elseif ($this->mysqli !== null) {
            $this->mysqli->begin_transaction();
        } elseif (($ciDb = $this->getCiDb()) !== null) {
            $ciDb->trans_begin();
        }

        $this->txDepth = 1;
    }

    public function commit(): void
    {
        if ($this->txDepth <= 0) {
            return;
        }

        $this->txDepth--;
        if ($this->txDepth > 0) {
            return;
        }

        if ($this->pdo !== null) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->commit();
            }
        } elseif ($this->mysqli !== null) {
            $this->mysqli->commit();
        } elseif (($ciDb = $this->getCiDb()) !== null) {
            $ciDb->trans_commit();
        }
    }

    public function rollback(): void
    {
        if ($this->txDepth <= 0) {
            return;
        }

        $this->txDepth = 0;

        if ($this->pdo !== null) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
        } elseif ($this->mysqli !== null) {
            $this->mysqli->rollback();
        } elseif (($ciDb = $this->getCiDb()) !== null) {
            $ciDb->trans_rollback();
        }
    }

    /**
     * @template T
     * @param callable():T $callback
     * @return T
     */
    public function transaction(callable $callback)
    {
        $this->beginTransaction();
        try {
            $result = $callback();
            $this->commit();

            return $result;
        } catch (Throwable $e) {
            $this->rollback();
            throw $e;
        }
    }

    /**
     * @param array<int, mixed> $params
     * @return array<string, mixed>|null
     */
    public function fetchOne(string $sql, array $params = []): ?array
    {
        $rows = $this->fetchAll($sql, $params);

        return $rows[0] ?? null;
    }

    /**
     * @param array<int, mixed> $params
     * @return array<int, array<string, mixed>>
     */
    public function fetchAll(string $sql, array $params = []): array
    {
        if ($this->pdo !== null) {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            return is_array($rows) ? $rows : [];
        }

        if ($this->mysqli !== null) {
            $stmt = $this->prepareMysqli($sql, $params);
            $stmt->execute();
            $result = $stmt->get_result();
            $rows = $result ? $result->fetch_all(MYSQLI_ASSOC) : [];
            $stmt->close();

            return is_array($rows) ? $rows : [];
        }

        $ciDb = $this->getCiDb();
        if ($ciDb === null) {
            throw new RuntimeException('Database connection is not initialized.');
        }

        $query = $ciDb->query($sql, $params);

        return $query ? $query->result_array() : [];
    }

    /**
     * @param array<int, mixed> $params
     */
    public function execute(string $sql, array $params = []): int
    {
        if ($this->pdo !== null) {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);

            return $stmt->rowCount();
        }

        if ($this->mysqli !== null) {
            $stmt = $this->prepareMysqli($sql, $params);
            $stmt->execute();
            $affected = $stmt->affected_rows;
            $stmt->close();

            return max(0, (int) $affected);
        }

        $ciDb = $this->getCiDb();
        if ($ciDb === null) {
            throw new RuntimeException('Database connection is not initialized.');
        }

        $ciDb->query($sql, $params);

        return (int) $ciDb->affected_rows();
    }

    /**
     * @param array<string, mixed> $data
     */
    public function insertRow(string $table, array $data): int
    {
        $columns = array_keys($data);
        $placeholders = implode(', ', array_fill(0, count($columns), '?'));
        $colSql = implode(', ', array_map(static fn (string $c): string => "`{$c}`", $columns));
        $sql = "INSERT INTO `{$table}` ({$colSql}) VALUES ({$placeholders})";
        $values = array_values($data);

        if ($this->pdo !== null) {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($values);

            return (int) $this->pdo->lastInsertId();
        }

        if ($this->mysqli !== null) {
            $stmt = $this->prepareMysqli($sql, $values);
            $stmt->execute();
            $insertId = (int) $this->mysqli->insert_id;
            $stmt->close();

            return $insertId;
        }

        $ciDb = $this->getCiDb();
        if ($ciDb === null) {
            throw new RuntimeException('Database connection is not initialized.');
        }

        $ciDb->query($sql, $values);

        return (int) $ciDb->insert_id();
    }

    /**
     * @param array<int, mixed> $params
     */
    private function prepareMysqli(string $sql, array $params): mysqli_stmt
    {
        if ($this->mysqli === null) {
            throw new RuntimeException('mysqli connection not initialized.');
        }

        $stmt = $this->mysqli->prepare($sql);
        if ($stmt === false) {
            throw new RuntimeException('MySQLi prepare failed: ' . $this->mysqli->error);
        }

        if ($params !== []) {
            $types = '';
            $bound = [];
            foreach ($params as $value) {
                if (is_int($value) || is_bool($value)) {
                    $types .= 'i';
                    $bound[] = (int) $value;
                } elseif (is_float($value)) {
                    $types .= 'd';
                    $bound[] = $value;
                } else {
                    $types .= 's';
                    $bound[] = $value === null ? null : (string) $value;
                }
            }
            $stmt->bind_param($types, ...$bound);
        }

        return $stmt;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getActiveTerm(): ?array
    {
        $tp = $this->fetchOne('SELECT id_tp, tahun, active FROM master_tp WHERE active = 1 ORDER BY id_tp DESC LIMIT 1');
        $smt = $this->fetchOne('SELECT id_smt, smt, nama_smt, active FROM master_smt WHERE active = 1 ORDER BY id_smt DESC LIMIT 1');

        if ($tp === null || $smt === null) {
            return null;
        }

        return [
            'id_tp' => (int) $tp['id_tp'],
            'tahun' => (string) $tp['tahun'],
            'id_smt' => (int) $smt['id_smt'],
            'smt' => (string) $smt['smt'],
            'nama_smt' => (string) ($smt['nama_smt'] ?? $smt['smt']),
        ];
    }

    /**
     * @return array{valid:bool, active_term:?array<string,mixed>, message:?string}
     */
    public function validateActiveTerm(string $academicYear, string $semester): array
    {
        $active = $this->getActiveTerm();
        if ($active === null) {
            return [
                'valid' => false,
                'active_term' => null,
                'message' => 'Tahun pelajaran / semester aktif belum dikonfigurasi di GarudaCBT.',
            ];
        }

        $normYearExpected = trim($academicYear);
        $normYearActual = trim((string) $active['tahun']);
        $normSmtExpected = $this->normalizeSemester($semester);
        $normSmtActual = $this->normalizeSemester((string) $active['smt']);

        if ($normYearExpected !== $normYearActual) {
            return [
                'valid' => false,
                'active_term' => $active,
                'message' => sprintf(
                    'Tahun/semester aktif GarudaCBT (%s %s) tidak sesuai dengan event Workspace (%s %s).',
                    $normYearActual,
                    (string) $active['smt'],
                    $normYearExpected,
                    $semester
                ),
            ];
        }

        // Numeric SKS semesters (1..12) and combined mode ('aktif'/'sks') map onto GarudaCBT's active term
        if ($normSmtExpected !== 'sks' && $normSmtExpected !== $normSmtActual) {
            return [
                'valid' => false,
                'active_term' => $active,
                'message' => sprintf(
                    'Tahun/semester aktif GarudaCBT (%s %s) tidak sesuai dengan event Workspace (%s %s).',
                    $normYearActual,
                    (string) $active['smt'],
                    $normYearExpected,
                    $semester
                ),
            ];
        }

        return [
            'valid' => true,
            'active_term' => $active,
            'message' => null,
        ];
    }

    private function normalizeSemester(string $value): string
    {
        $v = strtolower(trim($value));
        if ($v === '' || in_array($v, ['aktif', 'sks', 'semua'], true)) {
            return 'sks';
        }
        if (in_array($v, ['ganjil', 'i (satu)'], true)) {
            return 'ganjil';
        }
        if (in_array($v, ['genap', 'ii (dua)'], true)) {
            return 'genap';
        }
        if (preg_match('/^(?:semester\s*)?(\d{1,2})$/', $v, $matches) === 1) {
            $num = (int) $matches[1];
            if ($num >= 1 && $num <= 12) {
                return 'sks';
            }
        }
        $roman = trim((string) preg_replace('/^semester\s*/', '', $v));
        if (in_array($roman, ['i', 'ii', 'iii', 'iv', 'v', 'vi', 'vii', 'viii', 'ix', 'x', 'xi', 'xii'], true)) {
            return 'sks';
        }

        return $v;
    }

    public function resolveOrCreateJenis(string $examType): int
    {
        $code = strtoupper(trim($examType));
        if ($code === '') {
            $code = 'ASAS';
        }

        $row = $this->fetchOne('SELECT id_jenis FROM cbt_jenis WHERE UPPER(kode_jenis) = ? LIMIT 1', [$code]);
        if ($row !== null) {
            return (int) $row['id_jenis'];
        }

        if ($code === 'TRYOUT') {
            $toRow = $this->fetchOne("SELECT id_jenis FROM cbt_jenis WHERE UPPER(kode_jenis) = 'TO' LIMIT 1");
            if ($toRow !== null) {
                return (int) $toRow['id_jenis'];
            }
        }

        $labels = [
            'ASAS' => 'Asesmen Sumatif Akhir Semester',
            'ASAT' => 'Asesmen Sumatif Akhir Tahun',
            'AM' => 'Asesmen Madrasah',
            'TRYOUT' => 'Try Out',
            'UTS' => 'Ujian Tengah Semester',
            'UAS' => 'Ujian Akhir Semester',
            'TALENTA' => 'Matsanesaga Talenta',
            'PPDB' => 'Seleksi PPDB',
            'COMPETITION' => 'Kompetisi',
        ];

        $namaJenis = $labels[$code] ?? $code;

        return $this->insertRow('cbt_jenis', [
            'nama_jenis' => substr($namaJenis, 0, 50),
            'kode_jenis' => substr($code, 0, 10),
        ]);
    }

    public function resolveOrCreateMapel(string $subjectName, ?string $subjectCode = null): int
    {
        $cleanName = trim($subjectName);
        if ($cleanName === '') {
            $cleanName = 'Mata Pelajaran';
        }
        $cleanCode = $subjectCode !== null ? trim($subjectCode) : '';

        $row = $this->fetchOne(
            'SELECT id_mapel FROM master_mapel WHERE LOWER(nama_mapel) = ? LIMIT 1',
            [strtolower($cleanName)]
        );
        if ($row !== null) {
            return (int) $row['id_mapel'];
        }

        if ($cleanCode !== '') {
            $byCode = $this->fetchOne(
                'SELECT id_mapel FROM master_mapel WHERE LOWER(kode) = ? LIMIT 1',
                [strtolower($cleanCode)]
            );
            if ($byCode !== null) {
                return (int) $byCode['id_mapel'];
            }
        }

        $maxOrderRow = $this->fetchOne('SELECT COALESCE(MAX(urutan), 0) AS max_urutan FROM master_mapel');
        $nextOrder = ((int) ($maxOrderRow['max_urutan'] ?? 0)) + 1;
        $fallbackCode = $cleanCode !== '' ? $cleanCode : strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $cleanName) ?: 'MP', 0, 10));

        return $this->insertRow('master_mapel', [
            'nama_mapel' => substr($cleanName, 0, 50),
            'kode' => substr($fallbackCode, 0, 20),
            'kelompok' => 'A',
            'bobot_p' => 0,
            'bobot_k' => 0,
            'jenjang' => 0,
            'urutan' => $nextOrder,
            'status' => 1,
            'deletable' => 1,
            'urutan_tampil' => $nextOrder,
        ]);
    }

    public function resolveLevelId(int $grade): int
    {
        $levelStr = (string) max(1, $grade);
        $row = $this->fetchOne('SELECT id_level FROM level_kelas WHERE level = ? LIMIT 1', [$levelStr]);
        if ($row !== null) {
            return (int) $row['id_level'];
        }

        return $this->insertRow('level_kelas', [
            'level' => substr($levelStr, 0, 2),
        ]);
    }

    public function resolveOrCreateKelas(int $idTp, int $idSmt, string $groupLabel, int $grade): int
    {
        $cleanName = substr(trim($groupLabel) !== '' ? trim($groupLabel) : 'UMUM', 0, 30);
        $cleanCode = substr(preg_replace('/\s+/', '-', strtoupper($cleanName)) ?: $cleanName, 0, 20);

        $row = $this->fetchOne(
            'SELECT id_kelas FROM master_kelas WHERE id_tp = ? AND id_smt = ? AND LOWER(nama_kelas) = ? LIMIT 1',
            [$idTp, $idSmt, strtolower($cleanName)]
        );
        if ($row !== null) {
            return (int) $row['id_kelas'];
        }

        $levelId = $this->resolveLevelId($grade);

        return $this->insertRow('master_kelas', [
            'id_tp' => $idTp,
            'id_smt' => $idSmt,
            'nama_kelas' => $cleanName,
            'kode_kelas' => $cleanCode,
            'jurusan_id' => 0,
            'level_id' => $levelId,
            'guru_id' => 0,
            'siswa_id' => 0,
            'jumlah_siswa' => serialize([]),
            'set_siswa' => '0',
        ]);
    }

    /**
     * Rebuild master_kelas.jumlah_siswa serialized array from kelas_siswa for the given classes.
     *
     * @param array<int, int> $kelasIds
     */
    private function refreshKelasJumlahSiswa(int $idTp, int $idSmt, array $kelasIds): void
    {
        foreach (array_values(array_unique($kelasIds)) as $idKelas) {
            if ($idKelas <= 0) {
                continue;
            }
            $rows = $this->fetchAll(
                'SELECT id_siswa FROM kelas_siswa WHERE id_tp = ? AND id_smt = ? AND id_kelas = ? ORDER BY id_siswa ASC',
                [$idTp, $idSmt, $idKelas]
            );
            $items = [];
            foreach ($rows as $row) {
                if (isset($row['id_siswa'])) {
                    $items[] = ['id' => (string) $row['id_siswa']];
                }
            }
            $this->execute(
                'UPDATE master_kelas SET jumlah_siswa = ? WHERE id_kelas = ?',
                [serialize($items), $idKelas]
            );
        }
    }

    private function resolveGroupId(string $groupName, string $description): int
    {
        $row = $this->fetchOne('SELECT id FROM groups WHERE name = ? LIMIT 1', [$groupName]);
        if ($row !== null) {
            return (int) $row['id'];
        }

        return $this->insertRow('groups', [
            'name' => $groupName,
            'description' => $description,
        ]);
    }

    private function ensureUserGroup(int $userId, int $groupId): void
    {
        $exists = $this->fetchOne(
            'SELECT id FROM users_groups WHERE user_id = ? AND group_id = ? LIMIT 1',
            [$userId, $groupId]
        );
        if ($exists === null) {
            $this->insertRow('users_groups', [
                'user_id' => $userId,
                'group_id' => $groupId,
            ]);
        }
    }

    private function makeUnusablePasswordHash(): string
    {
        return '!SSO_DISABLED!' . bin2hex(random_bytes(24));
    }

    /**
     * @param array<string, mixed> $teacherData
     * @return array{id_guru:int, id_user:int}
     */
    public function upsertTeacher(array $teacherData): array
    {
        $workspaceUserId = (int) ($teacherData['workspace_user_id'] ?? 0);
        $nipNik = trim((string) ($teacherData['nip_nik'] ?? ''));
        $name = substr(trim((string) ($teacherData['name'] ?? 'Guru')), 0, 50);

        if ($workspaceUserId <= 0 || $nipNik === '') {
            throw new IntegrationValidationException('invalid_teacher', 'Teacher workspace_user_id and nip_nik are required.');
        }

        $now = $this->nowString();
        $username = substr('guru_' . preg_replace('/[^A-Za-z0-9_.-]/', '', $nipNik), 0, 50);
        $guruGroupId = $this->resolveGroupId('guru', 'Pembuat Soal dan ujian');

        $link = $this->fetchOne(
            'SELECT * FROM integration_teacher_links WHERE workspace_user_id = ? LIMIT 1',
            [$workspaceUserId]
        );

        $idGuru = null;
        $idUser = null;

        if ($link !== null) {
            $idGuru = (int) $link['id_guru'];
            $idUser = (int) $link['id_user'];
        } else {
            $existingGuru = $this->fetchOne(
                'SELECT id_guru, id_user FROM master_guru WHERE nip = ? LIMIT 1',
                [substr($nipNik, 0, 30)]
            );
            if ($existingGuru !== null) {
                $idGuru = (int) $existingGuru['id_guru'];
                $idUser = $existingGuru['id_user'] !== null ? (int) $existingGuru['id_user'] : null;
            }
        }

        if ($idUser !== null && $idUser > 0) {
            $userRow = $this->fetchOne('SELECT id FROM users WHERE id = ? LIMIT 1', [$idUser]);
            if ($userRow === null) {
                $idUser = null;
            }
        }

        if ($idUser === null) {
            $existingUser = $this->fetchOne('SELECT id FROM users WHERE username = ? LIMIT 1', [$username]);
            if ($existingUser !== null) {
                $idUser = (int) $existingUser['id'];
            } else {
                $idUser = $this->insertRow('users', [
                    'ip_address' => '127.0.0.1',
                    'username' => $username,
                    'password' => $this->makeUnusablePasswordHash(),
                    'email' => substr($username . '@cbt.local', 0, 254),
                    'created_on' => time(),
                    'active' => 1,
                    'first_name' => substr($name, 0, 50),
                    'last_name' => '',
                ]);
            }
        }

        $this->execute('UPDATE users SET active = 1, first_name = ? WHERE id = ?', [substr($name, 0, 50), $idUser]);
        $this->ensureUserGroup($idUser, $guruGroupId);

        if ($idGuru !== null && $idGuru > 0) {
            $this->execute(
                'UPDATE master_guru SET id_user = ?, nip = ?, nama_guru = ?, username = ? WHERE id_guru = ?',
                [$idUser, substr($nipNik, 0, 30), $name, $username, $idGuru]
            );
        } else {
            $idGuru = $this->insertRow('master_guru', [
                'id_user' => $idUser,
                'nip' => substr($nipNik, 0, 30),
                'nama_guru' => $name,
                'username' => $username,
                'password' => $this->makeUnusablePasswordHash(),
            ]);
        }

        if ($link !== null) {
            $this->execute(
                'UPDATE integration_teacher_links SET id_guru = ?, id_user = ?, nip_nik = ?, is_active = 1, updated_at = ? WHERE id = ?',
                [$idGuru, $idUser, substr($nipNik, 0, 50), $now, (int) $link['id']]
            );
        } else {
            $this->insertRow('integration_teacher_links', [
                'workspace_user_id' => $workspaceUserId,
                'id_guru' => $idGuru,
                'id_user' => $idUser,
                'nip_nik' => substr($nipNik, 0, 50),
                'is_active' => 1,
                'linked_at' => $now,
                'updated_at' => $now,
            ]);
        }

        if (isset($teacherData['photo_data']) && is_string($teacherData['photo_data']) && trim($teacherData['photo_data']) !== '') {
            $storedFoto = $this->storeSyncedImage($teacherData['photo_data'], 'profiles', 'guru_' . $idGuru, 307200);
            if ($storedFoto !== null) {
                try {
                    $this->execute('UPDATE master_guru SET foto = ? WHERE id_guru = ?', [$storedFoto, $idGuru]);
                } catch (Throwable) {
                    // Ignore when running against legacy minimal schemas lacking master_guru.foto
                }
            }
        }

        return ['id_guru' => $idGuru, 'id_user' => $idUser];
    }

    /**
     * @param array<string, mixed>|null $config
     * @param array<int, string> $defaults
     * @return array<int, string>
     */
    private function resolveAllowedList(?array $config, string $key, array $defaults): array
    {
        if ($config !== null && isset($config[$key]) && is_array($config[$key])) {
            return array_values(array_map('strval', $config[$key]));
        }

        return $defaults;
    }

    private function normalizeJakartaDateTime(?string $raw): ?string
    {
        if ($raw === null) {
            return null;
        }
        $trimmed = trim($raw);
        if ($trimmed === '') {
            return null;
        }

        try {
            $tz = new DateTimeZone('Asia/Jakarta');
            $dt = new DateTimeImmutable($trimmed, $tz);

            return $dt->setTimezone($tz)->format('Y-m-d H:i:s');
        } catch (Throwable $e) {
            return null;
        }
    }

    /**
     * @param array<string, mixed> $studentData
     * @param array<string, mixed>|null $config
     * @return array{id_siswa:int, id_user:int}
     */
    public function upsertStudent(array $studentData, int $idTp, int $idSmt, int $idKelas, ?array $config = null): array
    {
        $participantType = trim((string) ($studentData['participant_type'] ?? ''));
        $workspaceParticipantId = trim((string) ($studentData['workspace_participant_id'] ?? ''));
        $participantCode = trim((string) ($studentData['participant_code'] ?? ''));
        $nis = substr(trim((string) ($studentData['nis'] ?? $participantCode)), 0, 20);
        $name = substr(trim((string) ($studentData['name'] ?? 'Peserta')), 0, 50);
        $grade = max(1, (int) ($studentData['grade'] ?? 7));

        $enabledParticipantTypes = $this->resolveAllowedList(
            $config,
            'enabled_participant_types',
            ['student', 'competition_participant', 'ppdb_applicant']
        );
        if (! in_array($participantType, $enabledParticipantTypes, true)) {
            throw new IntegrationValidationException(
                'unsupported_participant_type',
                "Participant type '{$participantType}' is not enabled."
            );
        }

        $isTemporary = 0;
        $expiresAt = null;
        $customNomor = null;

        $explicitGarudaId = isset($studentData['garuda_entity_id']) && is_numeric($studentData['garuda_entity_id']) && (int) $studentData['garuda_entity_id'] > 0
            ? (int) $studentData['garuda_entity_id']
            : null;
        if ($explicitGarudaId === null && $participantType === 'student' && preg_match('/^GARUDA-(\d+)$/', $participantCode, $garudaMatch) === 1) {
            $explicitGarudaId = (int) $garudaMatch[1];
        }
        $hasValidTenDigitNisn = preg_match('/^\d{10}$/', $participantCode) === 1;
        $isManualGarudaLink = ($participantType === 'student' && $explicitGarudaId !== null);

        if ($participantType === 'student') {
            if ($workspaceParticipantId === '' || (! $hasValidTenDigitNisn && ! $isManualGarudaLink)) {
                throw new IntegrationValidationException(
                    'invalid_nisn',
                    "Participant '{$workspaceParticipantId}' must provide a valid 10-digit NISN."
                );
            }
        } elseif (in_array($participantType, ['competition_participant', 'ppdb_applicant'], true)) {
            $label = $participantType === 'ppdb_applicant' ? 'PPDB applicant' : 'Competition participant';
            if ($workspaceParticipantId === '' || preg_match('/^[A-Za-z][A-Za-z0-9_-]{3,31}$/', $participantCode) !== 1) {
                throw new IntegrationValidationException(
                    'invalid_participant_code',
                    "{$label} '{$workspaceParticipantId}' must provide a prefixed alphanumeric participant_code (4-32 chars)."
                );
            }
            $isTemporary = 1;
            $expiresAt = $this->normalizeJakartaDateTime(
                isset($studentData['expires_at']) ? (string) $studentData['expires_at'] : null
            );
            $customNomor = substr($participantCode, 0, 20);
        } else {
            throw new IntegrationValidationException(
                'unsupported_participant_type',
                "Participant type '{$participantType}' is not supported."
            );
        }

        $now = $this->nowString();
        $siswaGroupId = $this->resolveGroupId('siswa', 'Peserta Ujian');

        $link = $this->fetchOne(
            'SELECT * FROM integration_student_links WHERE participant_type = ? AND workspace_participant_id = ? LIMIT 1',
            [$participantType, $workspaceParticipantId]
        );

        $idSiswa = null;
        $manualTarget = null;
        if ($isManualGarudaLink) {
            $manualTarget = $this->fetchOne(
                'SELECT id_siswa, nisn, nis, username, uid FROM master_siswa WHERE id_siswa = ? LIMIT 1',
                [$explicitGarudaId]
            );
            if ($manualTarget === null) {
                throw new IntegrationValidationException(
                    'manual_link_not_found',
                    "Master siswa ID {$explicitGarudaId} tidak ditemukan di GarudaCBT."
                );
            }
            $otherLink = $this->fetchOne(
                'SELECT * FROM integration_student_links WHERE id_siswa = ? LIMIT 1',
                [$explicitGarudaId]
            );
            if ($otherLink !== null && ((string) $otherLink['workspace_participant_id'] !== $workspaceParticipantId || (string) $otherLink['participant_type'] !== $participantType)) {
                throw new IntegrationValidationException(
                    'nisn_conflict',
                    "Master siswa ID {$explicitGarudaId} sudah tertaut ke peserta lain."
                );
            }
            $idSiswa = $explicitGarudaId;
        } elseif ($link !== null) {
            $idSiswa = (int) $link['id_siswa'];
        } else {
            $existingByNisn = $this->fetchOne(
                'SELECT id_siswa FROM master_siswa WHERE nisn = ? LIMIT 1',
                [$participantCode]
            );
            if ($existingByNisn !== null) {
                $candidateSiswaId = (int) $existingByNisn['id_siswa'];
                $otherLink = $this->fetchOne(
                    'SELECT * FROM integration_student_links WHERE id_siswa = ? LIMIT 1',
                    [$candidateSiswaId]
                );
                if ($otherLink !== null && ((string) $otherLink['workspace_participant_id'] !== $workspaceParticipantId || (string) $otherLink['participant_type'] !== $participantType)) {
                    throw new IntegrationValidationException(
                        'nisn_conflict',
                        "NISN {$participantCode} is already linked to another workspace participant."
                    );
                }
                $idSiswa = $candidateSiswaId;
            }
        }

        $preserveExistingIdentifiers = ($isManualGarudaLink && ! $hasValidTenDigitNisn && $manualTarget !== null);

        // Also check if another master_siswa row already uses this NISN when updating an existing linked student
        if ($idSiswa !== null && ! $preserveExistingIdentifiers) {
            $collision = $this->fetchOne(
                'SELECT id_siswa FROM master_siswa WHERE nisn = ? AND id_siswa <> ? LIMIT 1',
                [$participantCode, $idSiswa]
            );
            if ($collision !== null) {
                throw new IntegrationValidationException(
                    'nisn_conflict',
                    "NISN {$participantCode} belongs to a different master_siswa record."
                );
            }
        }

        if ($preserveExistingIdentifiers) {
            $effectiveNisn = trim((string) ($manualTarget['nisn'] ?? '')) !== ''
                ? trim((string) $manualTarget['nisn'])
                : $participantCode;
            $effectiveUsername = trim((string) ($manualTarget['username'] ?? '')) !== ''
                ? trim((string) $manualTarget['username'])
                : $effectiveNisn;
            $rawNis = trim((string) ($studentData['nis'] ?? ''));
            $effectiveNis = ($rawNis !== '' && $rawNis !== $participantCode)
                ? substr($rawNis, 0, 20)
                : (trim((string) ($manualTarget['nis'] ?? '')) !== ''
                    ? trim((string) $manualTarget['nis'])
                    : substr($effectiveNisn, 0, 20));
        } else {
            $effectiveNisn = $participantCode;
            $effectiveUsername = $participantCode;
            $effectiveNis = $nis !== '' ? $nis : $participantCode;
        }

        $userRow = $this->fetchOne('SELECT id FROM users WHERE username = ? LIMIT 1', [$effectiveUsername]);
        if ($userRow === null && $link !== null) {
            $oldCode = (string) $link['participant_code'];
            if ($oldCode !== '' && $oldCode !== $effectiveUsername) {
                $userRow = $this->fetchOne('SELECT id FROM users WHERE username = ? LIMIT 1', [$oldCode]);
            }
        }

        $unusableHash = $this->makeUnusablePasswordHash();
        if ($userRow !== null) {
            $idUser = (int) $userRow['id'];
            if ($preserveExistingIdentifiers) {
                $this->execute(
                    'UPDATE users SET active = 1, first_name = ? WHERE id = ?',
                    [$name, $idUser]
                );
            } else {
                $this->execute(
                    'UPDATE users SET username = ?, active = 1, first_name = ? WHERE id = ?',
                    [$effectiveUsername, $name, $idUser]
                );
            }
        } else {
            $idUser = $this->insertRow('users', [
                'ip_address' => '127.0.0.1',
                'username' => $effectiveUsername,
                'password' => $unusableHash,
                'email' => substr($effectiveUsername . '@siswa.cbt.local', 0, 254),
                'created_on' => time(),
                'active' => 1,
                'first_name' => $name,
                'last_name' => '',
            ]);
        }

        $this->ensureUserGroup($idUser, $siswaGroupId);

        if ($idSiswa !== null && $idSiswa > 0) {
            $existingSiswa = $this->fetchOne(
                'SELECT uid FROM master_siswa WHERE id_siswa = ? LIMIT 1',
                [$idSiswa]
            );
            $uid = ($existingSiswa !== null && trim((string) ($existingSiswa['uid'] ?? '')) !== '')
                ? (string) $existingSiswa['uid']
                : $this->generateUuidV4();
            if ($preserveExistingIdentifiers) {
                $this->execute(
                    'UPDATE master_siswa SET nama = ?, kelas_awal = ?, uid = ? WHERE id_siswa = ?',
                    [$name, $grade, $uid, $idSiswa]
                );
            } else {
                $this->execute(
                    'UPDATE master_siswa SET nisn = ?, nis = ?, nama = ?, username = ?, kelas_awal = ?, uid = ? WHERE id_siswa = ?',
                    [$effectiveNisn, $effectiveNis, $name, $effectiveUsername, $grade, $uid, $idSiswa]
                );
            }
        } else {
            $uid = $this->generateUuidV4();
            $idSiswa = $this->insertRow('master_siswa', [
                'nisn' => $effectiveNisn,
                'nis' => $effectiveNis,
                'nama' => $name,
                'username' => $effectiveUsername,
                'password' => $unusableHash,
                'kelas_awal' => $grade,
                'nik' => '',
                'warga_negara' => 'Indonesia',
                'uid' => $uid,
            ]);
        }

        // buku_induk status=1 is required by GarudaCBT Data Siswa & Data Kelas INNER JOIN queries
        $this->ensureBukuInduk($idSiswa, $uid, 1);

        // kelas_siswa for active term
        $kelasSiswa = $this->fetchOne(
            'SELECT id_kelas_siswa FROM kelas_siswa WHERE id_tp = ? AND id_smt = ? AND id_siswa = ? LIMIT 1',
            [$idTp, $idSmt, $idSiswa]
        );
        if ($kelasSiswa !== null) {
            $this->execute(
                'UPDATE kelas_siswa SET id_kelas = ? WHERE id_kelas_siswa = ?',
                [$idKelas, (int) $kelasSiswa['id_kelas_siswa']]
            );
        } else {
            $idKelasSiswa = (int) ($idTp . $idSmt . $idSiswa);
            $this->insertRow('kelas_siswa', [
                'id_kelas_siswa' => $idKelasSiswa,
                'id_tp' => $idTp,
                'id_smt' => $idSmt,
                'id_siswa' => $idSiswa,
                'id_kelas' => $idKelas,
            ]);
        }

        // cbt_sesi_siswa & cbt_nomor_peserta provisioning so GarudaCBT student CBT pages list the exam
        $this->ensureCbtSesiSiswa($idSiswa, $idKelas, $idTp, $idSmt);
        $examParticipantNumber = trim((string) ($studentData['exam_participant_number'] ?? ''));
        $effectiveNomor = $examParticipantNumber !== '' ? substr($examParticipantNumber, 0, 20) : $customNomor;
        $this->ensureCbtNomorPeserta($idSiswa, $idTp, $idSmt, $grade, $effectiveNomor);

        if (isset($studentData['photo_data']) && is_string($studentData['photo_data']) && trim($studentData['photo_data']) !== '') {
            $storedFoto = $this->storeSyncedImage($studentData['photo_data'], 'foto_siswa', 'siswa_' . $idSiswa, 307200);
            if ($storedFoto !== null) {
                try {
                    $this->execute('UPDATE master_siswa SET foto = ? WHERE id_siswa = ?', [$storedFoto, $idSiswa]);
                } catch (Throwable) {
                    // Ignore when running against legacy minimal schemas lacking master_siswa.foto
                }
            }
        }

        if ($link !== null) {
            $this->execute(
                'UPDATE integration_student_links SET id_siswa = ?, participant_code = ?, is_temporary = ?, expires_at = ?, is_active = 1, updated_at = ? WHERE id = ?',
                [$idSiswa, $participantCode, $isTemporary, $expiresAt, $now, (int) $link['id']]
            );
        } else {
            $this->insertRow('integration_student_links', [
                'participant_type' => $participantType,
                'workspace_participant_id' => $workspaceParticipantId,
                'id_siswa' => $idSiswa,
                'participant_code' => $participantCode,
                'is_temporary' => $isTemporary,
                'expires_at' => $expiresAt,
                'is_active' => 1,
                'linked_at' => $now,
                'updated_at' => $now,
            ]);
        }

        return ['id_siswa' => $idSiswa, 'id_user' => $idUser];
    }

    private function ensureCbtSesiSiswa(int $idSiswa, int $idKelas, int $idTp, int $idSmt): void
    {
        $existing = $this->fetchOne('SELECT siswa_id FROM cbt_sesi_siswa WHERE siswa_id = ? LIMIT 1', [$idSiswa]);
        if ($existing !== null) {
            $this->execute(
                'UPDATE cbt_sesi_siswa SET kelas_id = ?, tp_id = ?, smt_id = ? WHERE siswa_id = ?',
                [$idKelas, $idTp, $idSmt, $idSiswa]
            );

            return;
        }

        $ruang = $this->fetchOne('SELECT id_ruang FROM cbt_ruang ORDER BY id_ruang ASC LIMIT 1');
        $idRuang = $ruang !== null ? (int) $ruang['id_ruang'] : $this->insertRow('cbt_ruang', [
            'nama_ruang' => 'Ruang 1',
            'kode_ruang' => 'R1',
        ]);

        $sesi = $this->fetchOne('SELECT id_sesi FROM cbt_sesi WHERE aktif = 1 ORDER BY id_sesi ASC LIMIT 1');
        if ($sesi === null) {
            $sesi = $this->fetchOne('SELECT id_sesi FROM cbt_sesi ORDER BY id_sesi ASC LIMIT 1');
        }
        $idSesi = $sesi !== null ? (int) $sesi['id_sesi'] : $this->insertRow('cbt_sesi', [
            'nama_sesi' => 'Sesi 1',
            'kode_sesi' => 'S1',
            'waktu_mulai' => '07:00:00',
            'waktu_akhir' => '17:00:00',
            'aktif' => 1,
        ]);

        $this->insertRow('cbt_sesi_siswa', [
            'siswa_id' => $idSiswa,
            'kelas_id' => $idKelas,
            'ruang_id' => $idRuang,
            'sesi_id' => $idSesi,
            'tp_id' => $idTp,
            'smt_id' => $idSmt,
        ]);
    }

    private function ensureCbtNomorPeserta(int $idSiswa, int $idTp, int $idSmt, int $grade, ?string $customNomor = null): void
    {
        $existing = $this->fetchOne(
            'SELECT id_nomor FROM cbt_nomor_peserta WHERE id_siswa = ? AND id_tp = ? AND id_smt = ? LIMIT 1',
            [$idSiswa, $idTp, $idSmt]
        );
        if ($existing !== null) {
            if ($customNomor !== null && trim($customNomor) !== '') {
                $this->execute(
                    'UPDATE cbt_nomor_peserta SET nomor_peserta = ? WHERE id_nomor = ?',
                    [substr(trim($customNomor), 0, 20), (int) $existing['id_nomor']]
                );
            }

            return;
        }

        $nomor = ($customNomor !== null && trim($customNomor) !== '')
            ? trim($customNomor)
            : sprintf('WS-%02d-%05d', $grade, $idSiswa);
        $this->insertRow('cbt_nomor_peserta', [
            'id_nomor' => $idSiswa . $idTp . $idSmt,
            'id_siswa' => $idSiswa,
            'id_tp' => $idTp,
            'id_smt' => $idSmt,
            'nomor_peserta' => substr($nomor, 0, 20),
        ]);
    }

    private function ensureBukuInduk(int $idSiswa, string $uid, int $status = 1): void
    {
        $existing = $this->fetchOne(
            'SELECT id_siswa, uid FROM buku_induk WHERE id_siswa = ? LIMIT 1',
            [$idSiswa]
        );
        if ($existing !== null) {
            $effectiveUid = trim((string) ($existing['uid'] ?? '')) !== '' ? (string) $existing['uid'] : $uid;
            $this->execute(
                'UPDATE buku_induk SET uid = ?, status = ? WHERE id_siswa = ?',
                [$effectiveUid, $status, $idSiswa]
            );

            return;
        }

        $this->insertRow('buku_induk', [
            'id_siswa' => $idSiswa,
            'uid' => $uid,
            'jml_saudara_kandung' => 0,
            'jml_saudara_tiri' => 0,
            'jml_saudara_angkat' => 0,
            'tinggal_bersama' => '1',
            'status' => $status,
        ]);
    }

    /**
     * Layer 1: Idempotently synchronize term master data (classes, subjects, teachers, active students).
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function syncMaster(array $payload): array
    {
        $academicYear = trim((string) ($payload['academic_year'] ?? ''));
        $semester = trim((string) ($payload['semester'] ?? ''));

        if (! empty($payload['auto_activate_term']) && $academicYear !== '') {
            $this->ensureActiveTerm($academicYear, $semester);
        }

        $termCheck = $this->validateActiveTerm($academicYear, $semester);
        if (! $termCheck['valid']) {
            throw new IntegrationValidationException(
                'term_mismatch',
                (string) $termCheck['message'],
                422,
                ['garuda_active_term' => $termCheck['active_term']]
            );
        }

        /** @var array<string, mixed> $activeTerm */
        $activeTerm = $termCheck['active_term'];
        $idTp = (int) $activeTerm['id_tp'];
        $idSmt = (int) $activeTerm['id_smt'];

        $classRenamesInput = is_array($payload['class_renames'] ?? null) ? $payload['class_renames'] : [];
        $classesInput = is_array($payload['classes'] ?? null) ? $payload['classes'] : [];
        $subjectsInput = is_array($payload['subjects'] ?? null) ? $payload['subjects'] : [];
        $teachersInput = is_array($payload['teachers'] ?? null) ? $payload['teachers'] : [];
        $studentsInput = is_array($payload['students'] ?? null) ? $payload['students'] : [];
        $timetablesInput = is_array($payload['timetables'] ?? null) ? $payload['timetables'] : [];
        $schoolProfileInput = is_array($payload['school_profile'] ?? null) ? $payload['school_profile'] : [];
        $deactivateMissing = ! empty($payload['deactivate_missing_students']);
        $activeWorkspaceIds = is_array($payload['active_workspace_student_ids'] ?? null)
            ? array_values(array_unique(array_filter(array_map(
                static fn ($id): string => trim((string) $id),
                $payload['active_workspace_student_ids']
            ), static fn (string $id): bool => $id !== '')))
            : null;

        foreach ($studentsInput as $studentItem) {
            if (! is_array($studentItem)) {
                continue;
            }
            $participantType = trim((string) ($studentItem['participant_type'] ?? 'student'));
            if ($participantType !== 'student') {
                throw new IntegrationValidationException(
                    'unsupported_participant_type',
                    "Participant type '{$participantType}' is not enabled in Stage 1."
                );
            }
        }

        $now = $this->nowString();

        return $this->transaction(function () use (
            $activeTerm,
            $idTp,
            $idSmt,
            $classRenamesInput,
            $classesInput,
            $subjectsInput,
            $teachersInput,
            $studentsInput,
            $timetablesInput,
            $schoolProfileInput,
            $deactivateMissing,
            $activeWorkspaceIds,
            $now
        ): array {
            $syncedSchoolProfile = $schoolProfileInput !== [] ? $this->syncSchoolProfile($schoolProfileInput) : false;
            $renamedClasses = 0;
            foreach ($classRenamesInput as $renameItem) {
                if (! is_array($renameItem)) {
                    continue;
                }
                $res = $this->applyClassRename(
                    $idTp,
                    $idSmt,
                    (string) ($renameItem['old_class_name'] ?? ''),
                    (string) ($renameItem['new_class_name'] ?? ''),
                    isset($renameItem['new_grade']) ? (int) $renameItem['new_grade'] : null
                );
                if ($res['action'] !== 'noop') {
                    $renamedClasses++;
                }
            }

            $syncedClassIds = [];
            foreach ($classesInput as $classItem) {
                if (! is_array($classItem)) {
                    continue;
                }
                $groupLabel = trim((string) ($classItem['group_label'] ?? ''));
                if ($groupLabel === '') {
                    continue;
                }
                $grade = max(1, (int) ($classItem['grade'] ?? 7));
                $syncedClassIds[] = $this->resolveOrCreateKelas($idTp, $idSmt, $groupLabel, $grade);
            }
            $syncedClassIds = array_values(array_unique($syncedClassIds));

            $syncedSubjectIds = [];
            foreach ($subjectsInput as $subjectItem) {
                if (! is_array($subjectItem)) {
                    continue;
                }
                $name = trim((string) ($subjectItem['name'] ?? ''));
                if ($name === '') {
                    continue;
                }
                $code = isset($subjectItem['code']) && trim((string) $subjectItem['code']) !== ''
                    ? trim((string) $subjectItem['code'])
                    : null;
                $syncedSubjectIds[] = $this->resolveOrCreateMapel($name, $code);
            }
            $syncedSubjectIds = array_values(array_unique($syncedSubjectIds));

            $syncedTeacherIds = [];
            $syncedTeacherAssignments = 0;
            foreach ($teachersInput as $teacherItem) {
                if (! is_array($teacherItem)) {
                    continue;
                }
                $res = $this->upsertTeacher($teacherItem);
                $syncedTeacherIds[] = $res['id_guru'];
                $this->syncTeacherAssignment($res['id_guru'], $idTp, $idSmt, $teacherItem);
                $syncedTeacherAssignments++;
            }
            $syncedTeacherIds = array_values(array_unique($syncedTeacherIds));

            $syncedStudentIds = [];
            $touchedKelasIds = $syncedClassIds;
            $conflicts = [];
            foreach ($studentsInput as $studentItem) {
                if (! is_array($studentItem)) {
                    continue;
                }
                $grade = max(1, (int) ($studentItem['grade'] ?? 7));
                $groupLabel = trim((string) ($studentItem['group_label'] ?? 'UMUM'));
                if ($groupLabel === '') {
                    $groupLabel = 'UMUM';
                }
                $idKelas = $this->resolveOrCreateKelas($idTp, $idSmt, $groupLabel, $grade);
                $touchedKelasIds[] = $idKelas;
                try {
                    $res = $this->upsertStudent($studentItem, $idTp, $idSmt, $idKelas);
                    $syncedStudentIds[] = $res['id_siswa'];
                } catch (IntegrationValidationException $e) {
                    if ($e->getErrorCode() === 'nisn_conflict') {
                        $conflicts[] = [
                            'workspace_participant_id' => trim((string) ($studentItem['workspace_participant_id'] ?? '')),
                            'participant_code' => trim((string) ($studentItem['participant_code'] ?? '')),
                            'name' => trim((string) ($studentItem['name'] ?? '')),
                            'code' => 'nisn_conflict',
                            'message' => $e->getMessage(),
                        ];

                        continue;
                    }
                    throw $e;
                }
            }
            $syncedStudentIds = array_values(array_unique($syncedStudentIds));
            $this->refreshKelasJumlahSiswa($idTp, $idSmt, $touchedKelasIds);

            $deactivatedStudents = 0;
            if ($deactivateMissing && $activeWorkspaceIds !== null) {
                $activeSet = array_fill_keys($activeWorkspaceIds, true);
                $links = $this->fetchAll(
                    "SELECT id, workspace_participant_id, id_siswa, participant_code, is_active FROM integration_student_links WHERE participant_type = 'student' AND is_active = 1"
                );
                foreach ($links as $link) {
                    $wpId = (string) $link['workspace_participant_id'];
                    if (isset($activeSet[$wpId])) {
                        continue;
                    }
                    $this->execute(
                        'UPDATE integration_student_links SET is_active = 0, updated_at = ? WHERE id = ?',
                        [$now, (int) $link['id']]
                    );
                    $siswaRow = $this->fetchOne(
                        'SELECT username FROM master_siswa WHERE id_siswa = ? LIMIT 1',
                        [(int) $link['id_siswa']]
                    );
                    $username = $siswaRow !== null ? (string) $siswaRow['username'] : (string) $link['participant_code'];
                    if ($username !== '') {
                        $this->execute('UPDATE users SET active = 0 WHERE username = ?', [$username]);
                    }
                    $this->execute('UPDATE buku_induk SET status = 4 WHERE id_siswa = ?', [(int) $link['id_siswa']]);
                    $deactivatedStudents++;
                }
            }

            $syncedTimetables = 0;
            $syncedTimetableSlots = 0;
            foreach ($timetablesInput as $timetableItem) {
                if (! is_array($timetableItem)) {
                    continue;
                }
                $groupLabel = trim((string) ($timetableItem['group_label'] ?? ''));
                if ($groupLabel === '') {
                    continue;
                }
                $syncedTimetableSlots += $this->syncClassTimetable($idTp, $idSmt, $timetableItem);
                $syncedTimetables++;
            }

            return [
                'status' => 'ok',
                'active_term' => $activeTerm,
                'renamed_classes' => $renamedClasses,
                'synced_classes' => count($syncedClassIds),
                'synced_subjects' => count($syncedSubjectIds),
                'synced_teachers' => count($syncedTeacherIds),
                'synced_teacher_assignments' => $syncedTeacherAssignments,
                'synced_students' => count($syncedStudentIds),
                'synced_timetables' => $syncedTimetables,
                'synced_timetable_slots' => $syncedTimetableSlots,
                'synced_school_profile' => $syncedSchoolProfile,
                'deactivated_students' => $deactivatedStudents,
                'conflicts' => $conflicts,
            ];
        });
    }

    /**
     * Ensure master_tp and master_smt exist and are activated to match Workspace term.
     *
     * @return array<string, mixed>|null
     */
    public function ensureActiveTerm(string $academicYear, string $semester): ?array
    {
        $year = trim($academicYear);
        if ($year === '') {
            return $this->getActiveTerm();
        }

        return $this->transaction(function () use ($year, $semester): ?array {
            $tpRow = $this->fetchOne('SELECT id_tp FROM master_tp WHERE tahun = ? LIMIT 1', [$year]);
            if ($tpRow !== null) {
                $idTp = (int) $tpRow['id_tp'];
            } else {
                $idTp = $this->insertRow('master_tp', [
                    'tahun' => substr($year, 0, 20),
                    'active' => 0,
                ]);
            }
            $this->execute('UPDATE master_tp SET active = 0 WHERE id_tp <> ?', [$idTp]);
            $this->execute('UPDATE master_tp SET active = 1 WHERE id_tp = ?', [$idTp]);

            $normSmt = $this->normalizeSemester($semester);
            if (in_array($normSmt, ['ganjil', 'genap'], true)) {
                $targetLabel = $normSmt === 'ganjil' ? 'Ganjil' : 'Genap';
                $targetNama = $normSmt === 'ganjil' ? 'I (satu)' : 'II (dua)';
                $smtRow = $this->fetchOne(
                    'SELECT id_smt FROM master_smt WHERE LOWER(smt) = ? LIMIT 1',
                    [$normSmt]
                );
                if ($smtRow !== null) {
                    $idSmt = (int) $smtRow['id_smt'];
                } else {
                    $idSmt = $this->insertRow('master_smt', [
                        'smt' => $targetLabel,
                        'nama_smt' => $targetNama,
                        'active' => 0,
                    ]);
                }
                $this->execute('UPDATE master_smt SET active = 0 WHERE id_smt <> ?', [$idSmt]);
                $this->execute('UPDATE master_smt SET active = 1 WHERE id_smt = ?', [$idSmt]);
            } else {
                $activeSmt = $this->fetchOne('SELECT id_smt FROM master_smt WHERE active = 1 LIMIT 1');
                if ($activeSmt === null) {
                    $firstSmt = $this->fetchOne("SELECT id_smt FROM master_smt ORDER BY CASE WHEN LOWER(smt) = 'ganjil' THEN 0 ELSE 1 END, id_smt ASC LIMIT 1");
                    if ($firstSmt !== null) {
                        $this->execute('UPDATE master_smt SET active = 1 WHERE id_smt = ?', [(int) $firstSmt['id_smt']]);
                    } else {
                        $this->insertRow('master_smt', [
                            'smt' => 'Ganjil',
                            'nama_smt' => 'I (satu)',
                            'active' => 1,
                        ]);
                    }
                }
            }

            return $this->getActiveTerm();
        });
    }

    /**
     * Update GarudaCBT school profile (setting table) from non-empty Workspace values.
     *
     * @param array<string, mixed> $profile
     */
    private function syncSchoolProfile(array $profile): bool
    {
        $allowedMap = [
            'sekolah' => 50,
            'kepsek' => 50,
            'nip' => 30,
            'alamat' => 500,
            'telp' => 20,
            'email' => 50,
            'web' => 50,
            'nama_aplikasi' => 100,
            'npsn' => 10,
            'nss' => 20,
            'kota' => 30,
            'provinsi' => 100,
        ];

        $updates = [];
        foreach ($allowedMap as $column => $maxLen) {
            if (! array_key_exists($column, $profile)) {
                continue;
            }
            $val = trim((string) ($profile[$column] ?? ''));
            if ($val === '') {
                continue;
            }
            $updates[$column] = substr($val, 0, $maxLen);
        }

        $imageMap = [
            'logo_kiri_data' => ['column' => 'logo_kiri', 'prefix' => 'logo_kiri'],
            'logo_kanan_data' => ['column' => 'logo_kanan', 'prefix' => 'logo_kanan'],
            'tanda_tangan_data' => ['column' => 'tanda_tangan', 'prefix' => 'tanda_tangan'],
        ];
        foreach ($imageMap as $payloadKey => $targetMeta) {
            if (! isset($profile[$payloadKey]) || ! is_string($profile[$payloadKey]) || trim($profile[$payloadKey]) === '') {
                continue;
            }
            $storedPath = $this->storeSyncedImage($profile[$payloadKey], 'settings', $targetMeta['prefix'], 524288);
            if ($storedPath !== null) {
                $updates[$targetMeta['column']] = $storedPath;
            }
        }

        if ($updates === []) {
            return false;
        }

        try {
            $existing = $this->fetchOne('SELECT id_setting FROM setting ORDER BY id_setting ASC LIMIT 1');
            if ($existing !== null) {
                $setClauses = [];
                $params = [];
                foreach ($updates as $col => $val) {
                    $setClauses[] = "{$col} = ?";
                    $params[] = $val;
                }
                $params[] = (int) $existing['id_setting'];
                $this->execute(
                    'UPDATE setting SET ' . implode(', ', $setClauses) . ' WHERE id_setting = ?',
                    $params
                );
            } else {
                $insertData = array_merge(['id_setting' => 1], $updates);
                $this->insertRow('setting', $insertData);
            }

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Rename a class in-place on GarudaCBT's active term (or non-destructively merge into existing target).
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function renameClass(array $payload): array
    {
        $academicYear = trim((string) ($payload['academic_year'] ?? ''));
        $oldName = trim((string) ($payload['old_class_name'] ?? ''));
        $newName = trim((string) ($payload['new_class_name'] ?? ''));
        $newGrade = isset($payload['new_grade']) ? (int) $payload['new_grade'] : null;

        if ($oldName === '' || $newName === '') {
            throw new IntegrationValidationException(
                'invalid_class_rename',
                'old_class_name and new_class_name are required.'
            );
        }

        $termCheck = $this->validateActiveTerm($academicYear, 'sks');
        if (! $termCheck['valid']) {
            throw new IntegrationValidationException(
                'term_mismatch',
                (string) $termCheck['message'],
                422,
                ['garuda_active_term' => $termCheck['active_term']]
            );
        }

        /** @var array<string, mixed> $activeTerm */
        $activeTerm = $termCheck['active_term'];
        $idTp = (int) $activeTerm['id_tp'];
        $idSmt = (int) $activeTerm['id_smt'];

        $res = $this->transaction(function () use ($idTp, $idSmt, $oldName, $newName, $newGrade): array {
            return $this->applyClassRename($idTp, $idSmt, $oldName, $newName, $newGrade);
        });

        return [
            'status' => 'ok',
            'action' => $res['action'],
            'id_kelas' => $res['id_kelas'],
            'old_class_name' => $oldName,
            'new_class_name' => substr($newName, 0, 30),
            'active_term' => $activeTerm,
        ];
    }

    /**
     * @return array{action:string, id_kelas:?int}
     */
    private function applyClassRename(int $idTp, int $idSmt, string $oldName, string $newName, ?int $newGrade = null): array
    {
        $old = trim($oldName);
        $new = substr(trim($newName), 0, 30);
        if ($old === '' || $new === '' || strtolower($old) === strtolower($new)) {
            return ['action' => 'noop', 'id_kelas' => null];
        }

        $grade = ($newGrade !== null && $newGrade >= 1)
            ? $newGrade
            : (preg_match('/^([1-9]\d?)/', $new, $m) === 1 ? (int) $m[1] : 7);
        $levelId = $this->resolveLevelId($grade);
        $cleanCode = substr(preg_replace('/\s+/', '-', strtoupper($new)) ?: $new, 0, 20);

        $oldRow = $this->fetchOne(
            'SELECT id_kelas FROM master_kelas WHERE id_tp = ? AND id_smt = ? AND LOWER(nama_kelas) = ? LIMIT 1',
            [$idTp, $idSmt, strtolower($old)]
        );
        if ($oldRow === null) {
            return ['action' => 'noop', 'id_kelas' => null];
        }
        $oldId = (int) $oldRow['id_kelas'];

        $targetRow = $this->fetchOne(
            'SELECT id_kelas FROM master_kelas WHERE id_tp = ? AND id_smt = ? AND LOWER(nama_kelas) = ? AND id_kelas <> ? LIMIT 1',
            [$idTp, $idSmt, strtolower($new), $oldId]
        );
        if ($targetRow === null) {
            $this->execute(
                'UPDATE master_kelas SET nama_kelas = ?, kode_kelas = ?, level_id = ? WHERE id_kelas = ?',
                [$new, $cleanCode, $levelId, $oldId]
            );

            return ['action' => 'renamed', 'id_kelas' => $oldId];
        }

        $targetId = (int) $targetRow['id_kelas'];
        $this->execute(
            'UPDATE kelas_siswa SET id_kelas = ? WHERE id_tp = ? AND id_smt = ? AND id_kelas = ?',
            [$targetId, $idTp, $idSmt, $oldId]
        );
        $this->execute(
            'UPDATE cbt_sesi_siswa SET kelas_id = ? WHERE tp_id = ? AND smt_id = ? AND kelas_id = ?',
            [$targetId, $idTp, $idSmt, $oldId]
        );
        $this->execute(
            'UPDATE jabatan_guru SET id_kelas = ? WHERE id_tp = ? AND id_smt = ? AND id_kelas = ?',
            [$targetId, $idTp, $idSmt, $oldId]
        );
        $this->refreshKelasJumlahSiswa($idTp, $idSmt, [$oldId, $targetId]);

        return ['action' => 'merged', 'id_kelas' => $targetId];
    }

    /**
     * Non-destructively deactivate synced exam schedules/banks when removed from Workspace.
     *
     * @param array<string, mixed> $payload
     * @param array<string, mixed>|null $config
     * @return array<string, mixed>
     */
    public function deactivateEvent(array $payload, ?array $config = null): array
    {
        $eventSource = trim((string) ($payload['event_source'] ?? 'exam_schedule'));
        $enabledEventSources = $this->resolveAllowedList(
            $config,
            'enabled_event_sources',
            ['exam_schedule', 'competition_event', 'ppdb_selection']
        );
        if (! in_array($eventSource, $enabledEventSources, true)) {
            throw new IntegrationValidationException(
                'unsupported_event_source',
                "Event source '{$eventSource}' is not enabled."
            );
        }

        $eventIds = [];
        if (is_array($payload['workspace_event_ids'] ?? null)) {
            foreach ($payload['workspace_event_ids'] as $id) {
                $trimmed = trim((string) $id);
                if ($trimmed !== '') {
                    $eventIds[] = $trimmed;
                }
            }
        }
        $singleId = trim((string) ($payload['workspace_event_id'] ?? ''));
        if ($singleId !== '') {
            $eventIds[] = $singleId;
        }
        $eventIds = array_values(array_unique($eventIds));

        if ($eventIds === []) {
            throw new IntegrationValidationException(
                'invalid_event',
                'workspace_event_id or workspace_event_ids is required.'
            );
        }

        $now = $this->nowString();
        $result = $this->transaction(function () use ($eventSource, $eventIds, $now): array {
            $count = 0;
            $affectedStudentIds = [];
            foreach ($eventIds as $workspaceEventId) {
                $existing = $this->getExamEventByWorkspace($eventSource, $workspaceEventId);
                if ($existing === null) {
                    continue;
                }

                $idJadwal = (int) $existing['id_jadwal'];
                $idBank = (int) $existing['id_bank'];
                if ($idJadwal > 0) {
                    $this->execute('UPDATE cbt_jadwal SET status = 0 WHERE id_jadwal = ?', [$idJadwal]);
                }
                if ($idBank > 0) {
                    $this->execute('UPDATE cbt_bank_soal SET status = 0 WHERE id_bank = ?', [$idBank]);
                }
                $this->execute(
                    'UPDATE integration_exam_events SET grading_closed = 1, last_synced_at = ? WHERE id = ?',
                    [$now, (int) $existing['id']]
                );
                foreach ($this->decodeIdArray($existing['allowed_student_ids'] ?? null) as $sid) {
                    $affectedStudentIds[] = $sid;
                }
                $count++;
            }

            $deactivatedTempCount = 0;
            $affectedStudentIds = array_values(array_unique($affectedStudentIds));
            if ($eventSource !== 'exam_schedule' && $affectedStudentIds !== []) {
                $activeEvents = $this->fetchAll('SELECT allowed_student_ids FROM integration_exam_events WHERE grading_closed = 0');
                $activeStudentPool = [];
                foreach ($activeEvents as $activeEvent) {
                    foreach ($this->decodeIdArray($activeEvent['allowed_student_ids'] ?? null) as $sid) {
                        $activeStudentPool[$sid] = true;
                    }
                }

                foreach ($affectedStudentIds as $idSiswa) {
                    if (isset($activeStudentPool[$idSiswa])) {
                        continue;
                    }
                    $link = $this->fetchOne(
                        'SELECT id, participant_code, is_temporary FROM integration_student_links WHERE id_siswa = ? AND is_temporary = 1 LIMIT 1',
                        [$idSiswa]
                    );
                    if ($link === null) {
                        continue;
                    }
                    $this->execute(
                        'UPDATE integration_student_links SET is_active = 0, updated_at = ? WHERE id = ?',
                        [$now, (int) $link['id']]
                    );
                    $siswa = $this->fetchOne('SELECT username FROM master_siswa WHERE id_siswa = ? LIMIT 1', [$idSiswa]);
                    $username = $siswa !== null ? (string) $siswa['username'] : (string) $link['participant_code'];
                    if ($username !== '') {
                        $this->execute('UPDATE users SET active = 0 WHERE username = ?', [$username]);
                    }
                    $this->execute('UPDATE buku_induk SET status = 4 WHERE id_siswa = ?', [$idSiswa]);
                    $deactivatedTempCount++;
                }
            }

            return [
                'deactivated_events' => $count,
                'deactivated_temporary_students' => $deactivatedTempCount,
            ];
        });

        return [
            'status' => 'ok',
            'event_source' => $eventSource,
            'deactivated_events' => $result['deactivated_events'],
            'deactivated_temporary_students' => $result['deactivated_temporary_students'],
        ];
    }

    /**
     * Idempotently synchronize a Workspace exam event, roster, teachers, and draft CBT shell.
     *
     * @param array<string, mixed> $payload
     * @param array<string, mixed>|null $config
     * @return array<string, mixed>
     */
    public function syncEvent(array $payload, ?array $config = null): array
    {
        $eventSource = trim((string) ($payload['event_source'] ?? ''));
        $workspaceEventId = trim((string) ($payload['workspace_event_id'] ?? ''));
        $audienceType = trim((string) ($payload['audience_type'] ?? ''));
        $examType = strtoupper(trim((string) ($payload['exam_type'] ?? '')));
        $academicYear = trim((string) ($payload['academic_year'] ?? ''));
        $semester = trim((string) ($payload['semester'] ?? ''));

        $enabledEventSources = $this->resolveAllowedList(
            $config,
            'enabled_event_sources',
            ['exam_schedule', 'competition_event', 'ppdb_selection']
        );
        $enabledAudienceTypes = $this->resolveAllowedList(
            $config,
            'enabled_audience_types',
            ['internal_student', 'external_participant']
        );

        if (! in_array($eventSource, $enabledEventSources, true)) {
            throw new IntegrationValidationException(
                'unsupported_event_source',
                "Event source '{$eventSource}' is not enabled."
            );
        }
        if (! in_array($audienceType, $enabledAudienceTypes, true)) {
            throw new IntegrationValidationException(
                'unsupported_audience_type',
                "Audience type '{$audienceType}' is not enabled."
            );
        }

        $isExternalEvent = in_array($eventSource, ['competition_event', 'ppdb_selection'], true);
        $expectedAudience = $isExternalEvent ? 'external_participant' : 'internal_student';
        if ($audienceType !== $expectedAudience) {
            throw new IntegrationValidationException(
                'unsupported_audience_type',
                "Audience type '{$audienceType}' is incompatible with event_source '{$eventSource}'."
            );
        }

        $expectedParticipantType = match ($eventSource) {
            'competition_event' => 'competition_participant',
            'ppdb_selection' => 'ppdb_applicant',
            default => 'student',
        };
        $participantsInput = is_array($payload['participants'] ?? null) ? $payload['participants'] : [];
        foreach ($participantsInput as $participantItem) {
            if (! is_array($participantItem)) {
                continue;
            }
            $pType = trim((string) ($participantItem['participant_type'] ?? ''));
            if ($pType !== $expectedParticipantType) {
                throw new IntegrationValidationException(
                    'unsupported_participant_type',
                    "Participant type '{$pType}' is incompatible with event_source '{$eventSource}'."
                );
            }
        }

        if ($workspaceEventId === '') {
            throw new IntegrationValidationException('invalid_event', 'workspace_event_id is required.');
        }

        $termCheck = $this->validateActiveTerm($academicYear, $semester);
        if (! $termCheck['valid']) {
            throw new IntegrationValidationException(
                'term_mismatch',
                (string) $termCheck['message'],
                422,
                ['garuda_active_term' => $termCheck['active_term']]
            );
        }

        /** @var array<string, mixed> $activeTerm */
        $activeTerm = $termCheck['active_term'];
        $idTp = (int) $activeTerm['id_tp'];
        $idSmt = (int) $activeTerm['id_smt'];

        $eventMeta = is_array($payload['event'] ?? null) ? $payload['event'] : [];
        $teachersInput = is_array($payload['teachers'] ?? null) ? $payload['teachers'] : [];
        $isPpdbSelection = ($eventSource === 'ppdb_selection');
        $isExternalCompetition = in_array($eventSource, ['competition_event', 'ppdb_selection'], true);

        return $this->transaction(function () use (
            $eventSource,
            $workspaceEventId,
            $audienceType,
            $examType,
            $activeTerm,
            $idTp,
            $idSmt,
            $eventMeta,
            $teachersInput,
            $participantsInput,
            $payload,
            $config,
            $isExternalCompetition,
            $isPpdbSelection
        ): array {
            $defaultExamType = $isPpdbSelection ? 'PPDB' : ($isExternalCompetition ? 'TALENTA' : 'ASAS');
            $idJenis = $this->resolveOrCreateJenis($examType !== '' ? $examType : $defaultExamType);

            $rawSubjectName = trim((string) ($eventMeta['subject_name'] ?? ($eventMeta['title'] ?? ($isPpdbSelection ? 'Seleksi PPDB' : ($isExternalCompetition ? 'Kompetisi' : 'Mata Pelajaran')))));
            $rawSubjectCode = isset($eventMeta['subject_code']) ? trim((string) $eventMeta['subject_code']) : '';
            if ($isExternalCompetition) {
                $subjectPrefix = $isPpdbSelection ? 'PPDB' : 'TALENTA';
                $codePrefix = $isPpdbSelection ? 'PPDB' : 'TLT';
                $prefixedSubject = stripos($rawSubjectName, $subjectPrefix) === 0
                    ? $rawSubjectName
                    : $subjectPrefix . ' - ' . $rawSubjectName;
                $mapelName = substr($prefixedSubject, 0, 50);

                if ($rawSubjectCode === '') {
                    $rawSubjectCode = $codePrefix . '-' . substr($workspaceEventId, 0, 14);
                } elseif (stripos($rawSubjectCode, $codePrefix) !== 0) {
                    $rawSubjectCode = $codePrefix . '-' . $rawSubjectCode;
                }
                $mapelCode = substr($rawSubjectCode, 0, 20);
                $idMapel = $this->resolveOrCreateMapel($mapelName, $mapelCode);
            } else {
                $idMapel = $this->resolveOrCreateMapel(
                    $rawSubjectName,
                    $rawSubjectCode !== '' ? $rawSubjectCode : null
                );
            }

            $examDate = (string) ($eventMeta['exam_date'] ?? date('Y-m-d'));
            $startsAtStr = $this->combineDateTime($examDate, (string) ($eventMeta['starts_at'] ?? '00:00:00'));
            $endsAtStr = $this->combineDateTime($examDate, (string) ($eventMeta['ends_at'] ?? '23:59:59'));
            $defaultAccessExpiresAt = $this->normalizeJakartaDateTime(
                isset($eventMeta['access_expires_at']) ? (string) $eventMeta['access_expires_at'] : $endsAtStr
            );

            $teacherIds = [];
            foreach ($teachersInput as $teacherItem) {
                if (! is_array($teacherItem)) {
                    continue;
                }
                $res = $this->upsertTeacher($teacherItem);
                $teacherIds[] = $res['id_guru'];
            }
            $teacherIds = array_values(array_unique($teacherIds));

            $studentIds = [];
            $workspaceStudentMap = [];
            $kelasIds = [];
            $grades = [];
            $virtualClassId = null;

            if ($isExternalCompetition) {
                $classPrefix = $isPpdbSelection ? 'PPDB' : 'TALENTA';
                $rawVirtualLabel = trim((string) ($eventMeta['virtual_class_label'] ?? ($classPrefix . '-' . $workspaceEventId)));
                if (stripos($rawVirtualLabel, $classPrefix) !== 0) {
                    $rawVirtualLabel = $classPrefix . '-' . $rawVirtualLabel;
                }
                $virtualLabel = substr($rawVirtualLabel, 0, 30);
                $firstGrade = isset($participantsInput[0]['grade']) ? (int) $participantsInput[0]['grade'] : 6;
                $virtualGrade = max(1, (int) ($eventMeta['grade'] ?? $firstGrade));
                $virtualClassId = $this->resolveOrCreateKelas($idTp, $idSmt, $virtualLabel, $virtualGrade);
                $kelasIds[] = $virtualClassId;
            }

            $conflicts = [];
            foreach ($participantsInput as $participantItem) {
                if (! is_array($participantItem)) {
                    continue;
                }
                $grade = max(1, (int) ($participantItem['grade'] ?? ($isExternalCompetition ? 6 : 7)));
                if ($isExternalCompetition && $virtualClassId !== null) {
                    $idKelas = $virtualClassId;
                    if (! isset($participantItem['expires_at']) || trim((string) $participantItem['expires_at']) === '') {
                        $participantItem['expires_at'] = $defaultAccessExpiresAt;
                    }
                } else {
                    $groupLabel = (string) ($participantItem['group_label'] ?? 'UMUM');
                    $idKelas = $this->resolveOrCreateKelas($idTp, $idSmt, $groupLabel, $grade);
                }

                try {
                    $studentRes = $this->upsertStudent($participantItem, $idTp, $idSmt, $idKelas, $config);
                } catch (IntegrationValidationException $e) {
                    if (in_array($e->getErrorCode(), ['nisn_conflict', 'manual_link_not_found'], true)) {
                        $conflicts[] = [
                            'workspace_participant_id' => trim((string) ($participantItem['workspace_participant_id'] ?? '')),
                            'participant_code' => trim((string) ($participantItem['participant_code'] ?? '')),
                            'name' => trim((string) ($participantItem['name'] ?? '')),
                            'code' => $e->getErrorCode(),
                            'message' => $e->getMessage(),
                        ];

                        continue;
                    }
                    throw $e;
                }

                $kelasIds[] = $idKelas;
                $grades[] = $grade;
                $studentIds[] = $studentRes['id_siswa'];
                $wpId = trim((string) ($participantItem['workspace_participant_id'] ?? ''));
                if ($wpId !== '') {
                    $workspaceStudentMap[$wpId] = (int) $studentRes['id_siswa'];
                }
            }

            $studentIds = array_values(array_unique($studentIds));
            $kelasIds = array_values(array_unique($kelasIds));
            $this->refreshKelasJumlahSiswa($idTp, $idSmt, $kelasIds);
            $grades = array_values(array_unique($grades));
            sort($grades);

            if ($grades === []) {
                $fallbackGrade = max(1, (int) ($eventMeta['grade'] ?? 7));
                $grades = [$fallbackGrade];
            }

            $bankLevel = implode(',', array_map('strval', $grades));
            $bankKelasSerialized = serialize(array_map(
                static fn (int $kelasId): array => ['kelas_id' => (string) $kelasId],
                $kelasIds
            ));

            $bankKode = substr(sprintf('WS-%s-%s', $examType !== '' ? $examType : 'CBT', $workspaceEventId), 0, 100);
            $bankNama = substr((string) ($eventMeta['title'] ?? $bankKode), 0, 250);
            $primaryGuruId = $teacherIds[0] ?? null;

            $existingEvent = $this->getExamEventByWorkspace($eventSource, $workspaceEventId);
            $previousTeacherIds = $existingEvent !== null ? $this->decodeIdArray($existingEvent['allowed_teacher_ids'] ?? null) : [];
            $previousStudentIds = $existingEvent !== null ? $this->decodeIdArray($existingEvent['allowed_student_ids'] ?? null) : [];

            if ($existingEvent !== null) {
                $idBank = (int) $existingEvent['id_bank'];
                $idJadwal = (int) $existingEvent['id_jadwal'];

                $this->execute(
                    'UPDATE cbt_bank_soal SET bank_jenis_id = ?, bank_level = ?, bank_kelas = ?, bank_mapel_id = ?, bank_guru_id = ?, bank_nama = ?, id_tp = ?, id_smt = ? WHERE id_bank = ?',
                    [$idJenis, $bankLevel, $bankKelasSerialized, $idMapel, $primaryGuruId, $bankNama, $idTp, $idSmt, $idBank]
                );
            } else {
                $existingBank = $this->fetchOne('SELECT id_bank FROM cbt_bank_soal WHERE bank_kode = ? LIMIT 1', [$bankKode]);
                if ($existingBank !== null) {
                    $idBank = (int) $existingBank['id_bank'];
                    $this->execute(
                        'UPDATE cbt_bank_soal SET bank_jenis_id = ?, bank_level = ?, bank_kelas = ?, bank_mapel_id = ?, bank_guru_id = ?, bank_nama = ?, id_tp = ?, id_smt = ? WHERE id_bank = ?',
                        [$idJenis, $bankLevel, $bankKelasSerialized, $idMapel, $primaryGuruId, $bankNama, $idTp, $idSmt, $idBank]
                    );
                } else {
                    $idBank = $this->insertRow('cbt_bank_soal', [
                        'bank_jenis_id' => $idJenis,
                        'bank_kode' => $bankKode,
                        'bank_level' => $bankLevel,
                        'bank_kelas' => $bankKelasSerialized,
                        'bank_mapel_id' => $idMapel,
                        'bank_jurusan_id' => 0,
                        'bank_guru_id' => $primaryGuruId,
                        'bank_nama' => $bankNama,
                        'kkm' => 0,
                        'jml_soal' => 0,
                        'jml_esai' => 0,
                        'tampil_pg' => 0,
                        'tampil_esai' => 0,
                        'bobot_pg' => 0,
                        'bobot_esai' => 0,
                        'opsi' => 4,
                        'status' => 0,
                        'id_tp' => $idTp,
                        'id_smt' => $idSmt,
                        'status_soal' => 0,
                    ]);
                }

                $existingJadwal = $this->fetchOne('SELECT id_jadwal FROM cbt_jadwal WHERE id_bank = ? LIMIT 1', [$idBank]);
                if ($existingJadwal !== null) {
                    $idJadwal = (int) $existingJadwal['id_jadwal'];
                } else {
                    $examDate = (string) ($eventMeta['exam_date'] ?? date('Y-m-d'));
                    $duration = max(1, (int) ($eventMeta['duration_minutes'] ?? 60));
                    $requireToken = array_key_exists('require_token', $eventMeta) ? ((bool) $eventMeta['require_token'] ? 1 : 0) : 1;
                    $initialJamKe = isset($eventMeta['jam_ke']) && is_numeric($eventMeta['jam_ke']) ? max(0, (int) $eventMeta['jam_ke']) : 0;

                    $idJadwal = $this->insertRow('cbt_jadwal', [
                        'id_tp' => (string) $idTp,
                        'id_smt' => (string) $idSmt,
                        'id_bank' => $idBank,
                        'id_jenis' => $idJenis,
                        'tgl_mulai' => substr($examDate, 0, 20),
                        'tgl_selesai' => substr($examDate, 0, 20),
                        'durasi_ujian' => $duration,
                        'pengawas' => serialize([]),
                        'acak_soal' => 1,
                        'acak_opsi' => 1,
                        'hasil_tampil' => 0,
                        'token' => $requireToken,
                        'status' => 0,
                        'ulang' => 0,
                        'reset_login' => 0,
                        'jam_ke' => $initialJamKe,
                    ]);
                }
            }

            // Update schedule date/duration/token/jam_ke on existing cbt_jadwal without touching active status or questions
            $examDate = (string) ($eventMeta['exam_date'] ?? date('Y-m-d'));
            $duration = max(1, (int) ($eventMeta['duration_minutes'] ?? 60));
            $requireToken = array_key_exists('require_token', $eventMeta) ? ((bool) $eventMeta['require_token'] ? 1 : 0) : 1;
            $jamKe = isset($eventMeta['jam_ke']) && is_numeric($eventMeta['jam_ke']) ? max(0, (int) $eventMeta['jam_ke']) : null;
            if ($jamKe !== null) {
                $this->execute(
                    'UPDATE cbt_jadwal SET id_tp = ?, id_smt = ?, id_jenis = ?, tgl_mulai = ?, tgl_selesai = ?, durasi_ujian = ?, token = ?, hasil_tampil = 0, jam_ke = ? WHERE id_jadwal = ?',
                    [(string) $idTp, (string) $idSmt, $idJenis, substr($examDate, 0, 20), substr($examDate, 0, 20), $duration, $requireToken, $jamKe, $idJadwal]
                );
            } else {
                $this->execute(
                    'UPDATE cbt_jadwal SET id_tp = ?, id_smt = ?, id_jenis = ?, tgl_mulai = ?, tgl_selesai = ?, durasi_ujian = ?, token = ?, hasil_tampil = 0 WHERE id_jadwal = ?',
                    [(string) $idTp, (string) $idSmt, $idJenis, substr($examDate, 0, 20), substr($examDate, 0, 20), $duration, $requireToken, $idJadwal]
                );
            }

            $roomAssignments = is_array($payload['room_assignments'] ?? null) ? $payload['room_assignments'] : [];
            $syncedRoomIds = [];
            $syncedProctorRows = 0;
            foreach ($roomAssignments as $roomItem) {
                if (! is_array($roomItem)) {
                    continue;
                }
                $roomName = trim((string) ($roomItem['room_name'] ?? ''));
                if ($roomName === '') {
                    continue;
                }
                $roomCode = isset($roomItem['room_code']) && trim((string) $roomItem['room_code']) !== ''
                    ? trim((string) $roomItem['room_code'])
                    : null;
                $sessionCode = isset($roomItem['session_code']) && trim((string) $roomItem['session_code']) !== ''
                    ? trim((string) $roomItem['session_code'])
                    : null;
                $sessionName = isset($roomItem['session_name']) && trim((string) $roomItem['session_name']) !== ''
                    ? trim((string) $roomItem['session_name'])
                    : null;
                $sessionStart = isset($roomItem['session_start']) && trim((string) $roomItem['session_start']) !== ''
                    ? trim((string) $roomItem['session_start'])
                    : (isset($eventMeta['starts_at']) ? trim((string) $eventMeta['starts_at']) : null);
                $sessionEnd = isset($roomItem['session_end']) && trim((string) $roomItem['session_end']) !== ''
                    ? trim((string) $roomItem['session_end'])
                    : (isset($eventMeta['ends_at']) ? trim((string) $eventMeta['ends_at']) : null);

                $idRuang = $this->resolveOrCreateCbtRuang($roomName, $roomCode);
                $idSesi = $this->resolveOrCreateCbtSesi($sessionCode, $sessionName, $sessionStart, $sessionEnd);
                $syncedRoomIds[] = $idRuang;

                $seatedIds = is_array($roomItem['student_workspace_ids'] ?? null) ? $roomItem['student_workspace_ids'] : [];
                foreach ($seatedIds as $seatedWpId) {
                    $wpKey = trim((string) $seatedWpId);
                    if ($wpKey === '' || ! isset($workspaceStudentMap[$wpKey])) {
                        continue;
                    }
                    $this->execute(
                        'UPDATE cbt_sesi_siswa SET ruang_id = ?, sesi_id = ?, tp_id = ?, smt_id = ? WHERE siswa_id = ?',
                        [$idRuang, $idSesi, $idTp, $idSmt, $workspaceStudentMap[$wpKey]]
                    );
                }

                $proctorGuruIds = [];
                $proctorsInput = is_array($roomItem['proctors'] ?? null) ? $roomItem['proctors'] : [];
                foreach ($proctorsInput as $proctorItem) {
                    if (! is_array($proctorItem)) {
                        continue;
                    }
                    $pRes = $this->upsertTeacher($proctorItem);
                    $proctorGuruIds[] = (int) $pRes['id_guru'];
                }
                $proctorGuruIds = array_values(array_unique($proctorGuruIds));
                if ($proctorGuruIds !== []) {
                    $idPengawas = (string) ($idTp . $idSmt . $idJadwal . $idRuang . $idSesi);
                    $guruCsv = substr(implode(',', array_map('strval', $proctorGuruIds)), 0, 50);
                    $existingPengawas = $this->fetchOne(
                        'SELECT id_pengawas FROM cbt_pengawas WHERE id_pengawas = ? LIMIT 1',
                        [$idPengawas]
                    );
                    if ($existingPengawas !== null) {
                        $this->execute(
                            'UPDATE cbt_pengawas SET id_guru = ? WHERE id_pengawas = ?',
                            [$guruCsv, $idPengawas]
                        );
                    } else {
                        $this->insertRow('cbt_pengawas', [
                            'id_pengawas' => $idPengawas,
                            'id_jadwal' => (string) $idJadwal,
                            'id_tp' => $idTp,
                            'id_smt' => $idSmt,
                            'id_ruang' => (string) $idRuang,
                            'id_sesi' => (string) $idSesi,
                            'id_guru' => $guruCsv,
                        ]);
                    }
                    $syncedProctorRows++;
                }
            }
            $syncedRoomIds = array_values(array_unique($syncedRoomIds));

            $now = $this->nowString();

            $allowedStudentsJson = json_encode($studentIds);
            $allowedTeachersJson = json_encode($teacherIds);

            if ($existingEvent !== null) {
                $this->execute(
                    'UPDATE integration_exam_events SET audience_type = ?, id_jadwal = ?, id_bank = ?, id_tp = ?, id_smt = ?, virtual_class_id = ?, starts_at = ?, ends_at = ?, allowed_student_ids = ?, allowed_teacher_ids = ?, require_token = ?, last_synced_at = ? WHERE id = ?',
                    [
                        $audienceType,
                        $idJadwal,
                        $idBank,
                        $idTp,
                        $idSmt,
                        $virtualClassId,
                        $startsAtStr,
                        $endsAtStr,
                        $allowedStudentsJson,
                        $allowedTeachersJson,
                        $requireToken,
                        $now,
                        (int) $existingEvent['id'],
                    ]
                );
            } else {
                $this->insertRow('integration_exam_events', [
                    'event_source' => $eventSource,
                    'workspace_event_id' => $workspaceEventId,
                    'audience_type' => $audienceType,
                    'id_jadwal' => $idJadwal,
                    'id_bank' => $idBank,
                    'id_tp' => $idTp,
                    'id_smt' => $idSmt,
                    'virtual_class_id' => $virtualClassId,
                    'starts_at' => $startsAtStr,
                    'ends_at' => $endsAtStr,
                    'allowed_student_ids' => $allowedStudentsJson,
                    'allowed_teacher_ids' => $allowedTeachersJson,
                    'require_token' => $requireToken,
                    'grading_closed' => 0,
                    'last_synced_at' => $now,
                ]);
            }

            $removedTeachers = array_values(array_diff($previousTeacherIds, $teacherIds));
            $removedStudents = array_values(array_diff($previousStudentIds, $studentIds));

            $revokedTeachers = $this->revokeTeachersWithoutOtherEvents($removedTeachers, $now);
            $revokedStudents = $this->revokeStudentsWithoutOtherEvents($removedStudents, $now);

            return [
                'status' => 'ok',
                'id_bank' => $idBank,
                'id_jadwal' => $idJadwal,
                'virtual_class_id' => $virtualClassId,
                'bank_kode' => $bankKode,
                'active_term' => $activeTerm,
                'synced_teachers' => count($teacherIds),
                'synced_students' => count($studentIds),
                'synced_rooms' => count($syncedRoomIds),
                'synced_proctors' => $syncedProctorRows,
                'revoked_teachers' => $revokedTeachers,
                'revoked_students' => $revokedStudents,
                'conflicts' => $conflicts,
            ];
        });
    }

    private function resolveLevelGuruId(?string $positionCode, ?string $positionLabel): int
    {
        $code = strtolower(trim((string) $positionCode));
        $label = trim((string) $positionLabel);

        if (in_array($code, ['kepala_madrasah', 'kepala_sekolah'], true)) {
            $row = $this->fetchOne("SELECT id_level FROM level_guru WHERE id_level = 1 OR LOWER(level) = 'kepala sekolah' ORDER BY id_level ASC LIMIT 1");
            if ($row !== null) {
                return (int) $row['id_level'];
            }

            return $this->insertRow('level_guru', ['level' => 'Kepala Sekolah']);
        }

        if (in_array($code, ['wakil_kepala_madrasah', 'wakil_kepala_sekolah'], true)) {
            $row = $this->fetchOne("SELECT id_level FROM level_guru WHERE id_level = 2 OR LOWER(level) = 'wakil kepala sekolah' ORDER BY id_level ASC LIMIT 1");
            if ($row !== null) {
                return (int) $row['id_level'];
            }

            return $this->insertRow('level_guru', ['level' => 'Wakil Kepala Sekolah']);
        }

        if (in_array($code, ['bimbingan_konseling', 'bk'], true)) {
            $row = $this->fetchOne("SELECT id_level FROM level_guru WHERE id_level = 3 OR LOWER(level) = 'bimbingan konseling' ORDER BY id_level ASC LIMIT 1");
            if ($row !== null) {
                return (int) $row['id_level'];
            }

            return $this->insertRow('level_guru', ['level' => 'Bimbingan Konseling']);
        }

        if (in_array($code, ['wali_kelas', 'walikelas'], true)) {
            $row = $this->fetchOne("SELECT id_level FROM level_guru WHERE id_level = 4 OR LOWER(level) IN ('walikelas', 'wali kelas') ORDER BY id_level ASC LIMIT 1");
            if ($row !== null) {
                return (int) $row['id_level'];
            }

            return $this->insertRow('level_guru', ['level' => 'Walikelas']);
        }

        if (($code === '' || $code === 'guru') && ($label === '' || strtolower($label) === 'guru')) {
            $row = $this->fetchOne("SELECT id_level FROM level_guru WHERE id_level = 5 OR LOWER(level) = 'guru' ORDER BY id_level ASC LIMIT 1");
            if ($row !== null) {
                return (int) $row['id_level'];
            }

            return $this->insertRow('level_guru', ['level' => 'Guru']);
        }

        $effectiveLabel = $label !== '' ? substr($label, 0, 50) : substr(ucwords(str_replace('_', ' ', $code)), 0, 50);
        $existing = $this->fetchOne('SELECT id_level FROM level_guru WHERE LOWER(level) = ? LIMIT 1', [strtolower($effectiveLabel)]);
        if ($existing !== null) {
            return (int) $existing['id_level'];
        }

        return $this->insertRow('level_guru', ['level' => $effectiveLabel]);
    }

    /**
     * @param array<string, mixed> $teacherData
     */
    private function syncTeacherAssignment(int $idGuru, int $idTp, int $idSmt, array $teacherData): void
    {
        $idJabatan = $this->resolveLevelGuruId(
            isset($teacherData['position_code']) ? (string) $teacherData['position_code'] : null,
            isset($teacherData['position_label']) ? (string) $teacherData['position_label'] : null
        );

        $idKelasWali = 0;
        $homeroomLabel = trim((string) ($teacherData['homeroom_class_label'] ?? ''));
        if ($homeroomLabel !== '') {
            $homeroomGrade = max(1, (int) ($teacherData['homeroom_class_grade'] ?? 7));
            $idKelasWali = $this->resolveOrCreateKelas($idTp, $idSmt, $homeroomLabel, $homeroomGrade);
        }

        $mapelKelas = [];
        $assignments = is_array($teacherData['teaching_assignments'] ?? null) ? $teacherData['teaching_assignments'] : [];
        foreach ($assignments as $item) {
            if (! is_array($item)) {
                continue;
            }
            $subjectName = trim((string) ($item['subject_name'] ?? ''));
            if ($subjectName === '') {
                continue;
            }
            $subjectCode = isset($item['subject_code']) && trim((string) $item['subject_code']) !== ''
                ? trim((string) $item['subject_code'])
                : null;
            $idMapel = $this->resolveOrCreateMapel($subjectName, $subjectCode);

            $kelasMapel = [];
            $seenKelas = [];
            $classes = is_array($item['classes'] ?? null) ? $item['classes'] : [];
            foreach ($classes as $cls) {
                if (! is_array($cls)) {
                    continue;
                }
                $groupLabel = trim((string) ($cls['group_label'] ?? ''));
                if ($groupLabel === '') {
                    continue;
                }
                $grade = max(1, (int) ($cls['grade'] ?? 7));
                $idKls = $this->resolveOrCreateKelas($idTp, $idSmt, $groupLabel, $grade);
                if (! isset($seenKelas[$idKls])) {
                    $seenKelas[$idKls] = true;
                    $kelasMapel[] = ['kelas' => (string) $idKls];
                }
            }

            $mapelKelas[] = [
                'id_mapel' => (string) $idMapel,
                'nama_mapel' => substr($subjectName, 0, 50),
                'kelas_mapel' => $kelasMapel,
            ];
        }

        $idJabatanGuru = (string) ($idGuru . $idTp . $idSmt);
        $existing = $this->fetchOne(
            'SELECT id_jabatan_guru FROM jabatan_guru WHERE id_jabatan_guru = ? LIMIT 1',
            [$idJabatanGuru]
        );
        if ($existing === null) {
            $existing = $this->fetchOne(
                'SELECT id_jabatan_guru FROM jabatan_guru WHERE id_guru = ? AND id_tp = ? AND id_smt = ? LIMIT 1',
                [$idGuru, $idTp, $idSmt]
            );
        }

        $serializedMapel = serialize($mapelKelas);
        $serializedEkstra = serialize([]);

        if ($existing !== null) {
            $this->execute(
                'UPDATE jabatan_guru SET id_guru = ?, id_jabatan = ?, id_kelas = ?, mapel_kelas = ?, ekstra_kelas = ?, id_tp = ?, id_smt = ? WHERE id_jabatan_guru = ?',
                [$idGuru, $idJabatan, $idKelasWali, $serializedMapel, $serializedEkstra, $idTp, $idSmt, (string) $existing['id_jabatan_guru']]
            );
        } else {
            $this->insertRow('jabatan_guru', [
                'id_jabatan_guru' => $idJabatanGuru,
                'id_guru' => $idGuru,
                'id_jabatan' => $idJabatan,
                'id_kelas' => $idKelasWali,
                'mapel_kelas' => $serializedMapel,
                'ekstra_kelas' => $serializedEkstra,
                'id_tp' => $idTp,
                'id_smt' => $idSmt,
            ]);
        }

        if ($idKelasWali > 0) {
            $this->execute(
                'UPDATE master_kelas SET guru_id = 0 WHERE id_tp = ? AND id_smt = ? AND guru_id = ? AND id_kelas <> ?',
                [$idTp, $idSmt, $idGuru, $idKelasWali]
            );
            $this->execute(
                'UPDATE master_kelas SET guru_id = ? WHERE id_kelas = ?',
                [$idGuru, $idKelasWali]
            );
        } else {
            $this->execute(
                'UPDATE master_kelas SET guru_id = 0 WHERE id_tp = ? AND id_smt = ? AND guru_id = ?',
                [$idTp, $idSmt, $idGuru]
            );
        }
    }

    /**
     * @param array<string, mixed> $timetableItem
     */
    private function syncClassTimetable(int $idTp, int $idSmt, array $timetableItem): int
    {
        $groupLabel = trim((string) ($timetableItem['group_label'] ?? ''));
        if ($groupLabel === '') {
            return 0;
        }
        $grade = max(1, (int) ($timetableItem['grade'] ?? 7));
        $idKelas = $this->resolveOrCreateKelas($idTp, $idSmt, $groupLabel, $grade);

        $jamMulaiRaw = substr(trim((string) ($timetableItem['kbm_jam_mulai'] ?? '07:00')), 0, 5);
        $jamMulai = preg_match('/^\d{2}:\d{2}$/', $jamMulaiRaw) === 1 ? $jamMulaiRaw : '07:00';
        $jamPel = max(10, (int) ($timetableItem['kbm_jam_pel'] ?? 40));
        $jmlMapelHari = max(1, (int) ($timetableItem['kbm_jml_mapel_hari'] ?? 8));

        $istirahat = [];
        $istInput = is_array($timetableItem['istirahat'] ?? null) ? $timetableItem['istirahat'] : [];
        foreach ($istInput as $item) {
            if (! is_array($item)) {
                continue;
            }
            $istSlot = (int) ($item['ist'] ?? 0);
            if ($istSlot < 1) {
                continue;
            }
            $dur = max(5, (int) ($item['dur'] ?? 15));
            $istirahat[] = [
                'ist' => (string) $istSlot,
                'dur' => (string) $dur,
            ];
        }

        $idKbm = (int) ($idTp . $idSmt . $idKelas);
        $existingKbm = $this->fetchOne(
            'SELECT id_kbm FROM kelas_jadwal_kbm WHERE id_tp = ? AND id_smt = ? AND id_kelas = ? LIMIT 1',
            [$idTp, $idSmt, $idKelas]
        );
        $serializedIstirahat = serialize($istirahat);
        if ($existingKbm !== null) {
            $this->execute(
                'UPDATE kelas_jadwal_kbm SET kbm_jam_pel = ?, kbm_jam_mulai = ?, kbm_jml_mapel_hari = ?, istirahat = ? WHERE id_kbm = ?',
                [$jamPel, $jamMulai, $jmlMapelHari, $serializedIstirahat, (int) $existingKbm['id_kbm']]
            );
        } else {
            $this->insertRow('kelas_jadwal_kbm', [
                'id_kbm' => $idKbm,
                'id_tp' => $idTp,
                'id_smt' => $idSmt,
                'id_kelas' => $idKelas,
                'kbm_jam_pel' => $jamPel,
                'kbm_jam_mulai' => $jamMulai,
                'kbm_jml_mapel_hari' => $jmlMapelHari,
                'istirahat' => $serializedIstirahat,
            ]);
        }

        // Non-destructive reset of stale slots for this class/term
        $this->execute(
            'UPDATE kelas_jadwal_mapel SET id_mapel = 0 WHERE id_tp = ? AND id_smt = ? AND id_kelas = ?',
            [$idTp, $idSmt, $idKelas]
        );

        $syncedSlots = 0;
        $slotsInput = is_array($timetableItem['slots'] ?? null) ? $timetableItem['slots'] : [];
        foreach ($slotsInput as $slot) {
            if (! is_array($slot)) {
                continue;
            }
            $idHari = (int) ($slot['id_hari'] ?? 0);
            $jamKe = (int) ($slot['jam_ke'] ?? 0);
            if ($idHari < 1 || $idHari > 7 || $jamKe < 1) {
                continue;
            }
            $subjectName = trim((string) ($slot['subject_name'] ?? ''));
            $subjectCode = isset($slot['subject_code']) && trim((string) $slot['subject_code']) !== ''
                ? trim((string) $slot['subject_code'])
                : null;
            $idMapel = $subjectName !== '' ? $this->resolveOrCreateMapel($subjectName, $subjectCode) : 0;

            $idJadwal = (int) ($idTp . $idSmt . $idKelas . $idHari . $jamKe);
            $existingSlot = $this->fetchOne(
                'SELECT id_jadwal FROM kelas_jadwal_mapel WHERE id_tp = ? AND id_smt = ? AND id_kelas = ? AND id_hari = ? AND jam_ke = ? LIMIT 1',
                [$idTp, $idSmt, $idKelas, $idHari, $jamKe]
            );
            if ($existingSlot !== null) {
                $this->execute(
                    'UPDATE kelas_jadwal_mapel SET id_mapel = ? WHERE id_jadwal = ?',
                    [$idMapel, (int) $existingSlot['id_jadwal']]
                );
            } else {
                $this->insertRow('kelas_jadwal_mapel', [
                    'id_jadwal' => $idJadwal,
                    'id_tp' => $idTp,
                    'id_smt' => $idSmt,
                    'id_kelas' => $idKelas,
                    'id_hari' => $idHari,
                    'jam_ke' => $jamKe,
                    'id_mapel' => $idMapel,
                ]);
            }

            if ($idMapel > 0) {
                $syncedSlots++;
            }
        }

        return $syncedSlots;
    }

    private function resolveOrCreateCbtRuang(string $roomName, ?string $roomCode = null): int
    {
        $cleanName = substr(trim($roomName) !== '' ? trim($roomName) : 'Ruang 1', 0, 50);
        $cleanCode = $roomCode !== null ? trim($roomCode) : '';

        $row = $this->fetchOne(
            'SELECT id_ruang FROM cbt_ruang WHERE LOWER(nama_ruang) = ? LIMIT 1',
            [strtolower($cleanName)]
        );
        if ($row !== null) {
            return (int) $row['id_ruang'];
        }

        if ($cleanCode !== '') {
            $byCode = $this->fetchOne(
                'SELECT id_ruang FROM cbt_ruang WHERE LOWER(kode_ruang) = ? LIMIT 1',
                [strtolower($cleanCode)]
            );
            if ($byCode !== null) {
                return (int) $byCode['id_ruang'];
            }
        }

        if ($cleanCode === '') {
            if (preg_match('/^ruang\s*(\d+)$/i', $cleanName, $matches) === 1) {
                $cleanCode = 'R' . $matches[1];
            } else {
                $cleanCode = strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $cleanName) ?: 'RG', 0, 10));
            }
        }

        return $this->insertRow('cbt_ruang', [
            'nama_ruang' => $cleanName,
            'kode_ruang' => substr($cleanCode, 0, 10),
        ]);
    }

    private function resolveOrCreateCbtSesi(
        ?string $sessionCode = null,
        ?string $sessionName = null,
        ?string $startTime = null,
        ?string $endTime = null
    ): int {
        $cleanCode = $sessionCode !== null ? substr(trim($sessionCode), 0, 10) : '';
        $normStart = $this->normalizeSessionTime($startTime);
        $normEnd = $this->normalizeSessionTime($endTime);
        $hasTimes = ($normStart !== null && $normEnd !== null);
        $cleanName = ($sessionName !== null && trim($sessionName) !== '')
            ? substr(trim($sessionName), 0, 50)
            : ($cleanCode !== '' ? ('Sesi ' . ltrim(strtoupper($cleanCode), 'S')) : 'Sesi 1');
        if (trim($cleanName) === 'Sesi') {
            $cleanName = $cleanCode !== '' ? $cleanCode : 'Sesi 1';
        }

        if ($cleanCode !== '') {
            $row = $this->fetchOne(
                'SELECT id_sesi FROM cbt_sesi WHERE LOWER(kode_sesi) = ? LIMIT 1',
                [strtolower($cleanCode)]
            );
            if ($row !== null) {
                $idSesi = (int) $row['id_sesi'];
                if ($hasTimes) {
                    $this->execute(
                        'UPDATE cbt_sesi SET nama_sesi = ?, waktu_mulai = ?, waktu_akhir = ?, aktif = 1 WHERE id_sesi = ?',
                        [$cleanName, $normStart, $normEnd, $idSesi]
                    );
                }

                return $idSesi;
            }

            if ($hasTimes) {
                return $this->insertRow('cbt_sesi', [
                    'nama_sesi' => $cleanName,
                    'kode_sesi' => $cleanCode,
                    'waktu_mulai' => $normStart,
                    'waktu_akhir' => $normEnd,
                    'aktif' => 1,
                ]);
            }
        }

        $active = $this->fetchOne('SELECT id_sesi FROM cbt_sesi WHERE aktif = 1 ORDER BY id_sesi ASC LIMIT 1');
        if ($active !== null) {
            return (int) $active['id_sesi'];
        }

        $any = $this->fetchOne('SELECT id_sesi FROM cbt_sesi ORDER BY id_sesi ASC LIMIT 1');
        if ($any !== null) {
            return (int) $any['id_sesi'];
        }

        return $this->insertRow('cbt_sesi', [
            'nama_sesi' => 'Sesi 1',
            'kode_sesi' => 'S1',
            'waktu_mulai' => $normStart ?? '07:00:00',
            'waktu_akhir' => $normEnd ?? '17:00:00',
            'aktif' => 1,
        ]);
    }

    private function normalizeSessionTime(?string $time): ?string
    {
        if ($time === null) {
            return null;
        }
        $trimmed = trim($time);
        if (preg_match('/^(\d{2}):(\d{2})(?::(\d{2}))?$/', $trimmed, $m) === 1) {
            $sec = $m[3] ?? '00';

            return sprintf('%s:%s:%s', $m[1], $m[2], $sec);
        }

        return null;
    }

    private function combineDateTime(string $date, string $time): ?string
    {
        $date = trim($date);
        $time = trim($time);
        if ($date === '') {
            return null;
        }
        if (strlen($time) === 5) {
            $time .= ':00';
        }
        if ($time === '') {
            $time = '00:00:00';
        }

        return substr($date, 0, 10) . ' ' . substr($time, 0, 8);
    }

    /**
     * @param array<int, int> $removedTeacherIds
     */
    private function revokeTeachersWithoutOtherEvents(array $removedTeacherIds, string $now): int
    {
        if ($removedTeacherIds === []) {
            return 0;
        }

        $events = $this->fetchAll('SELECT allowed_teacher_ids FROM integration_exam_events');
        $activeTeacherPool = [];
        foreach ($events as $event) {
            foreach ($this->decodeIdArray($event['allowed_teacher_ids'] ?? null) as $tid) {
                $activeTeacherPool[$tid] = true;
            }
        }

        $revoked = 0;
        foreach ($removedTeacherIds as $idGuru) {
            if (isset($activeTeacherPool[$idGuru])) {
                continue;
            }
            $link = $this->fetchOne('SELECT id, id_user FROM integration_teacher_links WHERE id_guru = ? LIMIT 1', [$idGuru]);
            if ($link !== null) {
                $this->execute('UPDATE integration_teacher_links SET is_active = 0, updated_at = ? WHERE id = ?', [$now, (int) $link['id']]);
                $this->execute('UPDATE users SET active = 0 WHERE id = ?', [(int) $link['id_user']]);
                $revoked++;
            }
        }

        return $revoked;
    }

    /**
     * @param array<int, int> $removedStudentIds
     */
    private function revokeStudentsWithoutOtherEvents(array $removedStudentIds, string $now): int
    {
        if ($removedStudentIds === []) {
            return 0;
        }

        $events = $this->fetchAll('SELECT allowed_student_ids FROM integration_exam_events WHERE grading_closed = 0');
        $activeStudentPool = [];
        foreach ($events as $event) {
            foreach ($this->decodeIdArray($event['allowed_student_ids'] ?? null) as $sid) {
                $activeStudentPool[$sid] = true;
            }
        }

        $revoked = 0;
        foreach ($removedStudentIds as $idSiswa) {
            if (isset($activeStudentPool[$idSiswa])) {
                continue;
            }
            $link = $this->fetchOne('SELECT id, participant_code, is_temporary FROM integration_student_links WHERE id_siswa = ? LIMIT 1', [$idSiswa]);
            if ($link !== null) {
                $this->execute('UPDATE integration_student_links SET is_active = 0, updated_at = ? WHERE id = ?', [$now, (int) $link['id']]);
                $siswa = $this->fetchOne('SELECT username FROM master_siswa WHERE id_siswa = ? LIMIT 1', [$idSiswa]);
                $username = $siswa !== null ? (string) $siswa['username'] : (string) $link['participant_code'];
                if ($username !== '') {
                    $this->execute('UPDATE users SET active = 0 WHERE username = ?', [$username]);
                }
                if ((int) ($link['is_temporary'] ?? 0) === 1) {
                    $this->execute('UPDATE buku_induk SET status = 4 WHERE id_siswa = ?', [$idSiswa]);
                }
                $revoked++;
            }
        }

        return $revoked;
    }

    /**
     * @return array<int, int>
     */
    public function decodeIdArray(?string $json): array
    {
        if ($json === null || trim($json) === '') {
            return [];
        }
        $decoded = json_decode($json, true);
        if (! is_array($decoded)) {
            return [];
        }

        return array_values(array_unique(array_map('intval', $decoded)));
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getExamEventByWorkspace(string $eventSource, string $workspaceEventId): ?array
    {
        return $this->fetchOne(
            'SELECT * FROM integration_exam_events WHERE event_source = ? AND workspace_event_id = ? LIMIT 1',
            [$eventSource, $workspaceEventId]
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getExamEventByJadwal(int $idJadwal): ?array
    {
        return $this->fetchOne(
            'SELECT * FROM integration_exam_events WHERE id_jadwal = ? LIMIT 1',
            [$idJadwal]
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findStudentLinkByParticipant(string $participantType, string $workspaceParticipantId): ?array
    {
        return $this->fetchOne(
            'SELECT * FROM integration_student_links WHERE participant_type = ? AND workspace_participant_id = ? LIMIT 1',
            [$participantType, $workspaceParticipantId]
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findStudentLinkBySiswaId(int $idSiswa): ?array
    {
        return $this->fetchOne(
            'SELECT * FROM integration_student_links WHERE id_siswa = ? LIMIT 1',
            [$idSiswa]
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findTeacherLinkByWorkspaceUser(int $workspaceUserId): ?array
    {
        return $this->fetchOne(
            'SELECT * FROM integration_teacher_links WHERE workspace_user_id = ? LIMIT 1',
            [$workspaceUserId]
        );
    }

    public function isAdminUser(int $idUser): bool
    {
        $row = $this->fetchOne(
            "SELECT u.id
             FROM users u
             INNER JOIN users_groups ug ON ug.user_id = u.id
             INNER JOIN groups g ON g.id = ug.group_id
             WHERE u.id = ? AND g.name = 'admin' AND u.active = 1
             LIMIT 1",
            [$idUser]
        );

        return $row !== null;
    }

    public function isActiveAdminUsername(string $username): bool
    {
        $clean = trim($username);
        if ($clean === '') {
            return false;
        }

        $row = $this->fetchOne(
            "SELECT u.id
             FROM users u
             INNER JOIN users_groups ug ON ug.user_id = u.id
             INNER JOIN groups g ON g.id = ug.group_id
             WHERE u.username = ? AND g.name = 'admin' AND u.active = 1
             LIMIT 1",
            [$clean]
        );

        return $row !== null;
    }

    public function isActiveAdminResetTarget(?string $selector, int $userId = 0): bool
    {
        $selector = trim((string) $selector);
        if ($selector !== '') {
            $row = $this->fetchOne(
                "SELECT u.id
                 FROM users u
                 INNER JOIN users_groups ug ON ug.user_id = u.id
                 INNER JOIN groups g ON g.id = ug.group_id
                 WHERE u.forgotten_password_selector = ? AND g.name = 'admin' AND u.active = 1
                 LIMIT 1",
                [$selector]
            );

            return $row !== null;
        }

        if ($userId > 0) {
            return $this->isAdminUser($userId);
        }

        return false;
    }

    /**
     * Live lookup against integration_exam_events for a teacher user.
     *
     * @return array{id_guru:?int, events:array<int, array<string, mixed>>, allowed_bank_ids:array<int, int>, allowed_jadwal_ids:array<int, int>}
     */
    public function getAllowedEventsForTeacherUser(int $idUser): array
    {
        $link = $this->fetchOne(
            'SELECT id_guru FROM integration_teacher_links WHERE id_user = ? AND is_active = 1 LIMIT 1',
            [$idUser]
        );
        $idGuru = $link !== null ? (int) $link['id_guru'] : null;

        if ($idGuru === null) {
            $guru = $this->fetchOne('SELECT id_guru FROM master_guru WHERE id_user = ? LIMIT 1', [$idUser]);
            $idGuru = $guru !== null ? (int) $guru['id_guru'] : null;
        }

        if ($idGuru === null || $idGuru <= 0) {
            return [
                'id_guru' => null,
                'events' => [],
                'allowed_bank_ids' => [],
                'allowed_jadwal_ids' => [],
            ];
        }

        $allEvents = $this->fetchAll('SELECT * FROM integration_exam_events');
        $matched = [];
        $bankIds = [];
        $jadwalIds = [];

        foreach ($allEvents as $event) {
            $teachers = $this->decodeIdArray($event['allowed_teacher_ids'] ?? null);
            if (in_array($idGuru, $teachers, true)) {
                $matched[] = $event;
                $bankIds[] = (int) $event['id_bank'];
                $jadwalIds[] = (int) $event['id_jadwal'];
            }
        }

        return [
            'id_guru' => $idGuru,
            'events' => $matched,
            'allowed_bank_ids' => array_values(array_unique($bankIds)),
            'allowed_jadwal_ids' => array_values(array_unique($jadwalIds)),
        ];
    }

    /**
     * Returns deduplicated positive IDs of all Workspace-synced banks and schedules.
     *
     * @return array{synced_bank_ids: array<int, int>, synced_jadwal_ids: array<int, int>}
     */
    public function getSyncedBankAndScheduleIds(): array
    {
        $rows = $this->fetchAll('SELECT id_bank, id_jadwal FROM integration_exam_events');
        $bankIds = [];
        $jadwalIds = [];

        foreach ($rows as $row) {
            $bid = (int) ($row['id_bank'] ?? 0);
            $jid = (int) ($row['id_jadwal'] ?? 0);
            if ($bid > 0) {
                $bankIds[] = $bid;
            }
            if ($jid > 0) {
                $jadwalIds[] = $jid;
            }
        }

        return [
            'synced_bank_ids' => array_values(array_unique($bankIds)),
            'synced_jadwal_ids' => array_values(array_unique($jadwalIds)),
        ];
    }

    /**
     * Combined access scope for a teacher: assigned Workspace-synced exams + own local UH exams.
     *
     * @return array{
     *   id_guru: ?int,
     *   events: array<int, array<string, mixed>>,
     *   synced_bank_ids: array<int, int>,
     *   synced_jadwal_ids: array<int, int>,
     *   allowed_synced_bank_ids: array<int, int>,
     *   allowed_synced_jadwal_ids: array<int, int>,
     *   own_local_bank_ids: array<int, int>,
     *   own_local_jadwal_ids: array<int, int>,
     *   accessible_bank_ids: array<int, int>,
     *   accessible_jadwal_ids: array<int, int>
     * }
     */
    public function getTeacherAccessScope(int $idUser): array
    {
        $base = $this->getAllowedEventsForTeacherUser($idUser);
        $synced = $this->getSyncedBankAndScheduleIds();
        $idGuru = $base['id_guru'];

        $ownLocalBankIds = [];
        $ownLocalJadwalIds = [];

        if ($idGuru !== null && $idGuru > 0) {
            $bankRows = $this->fetchAll(
                'SELECT id_bank FROM cbt_bank_soal WHERE bank_guru_id = ?',
                [$idGuru]
            );
            foreach ($bankRows as $row) {
                $bid = (int) ($row['id_bank'] ?? 0);
                if ($bid > 0 && ! in_array($bid, $synced['synced_bank_ids'], true)) {
                    $ownLocalBankIds[] = $bid;
                }
            }

            $jadwalRows = $this->fetchAll(
                'SELECT j.id_jadwal
                 FROM cbt_jadwal j
                 INNER JOIN cbt_bank_soal b ON b.id_bank = j.id_bank
                 WHERE b.bank_guru_id = ?',
                [$idGuru]
            );
            foreach ($jadwalRows as $row) {
                $jid = (int) ($row['id_jadwal'] ?? 0);
                if ($jid > 0 && ! in_array($jid, $synced['synced_jadwal_ids'], true)) {
                    $ownLocalJadwalIds[] = $jid;
                }
            }
        }

        $ownLocalBankIds = array_values(array_unique($ownLocalBankIds));
        $ownLocalJadwalIds = array_values(array_unique($ownLocalJadwalIds));

        return [
            'id_guru' => $idGuru,
            'events' => $base['events'],
            'synced_bank_ids' => $synced['synced_bank_ids'],
            'synced_jadwal_ids' => $synced['synced_jadwal_ids'],
            'allowed_synced_bank_ids' => $base['allowed_bank_ids'],
            'allowed_synced_jadwal_ids' => $base['allowed_jadwal_ids'],
            'own_local_bank_ids' => $ownLocalBankIds,
            'own_local_jadwal_ids' => $ownLocalJadwalIds,
            'accessible_bank_ids' => array_values(array_unique(array_merge($base['allowed_bank_ids'], $ownLocalBankIds))),
            'accessible_jadwal_ids' => array_values(array_unique(array_merge($base['allowed_jadwal_ids'], $ownLocalJadwalIds))),
        ];
    }

    public function findBankIdBySoalId(int $idSoal): ?int
    {
        if ($idSoal <= 0) {
            return null;
        }

        $row = $this->fetchOne('SELECT bank_id FROM cbt_soal WHERE id_soal = ? LIMIT 1', [$idSoal]);
        $bankId = $row !== null ? (int) ($row['bank_id'] ?? 0) : 0;

        return $bankId > 0 ? $bankId : null;
    }

    /**
     * Live lookup against integration_exam_events for a student user.
     *
     * @return array{id_siswa:?int, is_linked:bool, allowed_jadwal_ids:array<int, int>, is_temporary:bool, is_active:bool, expires_at:?string, participant_type:?string}
     */
    public function getAllowedScheduleIdsForStudentUser(int $idUser): array
    {
        $user = $this->fetchOne('SELECT username FROM users WHERE id = ? LIMIT 1', [$idUser]);
        if ($user === null) {
            return [
                'id_siswa' => null,
                'is_linked' => false,
                'allowed_jadwal_ids' => [],
                'is_temporary' => false,
                'is_active' => true,
                'expires_at' => null,
                'participant_type' => null,
            ];
        }

        $siswa = $this->fetchOne('SELECT id_siswa FROM master_siswa WHERE username = ? LIMIT 1', [(string) $user['username']]);
        if ($siswa === null) {
            return [
                'id_siswa' => null,
                'is_linked' => false,
                'allowed_jadwal_ids' => [],
                'is_temporary' => false,
                'is_active' => true,
                'expires_at' => null,
                'participant_type' => null,
            ];
        }

        $idSiswa = (int) $siswa['id_siswa'];
        $link = $this->findStudentLinkBySiswaId($idSiswa);
        $isLinked = $link !== null;
        $isTemporary = $link !== null && (int) ($link['is_temporary'] ?? 0) === 1;
        $isActive = $link === null ? true : ((int) ($link['is_active'] ?? 0) === 1);
        $expiresAt = $link !== null && ! empty($link['expires_at']) ? (string) $link['expires_at'] : null;
        $participantType = $link !== null ? (string) ($link['participant_type'] ?? 'student') : null;

        $allEvents = $this->fetchAll('SELECT id_jadwal, allowed_student_ids, grading_closed FROM integration_exam_events');
        $jadwalIds = [];
        foreach ($allEvents as $event) {
            if ($isTemporary && (int) ($event['grading_closed'] ?? 0) === 1) {
                continue;
            }
            $students = $this->decodeIdArray($event['allowed_student_ids'] ?? null);
            if (in_array($idSiswa, $students, true)) {
                $jadwalIds[] = (int) $event['id_jadwal'];
            }
        }

        return [
            'id_siswa' => $idSiswa,
            'is_linked' => $isLinked,
            'allowed_jadwal_ids' => array_values(array_unique($jadwalIds)),
            'is_temporary' => $isTemporary,
            'is_active' => $isActive,
            'expires_at' => $expiresAt,
            'participant_type' => $participantType,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getLatestActiveAttempt(int $idJadwal, int $idSiswa): ?array
    {
        return $this->fetchOne(
            'SELECT * FROM integration_cbt_attempts WHERE id_jadwal = ? AND id_siswa = ? AND is_active = 1 ORDER BY attempt_number DESC LIMIT 1',
            [$idJadwal, $idSiswa]
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function getOrCreateActiveAttempt(
        int $idJadwal,
        int $idSiswa,
        string $eventSource = 'exam_schedule',
        string $workspaceEventId = '',
        string $participantType = 'student',
        string $workspaceParticipantId = ''
    ): array {
        $existing = $this->getLatestActiveAttempt($idJadwal, $idSiswa);
        if ($existing !== null) {
            return $existing;
        }

        if ($workspaceEventId === '') {
            $event = $this->getExamEventByJadwal($idJadwal);
            if ($event !== null) {
                $eventSource = (string) $event['event_source'];
                $workspaceEventId = (string) $event['workspace_event_id'];
            } else {
                $workspaceEventId = (string) $idJadwal;
            }
        }

        if ($workspaceParticipantId === '') {
            $link = $this->findStudentLinkBySiswaId($idSiswa);
            if ($link !== null) {
                $participantType = (string) $link['participant_type'];
                $workspaceParticipantId = (string) $link['workspace_participant_id'];
            } else {
                $workspaceParticipantId = (string) $idSiswa;
            }
        }

        $maxRow = $this->fetchOne(
            'SELECT COALESCE(MAX(attempt_number), 0) AS max_num FROM integration_cbt_attempts WHERE id_jadwal = ? AND id_siswa = ?',
            [$idJadwal, $idSiswa]
        );
        $nextNumber = ((int) ($maxRow['max_num'] ?? 0)) + 1;

        $now = $this->nowString();
        $attemptId = $this->generateUuidV4();

        $this->insertRow('integration_cbt_attempts', [
            'attempt_id' => $attemptId,
            'event_source' => $eventSource,
            'workspace_event_id' => $workspaceEventId,
            'id_jadwal' => $idJadwal,
            'id_siswa' => $idSiswa,
            'participant_type' => $participantType,
            'workspace_participant_id' => $workspaceParticipantId,
            'attempt_number' => $nextNumber,
            'is_active' => 1,
            'attempt_status' => 'in_progress',
            'grading_status' => 'pending_grading',
            'grading_revision' => 0,
            'pg_nilai' => 0.00,
            'kompleks_nilai' => 0.00,
            'jodohkan_nilai' => 0.00,
            'isian_nilai' => 0.00,
            'essai_nilai' => 0.00,
            'total_nilai' => 0.00,
            'started_at' => $now,
            'finished_at' => null,
            'graded_at' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return $this->fetchOne('SELECT * FROM integration_cbt_attempts WHERE attempt_id = ? LIMIT 1', [$attemptId]) ?? [];
    }

    /**
     * Archive the latest active attempt (or legacy cbt_durasi_siswa) before Siswa/ulangiUjian or Siswa/applyAction deletes it.
     *
     * @return array<string, mixed>|null
     */
    public function archiveActiveAttempt(int $idJadwal, int $idSiswa): ?array
    {
        if ($idJadwal <= 0 || $idSiswa <= 0) {
            return null;
        }

        return $this->transaction(function () use ($idJadwal, $idSiswa): ?array {
            $active = $this->getLatestActiveAttempt($idJadwal, $idSiswa);
            $durasi = $this->fetchOne(
                'SELECT * FROM cbt_durasi_siswa WHERE id_jadwal = ? AND id_siswa = ? ORDER BY id_durasi DESC LIMIT 1',
                [$idJadwal, $idSiswa]
            );
            $nilai = $this->fetchOne(
                'SELECT * FROM cbt_nilai WHERE id_jadwal = ? AND id_siswa = ? ORDER BY id_nilai DESC LIMIT 1',
                [$idJadwal, $idSiswa]
            );

            if ($active === null && $durasi === null && $nilai === null) {
                return null;
            }

            $now = $this->nowString();
            $startedAt = ($durasi !== null && trim((string) ($durasi['mulai'] ?? '')) !== '')
                ? trim((string) $durasi['mulai'])
                : ($active['started_at'] ?? null);
            $finishedAt = ($durasi !== null && trim((string) ($durasi['selesai'] ?? '')) !== '')
                ? trim((string) $durasi['selesai'])
                : ($active['finished_at'] ?? null);

            $scores = $this->extractScoresForAttempt($idJadwal, $idSiswa, $nilai, $active);

            if ($active !== null) {
                $event = $this->getExamEventByJadwal($idJadwal);
                $wasSubmittedOrSynced = ((string) ($active['attempt_status'] ?? '') === 'submitted')
                    || ((int) ($active['grading_revision'] ?? 0) > 0);
                $nextRevision = ($event !== null && $wasSubmittedOrSynced)
                    ? (((int) ($active['grading_revision'] ?? 0)) + 1)
                    : (int) ($active['grading_revision'] ?? 0);

                $this->execute(
                    'UPDATE integration_cbt_attempts
                     SET is_active = 0,
                         attempt_status = ?,
                         grading_revision = ?,
                         pg_nilai = ?,
                         kompleks_nilai = ?,
                         jodohkan_nilai = ?,
                         isian_nilai = ?,
                         essai_nilai = ?,
                         total_nilai = ?,
                         started_at = ?,
                         finished_at = ?,
                         updated_at = ?
                     WHERE attempt_id = ?',
                    [
                        'reset_archived',
                        $nextRevision,
                        $scores['pg_nilai'],
                        $scores['kompleks_nilai'],
                        $scores['jodohkan_nilai'],
                        $scores['isian_nilai'],
                        $scores['essai_nilai'],
                        $scores['total_nilai'],
                        $startedAt,
                        $finishedAt,
                        $now,
                        (string) $active['attempt_id'],
                    ]
                );

                $archived = $this->fetchOne('SELECT * FROM integration_cbt_attempts WHERE attempt_id = ? LIMIT 1', [(string) $active['attempt_id']]);
                if ($archived !== null && $event !== null && $wasSubmittedOrSynced) {
                    $this->enqueueOutbox((string) $archived['attempt_id'], $nextRevision, $this->buildResultPayload($archived));
                }

                return $archived;
            }

            $event = $this->getExamEventByJadwal($idJadwal);
            $eventSource = $event !== null ? (string) $event['event_source'] : 'exam_schedule';
            $workspaceEventId = $event !== null ? (string) $event['workspace_event_id'] : (string) $idJadwal;

            $link = $this->findStudentLinkBySiswaId($idSiswa);
            $participantType = $link !== null ? (string) $link['participant_type'] : 'student';
            $workspaceParticipantId = $link !== null ? (string) $link['workspace_participant_id'] : (string) $idSiswa;

            $maxRow = $this->fetchOne(
                'SELECT COALESCE(MAX(attempt_number), 0) AS max_num FROM integration_cbt_attempts WHERE id_jadwal = ? AND id_siswa = ?',
                [$idJadwal, $idSiswa]
            );
            $nextNumber = ((int) ($maxRow['max_num'] ?? 0)) + 1;
            $attemptId = $this->generateUuidV4();

            $this->insertRow('integration_cbt_attempts', [
                'attempt_id' => $attemptId,
                'event_source' => $eventSource,
                'workspace_event_id' => $workspaceEventId,
                'id_jadwal' => $idJadwal,
                'id_siswa' => $idSiswa,
                'participant_type' => $participantType,
                'workspace_participant_id' => $workspaceParticipantId,
                'attempt_number' => $nextNumber,
                'is_active' => 0,
                'attempt_status' => 'reset_archived',
                'grading_status' => ($nilai !== null && (int) ($nilai['dikoreksi'] ?? 0) === 1) ? 'final' : 'pending_grading',
                'grading_revision' => 1,
                'pg_nilai' => $scores['pg_nilai'],
                'kompleks_nilai' => $scores['kompleks_nilai'],
                'jodohkan_nilai' => $scores['jodohkan_nilai'],
                'isian_nilai' => $scores['isian_nilai'],
                'essai_nilai' => $scores['essai_nilai'],
                'total_nilai' => $scores['total_nilai'],
                'started_at' => $startedAt,
                'finished_at' => $finishedAt,
                'graded_at' => ($nilai !== null && (int) ($nilai['dikoreksi'] ?? 0) === 1) ? $now : null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            return $this->fetchOne('SELECT * FROM integration_cbt_attempts WHERE attempt_id = ? LIMIT 1', [$attemptId]);
        });
    }

    /**
     * @param array<string, mixed>|null $nilai
     * @param array<string, mixed>|null $existingAttempt
     * @return array{pg_nilai:float, kompleks_nilai:float, jodohkan_nilai:float, isian_nilai:float, essai_nilai:float, total_nilai:float}
     */
    private function extractScoresForAttempt(int $idJadwal, int $idSiswa, ?array $nilai, ?array $existingAttempt): array
    {
        if ($nilai !== null) {
            $pg = round((float) ($nilai['pg_nilai'] ?? 0), 2);
            $kompleks = round((float) ($nilai['kompleks_nilai'] ?? 0), 2);
            $jodohkan = round((float) ($nilai['jodohkan_nilai'] ?? 0), 2);
            $isian = round((float) ($nilai['isian_nilai'] ?? 0), 2);
            $essai = round((float) ($nilai['essai_nilai'] ?? 0), 2);

            return [
                'pg_nilai' => $pg,
                'kompleks_nilai' => $kompleks,
                'jodohkan_nilai' => $jodohkan,
                'isian_nilai' => $isian,
                'essai_nilai' => $essai,
                'total_nilai' => round($pg + $kompleks + $jodohkan + $isian + $essai, 2),
            ];
        }

        $jadwal = $this->fetchOne('SELECT id_bank FROM cbt_jadwal WHERE id_jadwal = ? LIMIT 1', [$idJadwal]);
        $bank = $jadwal !== null ? $this->fetchOne('SELECT * FROM cbt_bank_soal WHERE id_bank = ? LIMIT 1', [(int) $jadwal['id_bank']]) : null;
        if ($bank !== null) {
            $computed = $this->computeObjectiveScoresFromAnswers($idJadwal, $idSiswa, $bank);
            if ($computed['total_nilai'] > 0) {
                return $computed;
            }
        }

        if ($existingAttempt !== null) {
            return [
                'pg_nilai' => round((float) ($existingAttempt['pg_nilai'] ?? 0), 2),
                'kompleks_nilai' => round((float) ($existingAttempt['kompleks_nilai'] ?? 0), 2),
                'jodohkan_nilai' => round((float) ($existingAttempt['jodohkan_nilai'] ?? 0), 2),
                'isian_nilai' => round((float) ($existingAttempt['isian_nilai'] ?? 0), 2),
                'essai_nilai' => round((float) ($existingAttempt['essai_nilai'] ?? 0), 2),
                'total_nilai' => round((float) ($existingAttempt['total_nilai'] ?? 0), 2),
            ];
        }

        return [
            'pg_nilai' => 0.00,
            'kompleks_nilai' => 0.00,
            'jodohkan_nilai' => 0.00,
            'isian_nilai' => 0.00,
            'essai_nilai' => 0.00,
            'total_nilai' => 0.00,
        ];
    }

    /**
     * Compute objective scores directly from cbt_soal_siswa + cbt_bank_soal when cbt_nilai is absent.
     *
     * @param array<string, mixed> $bank
     * @return array{pg_nilai:float, kompleks_nilai:float, jodohkan_nilai:float, isian_nilai:float, essai_nilai:float, total_nilai:float}
     */
    public function computeObjectiveScoresFromAnswers(int $idJadwal, int $idSiswa, array $bank): array
    {
        $rows = $this->fetchAll(
            'SELECT jenis_soal, jawaban_siswa, jawaban_benar, point_soal, nilai_koreksi
             FROM cbt_soal_siswa
             WHERE id_jadwal = ? AND id_siswa = ?',
            [$idJadwal, $idSiswa]
        );

        $tampilPg = (int) ($bank['tampil_pg'] ?? 0);
        $bobotPg = (float) ($bank['bobot_pg'] ?? 0);
        $tampilKompleks = (int) ($bank['tampil_kompleks'] ?? 0);
        $bobotKompleks = (float) ($bank['bobot_kompleks'] ?? 0);
        $tampilJodohkan = (int) ($bank['tampil_jodohkan'] ?? 0);
        $bobotJodohkan = (float) ($bank['bobot_jodohkan'] ?? 0);

        $pgCorrect = 0;
        $kompleksSum = 0.0;
        $jodohkanSum = 0.0;

        foreach ($rows as $row) {
            $jenis = (int) ($row['jenis_soal'] ?? 0);
            $ans = strtoupper(trim((string) ($row['jawaban_siswa'] ?? '')));
            $key = strtoupper(trim((string) ($row['jawaban_benar'] ?? '')));

            if ($jenis === 1) {
                if ($ans !== '' && $key !== '' && $ans === $key) {
                    $pgCorrect++;
                }
            } elseif ($jenis === 2) {
                $score = max((float) ($row['nilai_koreksi'] ?? 0), (float) ($row['point_soal'] ?? 0));
                if ($score <= 0 && $ans !== '' && $key !== '' && $ans === $key && $tampilKompleks > 0 && $bobotKompleks > 0) {
                    $score = $bobotKompleks / $tampilKompleks;
                }
                $kompleksSum += $score;
            } elseif ($jenis === 3) {
                $score = max((float) ($row['nilai_koreksi'] ?? 0), (float) ($row['point_soal'] ?? 0));
                if ($score <= 0 && $ans !== '' && $key !== '' && $ans === $key && $tampilJodohkan > 0 && $bobotJodohkan > 0) {
                    $score = $bobotJodohkan / $tampilJodohkan;
                }
                $jodohkanSum += $score;
            }
        }

        $pgNilai = ($tampilPg > 0 && $bobotPg > 0) ? round(($pgCorrect / $tampilPg) * $bobotPg, 2) : 0.00;
        $kompleksNilai = $bobotKompleks > 0 ? round(min($bobotKompleks, $kompleksSum), 2) : round($kompleksSum, 2);
        $jodohkanNilai = $bobotJodohkan > 0 ? round(min($bobotJodohkan, $jodohkanSum), 2) : round($jodohkanSum, 2);

        return [
            'pg_nilai' => $pgNilai,
            'kompleks_nilai' => $kompleksNilai,
            'jodohkan_nilai' => $jodohkanNilai,
            'isian_nilai' => 0.00,
            'essai_nilai' => 0.00,
            'total_nilai' => round($pgNilai + $kompleksNilai + $jodohkanNilai, 2),
        ];
    }

    /**
     * Finalize or update active attempt after Siswa/selesaiujian, Siswa/applyaction (force), or Cbtnilai/* grading.
     * Enqueues integration_result_outbox transactionally when grading_status is 'final'.
     *
     * @return array{attempt:array<string, mixed>, outbox_id:?int}|null
     */
    public function finalizeOrUpdateAttempt(int $idJadwal, int $idSiswa, bool $isRegrade = false): ?array
    {
        if ($idJadwal <= 0 || $idSiswa <= 0) {
            return null;
        }

        $jadwal = $this->fetchOne('SELECT * FROM cbt_jadwal WHERE id_jadwal = ? LIMIT 1', [$idJadwal]);
        if ($jadwal === null) {
            return null;
        }

        $bank = $this->fetchOne('SELECT * FROM cbt_bank_soal WHERE id_bank = ? LIMIT 1', [(int) $jadwal['id_bank']]);
        if ($bank === null) {
            return null;
        }

        $durasi = $this->fetchOne(
            'SELECT * FROM cbt_durasi_siswa WHERE id_jadwal = ? AND id_siswa = ? ORDER BY id_durasi DESC LIMIT 1',
            [$idJadwal, $idSiswa]
        );
        $nilai = $this->fetchOne(
            'SELECT * FROM cbt_nilai WHERE id_jadwal = ? AND id_siswa = ? ORDER BY id_nilai DESC LIMIT 1',
            [$idJadwal, $idSiswa]
        );

        $isCompleted = $durasi !== null && (int) ($durasi['status'] ?? 0) === 2;
        if (! $isCompleted && $nilai === null && ! $isRegrade) {
            return null;
        }

        $isPureObjective = ((int) ($bank['tampil_esai'] ?? 0) === 0 && (int) ($bank['tampil_isian'] ?? 0) === 0);

        return $this->transaction(function () use ($idJadwal, $idSiswa, $bank, $durasi, $nilai, $isPureObjective, $isRegrade): array {
            $attempt = $this->getOrCreateActiveAttempt($idJadwal, $idSiswa);
            $scores = $this->extractScoresForAttempt($idJadwal, $idSiswa, $nilai, $attempt);

            $dikoreksi = $nilai !== null ? (int) ($nilai['dikoreksi'] ?? 0) : 0;
            $gradingStatus = ($isPureObjective || $dikoreksi === 1) ? 'final' : 'pending_grading';

            $now = $this->nowString();
            $startedAt = ($durasi !== null && trim((string) ($durasi['mulai'] ?? '')) !== '')
                ? trim((string) $durasi['mulai'])
                : ($attempt['started_at'] ?? $now);
            $finishedAt = ($durasi !== null && trim((string) ($durasi['selesai'] ?? '')) !== '')
                ? trim((string) $durasi['selesai'])
                : ($attempt['finished_at'] ?? $now);

            $currentRev = (int) ($attempt['grading_revision'] ?? 0);
            $wasAlreadyFinal = (string) ($attempt['grading_status'] ?? '') === 'final';

            $shouldEnqueue = false;
            $newRev = $currentRev;

            if ($gradingStatus === 'final') {
                if (! $wasAlreadyFinal || $currentRev === 0 || $isRegrade) {
                    $newRev = $currentRev + 1;
                    $shouldEnqueue = true;
                }
            }

            $gradedAt = $gradingStatus === 'final' ? $now : ($attempt['graded_at'] ?? null);

            $this->execute(
                'UPDATE integration_cbt_attempts
                 SET attempt_status = ?,
                     grading_status = ?,
                     grading_revision = ?,
                     pg_nilai = ?,
                     kompleks_nilai = ?,
                     jodohkan_nilai = ?,
                     isian_nilai = ?,
                     essai_nilai = ?,
                     total_nilai = ?,
                     started_at = ?,
                     finished_at = ?,
                     graded_at = ?,
                     updated_at = ?
                 WHERE attempt_id = ?',
                [
                    'submitted',
                    $gradingStatus,
                    $newRev,
                    $scores['pg_nilai'],
                    $scores['kompleks_nilai'],
                    $scores['jodohkan_nilai'],
                    $scores['isian_nilai'],
                    $scores['essai_nilai'],
                    $scores['total_nilai'],
                    $startedAt,
                    $finishedAt,
                    $gradedAt,
                    $now,
                    (string) $attempt['attempt_id'],
                ]
            );

            $updated = $this->fetchOne(
                'SELECT * FROM integration_cbt_attempts WHERE attempt_id = ? LIMIT 1',
                [(string) $attempt['attempt_id']]
            ) ?? $attempt;

            $outboxId = null;
            if ($shouldEnqueue) {
                $link = $this->findStudentLinkBySiswaId($idSiswa);
                $participantCode = $link !== null ? (string) $link['participant_code'] : null;
                $payload = $this->buildResultPayload($updated, $participantCode);
                $outboxId = $this->enqueueOutbox((string) $updated['attempt_id'], $newRev, $payload);
            }

            return [
                'attempt' => $updated,
                'outbox_id' => $outboxId,
            ];
        });
    }

    /**
     * Build v1 result payload strictly excluding student answers.
     *
     * @param array<string, mixed> $attempt
     * @return array<string, mixed>
     */
    public function buildResultPayload(array $attempt, ?string $participantCode = null): array
    {
        if ($participantCode === null || $participantCode === '') {
            $siswa = $this->fetchOne('SELECT nisn FROM master_siswa WHERE id_siswa = ? LIMIT 1', [(int) $attempt['id_siswa']]);
            $participantCode = $siswa !== null ? trim((string) $siswa['nisn']) : '';
            if ($participantCode === '') {
                $studentLink = $this->findStudentLinkBySiswaId((int) $attempt['id_siswa']);
                $participantCode = $studentLink !== null ? trim((string) ($studentLink['participant_code'] ?? '')) : '';
            }
        }

        return [
            'attempt_id' => (string) $attempt['attempt_id'],
            'event_source' => (string) $attempt['event_source'],
            'workspace_event_id' => (string) $attempt['workspace_event_id'],
            'participant_type' => (string) $attempt['participant_type'],
            'workspace_participant_id' => (string) $attempt['workspace_participant_id'],
            'participant_code' => $participantCode,
            'id_jadwal' => (int) $attempt['id_jadwal'],
            'attempt_number' => (int) $attempt['attempt_number'],
            'attempt_status' => (string) $attempt['attempt_status'],
            'grading_status' => (string) $attempt['grading_status'],
            'grading_revision' => (int) $attempt['grading_revision'],
            'scores' => [
                'pg' => round((float) $attempt['pg_nilai'], 2),
                'kompleks' => round((float) $attempt['kompleks_nilai'], 2),
                'jodohkan' => round((float) $attempt['jodohkan_nilai'], 2),
                'isian' => round((float) $attempt['isian_nilai'], 2),
                'esai' => round((float) $attempt['essai_nilai'], 2),
                'total' => round((float) $attempt['total_nilai'], 2),
            ],
            'started_at' => $this->toIso8601Jakarta($attempt['started_at'] ?? null),
            'finished_at' => $this->toIso8601Jakarta($attempt['finished_at'] ?? null),
            'graded_at' => $this->toIso8601Jakarta($attempt['graded_at'] ?? null),
        ];
    }

    private function toIso8601Jakarta(?string $dt): ?string
    {
        if ($dt === null || trim($dt) === '') {
            return null;
        }

        try {
            $tz = new DateTimeZone('Asia/Jakarta');

            return (new DateTimeImmutable($dt, $tz))->format(DateTimeInterface::ATOM);
        } catch (Throwable) {
            return $dt;
        }
    }

    /**
     * @param array<string, mixed> $payload
     */
    public function enqueueOutbox(string $attemptId, int $gradingRevision, array $payload): int
    {
        $existing = $this->fetchOne(
            'SELECT id FROM integration_result_outbox WHERE attempt_id = ? AND grading_revision = ? LIMIT 1',
            [$attemptId, $gradingRevision]
        );
        $now = $this->nowString();
        $json = (string) json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        if ($existing !== null) {
            $this->execute(
                'UPDATE integration_result_outbox SET payload_json = ?, status = ?, next_retry_at = ?, updated_at = ? WHERE id = ?',
                [$json, 'pending', $now, $now, (int) $existing['id']]
            );

            return (int) $existing['id'];
        }

        return $this->insertRow('integration_result_outbox', [
            'attempt_id' => $attemptId,
            'grading_revision' => $gradingRevision,
            'payload_json' => $json,
            'status' => 'pending',
            'attempts' => 0,
            'next_retry_at' => $now,
            'last_error' => null,
            'sent_at' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getDueOutbox(int $limit = 50, ?string $attemptId = null, bool $force = false): array
    {
        $limit = max(1, min(500, $limit));
        $now = $this->nowString();

        if ($attemptId !== null && trim($attemptId) !== '') {
            if ($force) {
                return $this->fetchAll(
                    "SELECT * FROM integration_result_outbox WHERE attempt_id = ? AND status IN ('pending', 'failed') ORDER BY id ASC LIMIT {$limit}",
                    [trim($attemptId)]
                );
            }

            return $this->fetchAll(
                "SELECT * FROM integration_result_outbox WHERE attempt_id = ? AND status IN ('pending', 'failed') AND (next_retry_at IS NULL OR next_retry_at <= ?) ORDER BY id ASC LIMIT {$limit}",
                [trim($attemptId), $now]
            );
        }

        if ($force) {
            return $this->fetchAll(
                "SELECT * FROM integration_result_outbox WHERE status IN ('pending', 'failed') ORDER BY id ASC LIMIT {$limit}"
            );
        }

        return $this->fetchAll(
            "SELECT * FROM integration_result_outbox WHERE status IN ('pending', 'failed') AND (next_retry_at IS NULL OR next_retry_at <= ?) ORDER BY id ASC LIMIT {$limit}",
            [$now]
        );
    }

    /**
     * @return array{pending:int, failed:int, permanent_failed:int, sent:int}
     */
    public function getOutboxStats(): array
    {
        $rows = $this->fetchAll('SELECT status, COUNT(*) AS cnt FROM integration_result_outbox GROUP BY status');
        $stats = ['pending' => 0, 'failed' => 0, 'permanent_failed' => 0, 'sent' => 0];
        foreach ($rows as $row) {
            $st = (string) ($row['status'] ?? '');
            if (array_key_exists($st, $stats)) {
                $stats[$st] = (int) $row['cnt'];
            }
        }

        return $stats;
    }

    public function markOutboxSent(int $outboxId): void
    {
        $now = $this->nowString();
        $this->execute(
            "UPDATE integration_result_outbox SET status = 'sent', attempts = attempts + 1, sent_at = ?, last_error = NULL, updated_at = ? WHERE id = ?",
            [$now, $now, $outboxId]
        );
    }

    public function markOutboxFailed(int $outboxId, string $errorMessage, int $currentAttempts, bool $permanent = false): void
    {
        $nextAttempt = $currentAttempts + 1;
        $tz = new DateTimeZone('Asia/Jakarta');
        $nowObj = new DateTimeImmutable('now', $tz);
        $now = $nowObj->format('Y-m-d H:i:s');

        if ($permanent) {
            $this->execute(
                "UPDATE integration_result_outbox SET status = 'permanent_failed', attempts = ?, next_retry_at = NULL, last_error = ?, updated_at = ? WHERE id = ?",
                [$nextAttempt, substr($errorMessage, 0, 2000), $now, $outboxId]
            );

            return;
        }

        $backoffSchedule = [60, 300, 900, 3600];
        $delaySeconds = $backoffSchedule[min($nextAttempt - 1, count($backoffSchedule) - 1)];
        $nextRetryAt = $nowObj->modify("+{$delaySeconds} seconds")->format('Y-m-d H:i:s');

        $this->execute(
            "UPDATE integration_result_outbox SET status = 'failed', attempts = ?, next_retry_at = ?, last_error = ?, updated_at = ? WHERE id = ?",
            [$nextAttempt, $nextRetryAt, substr($errorMessage, 0, 2000), $now, $outboxId]
        );
    }

    public function consumeNonce(string $integrationKey, string $nonce, int $ttlSeconds = 300): bool
    {
        $integrationKey = trim($integrationKey);
        $nonce = trim($nonce);
        if ($integrationKey === '' || $nonce === '') {
            return false;
        }

        $createdAt = $this->utcNowString(0);
        $expiresAt = $this->utcNowString(max(1, $ttlSeconds));

        $ciDb = $this->getCiDb();
        $prevCiDebug = null;
        if ($ciDb !== null && property_exists($ciDb, 'db_debug')) {
            $prevCiDebug = $ciDb->db_debug;
            $ciDb->db_debug = false;
        }

        try {
            $this->insertRow('integration_nonces', [
                'integration_key' => $integrationKey,
                'nonce' => $nonce,
                'expires_at' => $expiresAt,
                'created_at' => $createdAt,
            ]);

            if ($ciDb !== null && method_exists($ciDb, 'error')) {
                $err = $ciDb->error();
                if (! empty($err['code'])) {
                    return false;
                }
            }

            return true;
        } catch (Throwable) {
            return false;
        } finally {
            if ($prevCiDebug !== null && $ciDb !== null) {
                $ciDb->db_debug = $prevCiDebug;
            }
        }
    }

    public function purgeExpiredNonces(): int
    {
        $nowUtc = $this->utcNowString(0);

        return $this->execute('DELETE FROM integration_nonces WHERE expires_at < ?', [$nowUtc]);
    }
}
