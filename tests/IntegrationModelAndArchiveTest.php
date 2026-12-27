<?php

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

(static function (): void {
    $pdo = garuda_test_create_sqlite_db();
    $model = new Integration_model($pdo);

    // 1. Verify SQL migration file & script contain additive master_siswa.nisn + LPAD + integration_* tables
    $rootDir = dirname(__DIR__);
    $sqlMigration = (string) file_get_contents($rootDir . '/database/migrations/2026_12_21_000001_cbt_integration_additive.sql');
    garuda_test_assert(str_contains($sqlMigration, 'MODIFY COLUMN `nisn` VARCHAR(32)'), 'SQL migration must alter nisn to VARCHAR(32) in place');
    garuda_test_assert(str_contains($sqlMigration, 'LPAD(m.nisn, 10, \'0\')'), 'SQL migration must restore leading zeros via LPAD');
    garuda_test_assert(! preg_match('/\bDROP\s+(TABLE|COLUMN)\b/i', $sqlMigration), 'SQL migration must never contain DROP TABLE or DROP COLUMN');

    // 2. Verify hooks.php uses multi-hook [] syntax and guards Db_log on Integration_api / Sso
    $hooksFile = (string) file_get_contents($rootDir . '/application/config/hooks.php');
    garuda_test_assert(str_contains($hooksFile, "\$hook['pre_controller'][]"), 'hooks.php must register pre_controller[]');
    garuda_test_assert(str_contains($hooksFile, "\$hook['post_controller_constructor'][]"), 'hooks.php must register post_controller_constructor[]');
    garuda_test_assert(str_contains($hooksFile, "\$hook['post_controller'][]"), 'hooks.php must register post_controller[]');
    garuda_test_assert(str_contains($hooksFile, 'log_queries_guarded'), 'hooks.php must wrap Db_log with log_queries_guarded');

    // 3. Test 10-digit NISN >= 43... & leading-zero preservation + prefixed non-student code isolation
    $syncPayload = [
        'event_source' => 'exam_schedule',
        'workspace_event_id' => '42',
        'audience_type' => 'internal_student',
        'exam_type' => 'ASAS',
        'academic_year' => '2026/2027',
        'semester' => 'ganjil',
        'event' => [
            'title' => 'ASAS Ganjil - Matematika',
            'subject_name' => 'Matematika',
            'subject_code' => 'MTK',
            'exam_date' => '2026-12-10',
            'starts_at' => '07:30:00',
            'ends_at' => '09:00:00',
            'duration_minutes' => 90,
            'require_token' => true,
        ],
        'teachers' => [
            [
                'workspace_user_id' => 15,
                'nip_nik' => '198501012010011001',
                'name' => 'Budi Guru, S.Pd',
            ],
        ],
        'participants' => [
            [
                'participant_type' => 'student',
                'workspace_participant_id' => '101',
                'participant_code' => '0091234567',
                'nis' => '24001',
                'name' => 'Adiba Leading Zero',
                'group_label' => '7 AGAMA',
                'grade' => 7,
            ],
            [
                'participant_type' => 'student',
                'workspace_participant_id' => '102',
                'participant_code' => '4399887766',
                'nis' => '24002',
                'name' => 'Zaki High Nisn',
                'group_label' => '7 AGAMA',
                'grade' => 7,
            ],
        ],
    ];

    $syncResult = $model->syncEvent($syncPayload);
    garuda_test_assert(($syncResult['status'] ?? '') === 'ok', 'syncEvent must succeed');
    $idJadwal = (int) $syncResult['id_jadwal'];
    $idBank = (int) $syncResult['id_bank'];

    $siswa1 = $model->fetchOne('SELECT id_siswa, nisn, username FROM master_siswa WHERE nisn = ?', ['0091234567']);
    $siswa2 = $model->fetchOne('SELECT id_siswa, nisn, username FROM master_siswa WHERE nisn = ?', ['4399887766']);
    garuda_test_assert($siswa1 !== null && $siswa1['nisn'] === '0091234567', 'Leading-zero NISN 0091234567 must be preserved exactly');
    garuda_test_assert($siswa2 !== null && $siswa2['nisn'] === '4399887766', 'NISN >= 4300000000 must be stored without 32-bit overflow');

    // Verify prefixed non-student code can be stored in master_siswa.nisn without colliding with 10-digit NISN
    $model->insertRow('master_siswa', [
        'nisn' => 'EXT-PPDB27-0001',
        'nis' => 'EXT-0001',
        'nama' => 'Calon PPDB',
        'username' => 'EXT-PPDB27-0001',
        'password' => password_hash('unused', PASSWORD_BCRYPT),
        'kelas_awal' => 7,
        'nik' => '',
        'warga_negara' => 'Indonesia',
        'uid' => $model->generateUuidV4(),
    ]);
    $extSiswa = $model->fetchOne('SELECT nisn FROM master_siswa WHERE nisn = ?', ['EXT-PPDB27-0001']);
    garuda_test_assert($extSiswa !== null && $extSiswa['nisn'] === 'EXT-PPDB27-0001', 'Prefixed non-student identifier must be stored cleanly without collision');

    $idSiswa1 = (int) $siswa1['id_siswa'];

    // 4. Test pre_controller archival before Siswa/ulangiUjian and multiple retakes without overwriting history
    $attempt1 = $model->getOrCreateActiveAttempt($idJadwal, $idSiswa1);
    garuda_test_assert((int) $attempt1['attempt_number'] === 1 && (int) $attempt1['is_active'] === 1, 'First attempt must be attempt_number=1, is_active=1');
    garuda_test_assert(
        preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', (string) $attempt1['attempt_id']) === 1,
        'attempt_id must be valid UUIDv4'
    );

    // Simulate student finishing attempt 1 with objective answers (cbt_nilai absent -> fallback computation)
    $model->execute('UPDATE cbt_bank_soal SET tampil_pg = 2, bobot_pg = 100, tampil_esai = 0, tampil_isian = 0 WHERE id_bank = ?', [$idBank]);
    $model->insertRow('cbt_durasi_siswa', [
        'id_siswa' => $idSiswa1,
        'id_jadwal' => $idJadwal,
        'status' => 2,
        'mulai' => '2026-12-10 07:31:00',
        'selesai' => '2026-12-10 08:15:00',
    ]);
    $model->insertRow('cbt_soal_siswa', [
        'id_soal_siswa' => $idSiswa1 . '0' . $idJadwal . '1',
        'id_bank' => $idBank,
        'id_jadwal' => $idJadwal,
        'id_soal' => 1,
        'id_siswa' => $idSiswa1,
        'jenis_soal' => 1,
        'jawaban_siswa' => 'A',
        'jawaban_benar' => 'A',
    ]);
    $model->insertRow('cbt_soal_siswa', [
        'id_soal_siswa' => $idSiswa1 . '0' . $idJadwal . '2',
        'id_bank' => $idBank,
        'id_jadwal' => $idJadwal,
        'id_soal' => 2,
        'id_siswa' => $idSiswa1,
        'jenis_soal' => 1,
        'jawaban_siswa' => 'B',
        'jawaban_benar' => 'C',
    ]);

    $finalized1 = $model->finalizeOrUpdateAttempt($idJadwal, $idSiswa1, false);
    garuda_test_assert($finalized1 !== null, 'Objective exam completion must finalize attempt');
    garuda_test_assert($finalized1['attempt']['grading_status'] === 'final', 'Pure objective exam must auto-finalize');
    garuda_test_assert((float) $finalized1['attempt']['pg_nilai'] === 50.0, 'Objective fallback score must compute 1/2 * 100 = 50.00');
    garuda_test_assert($finalized1['outbox_id'] !== null, 'Finalized objective attempt must enqueue outbox');

    // Trigger pre_controller archival for Siswa/ulangiUjian (retake #1 -> attempt #1 archived)
    $_POST = ['id_jadwal' => $idJadwal, 'id_siswa' => $idSiswa1];
    $hooks = (new Integration_hooks())
        ->setTestMode(true)
        ->setTestContext($pdo, ['class' => 'siswa', 'method' => 'ulangiujian', 'segments' => []]);
    garuda_test_assert($hooks->pre_controller() === true, 'pre_controller on ulangiUjian must proceed after archiving');

    $archived1 = $model->fetchOne('SELECT * FROM integration_cbt_attempts WHERE attempt_id = ?', [(string) $attempt1['attempt_id']]);
    garuda_test_assert($archived1 !== null && (int) $archived1['is_active'] === 0 && $archived1['attempt_status'] === 'reset_archived', 'Attempt 1 must be archived as reset_archived and is_active=0');
    garuda_test_assert((float) $archived1['total_nilai'] === 50.0, 'Attempt 1 archived score must be preserved');

    // Simulate Siswa/ulangiUjian deleting cbt_durasi_siswa and cbt_soal_siswa, then student retakes (attempt #2)
    $model->execute('DELETE FROM cbt_durasi_siswa WHERE id_jadwal = ? AND id_siswa = ?', [$idJadwal, $idSiswa1]);
    $model->execute('DELETE FROM cbt_soal_siswa WHERE id_jadwal = ? AND id_siswa = ?', [$idJadwal, $idSiswa1]);

    $attempt2 = $model->getOrCreateActiveAttempt($idJadwal, $idSiswa1);
    garuda_test_assert((int) $attempt2['attempt_number'] === 2 && (int) $attempt2['is_active'] === 1, 'Retake must allocate attempt_number=2');
    garuda_test_assert($attempt2['attempt_id'] !== $attempt1['attempt_id'], 'Retake must receive a distinct UUIDv4 attempt_id');

    $model->insertRow('cbt_durasi_siswa', [
        'id_siswa' => $idSiswa1,
        'id_jadwal' => $idJadwal,
        'status' => 2,
        'mulai' => '2026-12-10 08:20:00',
        'selesai' => '2026-12-10 08:50:00',
    ]);
    $model->insertRow('cbt_nilai', [
        'id_siswa' => $idSiswa1,
        'id_jadwal' => $idJadwal,
        'pg_benar' => 2,
        'pg_nilai' => '100',
        'dikoreksi' => 1,
    ]);
    $finalized2 = $model->finalizeOrUpdateAttempt($idJadwal, $idSiswa1, false);
    garuda_test_assert($finalized2 !== null && (float) $finalized2['attempt']['total_nilai'] === 100.0, 'Attempt 2 must finalize with score 100');

    // 5. Trigger pre_controller archival for Siswa/applyAction (aksi.ulang & aksi.hapus) -> attempt #2 archived, attempt #3 created
    $_POST = [
        'jadwal' => (string) $idJadwal,
        'aksi' => json_encode([
            'reset' => [],
            'force' => [],
            'log' => [],
            'ulang' => [(string) $idSiswa1],
            'hapus' => [$idSiswa1 . '0' . $idJadwal],
        ]),
    ];
    $hooks->setTestContext($pdo, ['class' => 'siswa', 'method' => 'applyaction', 'segments' => []]);
    garuda_test_assert($hooks->pre_controller() === true, 'pre_controller on applyAction must proceed after archiving');

    $archived2 = $model->fetchOne('SELECT * FROM integration_cbt_attempts WHERE attempt_id = ?', [(string) $attempt2['attempt_id']]);
    garuda_test_assert($archived2 !== null && (int) $archived2['is_active'] === 0 && $archived2['attempt_status'] === 'reset_archived', 'Attempt 2 must be archived via applyAction');
    garuda_test_assert((float) $archived2['total_nilai'] === 100.0, 'Attempt 2 archived score must remain 100');

    $attempt3 = $model->getOrCreateActiveAttempt($idJadwal, $idSiswa1);
    garuda_test_assert((int) $attempt3['attempt_number'] === 3 && (int) $attempt3['is_active'] === 1, 'Third attempt must allocate attempt_number=3');

    $allAttempts = $model->fetchAll(
        'SELECT attempt_id, attempt_number, attempt_status, total_nilai FROM integration_cbt_attempts WHERE id_jadwal = ? AND id_siswa = ? ORDER BY attempt_number ASC',
        [$idJadwal, $idSiswa1]
    );
    garuda_test_assert(count($allAttempts) === 3, 'All 3 distinct attempts must coexist without overwriting history');

    // 6. Test pre_controller local auth blocking for non-admin vs emergency admin login
    $model->insertRow('users', [
        'username' => 'admin_darurat',
        'password' => password_hash('secret', PASSWORD_BCRYPT),
        'active' => 1,
        'forgotten_password_selector' => 'adminsel123',
    ]);
    $adminUser = $model->fetchOne('SELECT id FROM users WHERE username = ?', ['admin_darurat']);
    $model->insertRow('users_groups', ['user_id' => (int) $adminUser['id'], 'group_id' => 1]);

    // Non-admin student local login -> 403
    $_POST = ['identity' => '0091234567'];
    $hooks->setTestContext($pdo, ['class' => 'auth', 'method' => 'cek_login', 'segments' => []]);
    $allowedStudentLogin = $hooks->pre_controller();
    $resp = $hooks->getLastResponse();
    garuda_test_assert($allowedStudentLogin === false && $resp !== null && $resp['status'] === 403, 'Non-admin local login must be blocked with 403');

    // Unknown user local login -> 403
    $_POST = ['identity' => 'nobody_unknown'];
    garuda_test_assert($hooks->pre_controller() === false, 'Unknown user local login must be blocked with 403');

    // Emergency admin local login -> allowed
    $_POST = ['identity' => 'admin_darurat'];
    garuda_test_assert($hooks->pre_controller() === true, 'Active admin emergency local login must be allowed');

    // Non-admin reset_password -> 403, Admin selector -> allowed
    $_POST = [];
    $_GET = [];
    $hooks->setTestContext($pdo, ['class' => 'auth', 'method' => 'reset_password', 'segments' => [3 => 'unknownsel.code']]);
    garuda_test_assert($hooks->pre_controller() === false, 'Non-admin reset_password must be blocked with 403');

    $hooks->setTestContext($pdo, ['class' => 'auth', 'method' => 'reset_password', 'segments' => [3 => 'adminsel123.code']]);
    garuda_test_assert($hooks->pre_controller() === true, 'Admin reset_password must be allowed');

    // 7. Test nonce replay & cleanup + outbox retry backoff
    garuda_test_assert($model->consumeNonce('key-1', 'nonce-abc', 300) === true, 'First nonce consume must succeed');
    garuda_test_assert($model->consumeNonce('key-1', 'nonce-abc', 300) === false, 'Duplicate nonce consume must fail');

    $outboxRow = $model->fetchOne('SELECT * FROM integration_result_outbox ORDER BY id ASC LIMIT 1');
    garuda_test_assert($outboxRow !== null, 'Outbox row must exist');
    $model->markOutboxFailed((int) $outboxRow['id'], 'Connection timed out', 0);
    $failedRow = $model->fetchOne('SELECT * FROM integration_result_outbox WHERE id = ?', [(int) $outboxRow['id']]);
    garuda_test_assert($failedRow !== null && $failedRow['status'] === 'failed' && (int) $failedRow['attempts'] === 1, 'Outbox failure must increment attempts and set next_retry_at');
    $model->markOutboxSent((int) $outboxRow['id']);
    $sentRow = $model->fetchOne('SELECT * FROM integration_result_outbox WHERE id = ?', [(int) $outboxRow['id']]);
    garuda_test_assert($sentRow !== null && $sentRow['status'] === 'sent' && $sentRow['sent_at'] !== null, 'Outbox sent status must be recorded');

    // 8. Regression test: CI_Model-style __get('db') without __isset()
    $spyCiDb = new class {
        public bool $db_debug = true;
        public int $beginCount = 0;
        public int $commitCount = 0;
        public int $rollbackCount = 0;
        public int $errorCalls = 0;
        /** @var array<int, bool> */
        public array $debugDuringQuery = [];
        /** @var array{code:int, message:string} */
        public array $nextError = ['code' => 0, 'message' => ''];

        public function query(string $sql, array $params = [])
        {
            $this->debugDuringQuery[] = $this->db_debug;

            return new GarudaTestCiResult([]);
        }

        public function insert_id(): int
        {
            return 1;
        }

        public function affected_rows(): int
        {
            return 1;
        }

        public function trans_begin(): void
        {
            $this->beginCount++;
        }

        public function trans_commit(): void
        {
            $this->commitCount++;
        }

        public function trans_rollback(): void
        {
            $this->rollbackCount++;
        }

        /** @return array{code:int, message:string} */
        public function error(): array
        {
            $this->errorCalls++;

            return $this->nextError;
        }
    };

    $ciModel = new class ($spyCiDb) extends Integration_model {
        private object $backingDb;

        public function __construct(object $backingDb)
        {
            parent::__construct(null);
            $this->backingDb = $backingDb;
        }

        public function __get($key)
        {
            if ($key === 'db') {
                return $this->backingDb;
            }

            return null;
        }
    };

    garuda_test_assert(! isset($ciModel->db), 'CI_Model mock must return false for isset($model->db) just like CI3');

    $ciModel->transaction(static function () use ($ciModel): void {
        $ciModel->execute('SELECT 1');
    });
    garuda_test_assert($spyCiDb->beginCount === 1 && $spyCiDb->commitCount === 1 && $spyCiDb->rollbackCount === 0, 'transaction() must call trans_begin() and trans_commit() via __get("db")');

    $rolledBack = false;
    try {
        $ciModel->transaction(static function (): void {
            throw new RuntimeException('force rollback');
        });
    } catch (RuntimeException) {
        $rolledBack = true;
    }
    garuda_test_assert($rolledBack && $spyCiDb->beginCount === 2 && $spyCiDb->rollbackCount === 1, 'transaction() must call trans_rollback() on exception via __get("db")');

    garuda_test_assert($ciModel->consumeNonce('ci-key', 'ci-nonce-1', 300) === true, 'consumeNonce() must succeed when CI DB error code is 0');
    garuda_test_assert($spyCiDb->errorCalls === 1, 'consumeNonce() must invoke $ciDb->error()');
    garuda_test_assert($spyCiDb->db_debug === true, 'consumeNonce() must restore db_debug = true');
    garuda_test_assert(end($spyCiDb->debugDuringQuery) === false, 'consumeNonce() must temporarily set db_debug = false during insert');

    $spyCiDb->nextError = ['code' => 1062, 'message' => 'Duplicate entry'];
    garuda_test_assert($ciModel->consumeNonce('ci-key', 'ci-nonce-1', 300) === false, 'consumeNonce() must return false when $ciDb->error() reports non-zero code');
    garuda_test_assert($spyCiDb->errorCalls === 2 && $spyCiDb->db_debug === true, 'consumeNonce() must restore db_debug = true even on DB error');

    // 9. Stage-1 regression: manual student linking via garuda_entity_id / GARUDA-{id}
    $legacySiswaId = $model->insertRow('master_siswa', [
        'nisn' => '1122334455',
        'nis' => 'LGC-01',
        'nama' => 'Siswa Legacy Manual',
        'username' => 'legacy_user_01',
        'password' => password_hash('unused', PASSWORD_BCRYPT),
        'kelas_awal' => 8,
        'nik' => '',
        'warga_negara' => 'Indonesia',
        'uid' => $model->generateUuidV4(),
    ]);
    $manualKelasId = $model->resolveOrCreateKelas(1, 1, '8A', 8);

    // Link via GARUDA-{id} without 10-digit NISN: preserves existing nisn & username
    $manualLinkRes = $model->upsertStudent([
        'participant_type' => 'student',
        'workspace_participant_id' => '501',
        'participant_code' => 'GARUDA-' . $legacySiswaId,
        'name' => 'Siswa Legacy Updated',
        'group_label' => '8A',
        'grade' => 8,
    ], 1, 1, $manualKelasId);
    garuda_test_assert($manualLinkRes['id_siswa'] === $legacySiswaId, 'Manual GARUDA-{id} link must target existing master_siswa.id_siswa');
    $manualSiswaRow = $model->fetchOne('SELECT nisn, username, nama FROM master_siswa WHERE id_siswa = ?', [$legacySiswaId]);
    garuda_test_assert(
        $manualSiswaRow !== null
        && $manualSiswaRow['nisn'] === '1122334455'
        && $manualSiswaRow['username'] === 'legacy_user_01'
        && $manualSiswaRow['nama'] === 'Siswa Legacy Updated',
        'Manual GARUDA-{id} link must preserve existing master_siswa.nisn and username'
    );
    $manualStudentLink = $model->findStudentLinkByParticipant('student', '501');
    garuda_test_assert(
        $manualStudentLink !== null
        && (int) $manualStudentLink['id_siswa'] === $legacySiswaId
        && $manualStudentLink['participant_code'] === 'GARUDA-' . $legacySiswaId,
        'integration_student_links must store GARUDA-{id} code for manual link'
    );

    // Explicit garuda_entity_id with missing row -> manual_link_not_found
    $missingManualCode = '';
    try {
        $model->upsertStudent([
            'participant_type' => 'student',
            'workspace_participant_id' => '502',
            'participant_code' => 'GARUDA-999999',
            'garuda_entity_id' => 999999,
            'name' => 'Tidak Ada',
            'group_label' => '8A',
            'grade' => 8,
        ], 1, 1, $manualKelasId);
    } catch (IntegrationValidationException $e) {
        $missingManualCode = $e->getErrorCode();
    }
    garuda_test_assert($missingManualCode === 'manual_link_not_found', 'Missing garuda_entity_id must throw manual_link_not_found');

    // Conflicting garuda_entity_id already linked to workspace participant 501 -> nisn_conflict
    $conflictManualCode = '';
    try {
        $model->upsertStudent([
            'participant_type' => 'student',
            'workspace_participant_id' => '503',
            'participant_code' => 'GARUDA-' . $legacySiswaId,
            'garuda_entity_id' => $legacySiswaId,
            'name' => 'Tabrakan Manual',
            'group_label' => '8A',
            'grade' => 8,
        ], 1, 1, $manualKelasId);
    } catch (IntegrationValidationException $e) {
        $conflictManualCode = $e->getErrorCode();
    }
    garuda_test_assert($conflictManualCode === 'nisn_conflict', 'Already-linked garuda_entity_id must throw nisn_conflict');

    // 10. Stage-1 regression: archiveActiveAttempt() enqueues reset_archived ONLY for submitted/synced attempts
    $submittedResetAttempt = $model->getOrCreateActiveAttempt($idJadwal, $idSiswa1);
    $model->execute(
        "UPDATE integration_cbt_attempts SET attempt_status = 'submitted', grading_revision = 1, total_nilai = 75 WHERE attempt_id = ?",
        [(string) $submittedResetAttempt['attempt_id']]
    );
    $archivedSubmitted = $model->archiveActiveAttempt($idJadwal, $idSiswa1);
    garuda_test_assert(
        $archivedSubmitted !== null
        && $archivedSubmitted['attempt_status'] === 'reset_archived'
        && (int) $archivedSubmitted['grading_revision'] === 2,
        'Archiving a submitted synced attempt must bump grading_revision to 2'
    );
    $resetOutboxRow = $model->fetchOne(
        'SELECT * FROM integration_result_outbox WHERE attempt_id = ? AND grading_revision = 2',
        [(string) $submittedResetAttempt['attempt_id']]
    );
    $resetOutboxPayload = $resetOutboxRow !== null ? json_decode((string) $resetOutboxRow['payload_json'], true) : null;
    garuda_test_assert(
        is_array($resetOutboxPayload) && ($resetOutboxPayload['attempt_status'] ?? '') === 'reset_archived',
        'Archiving a submitted synced attempt must enqueue reset_archived payload to outbox'
    );

    // Unsubmitted in_progress attempt with grading_revision=0 must NOT enqueue outbox on reset
    $inProgressAttempt = $model->getOrCreateActiveAttempt($idJadwal, $idSiswa1);
    $archivedInProgress = $model->archiveActiveAttempt($idJadwal, $idSiswa1);
    garuda_test_assert(
        $archivedInProgress !== null && $archivedInProgress['attempt_status'] === 'reset_archived' && (int) $archivedInProgress['grading_revision'] === 0,
        'Archiving an in_progress attempt must keep grading_revision=0'
    );
    $noOutboxForInProgress = $model->fetchOne(
        'SELECT id FROM integration_result_outbox WHERE attempt_id = ?',
        [(string) $inProgressAttempt['attempt_id']]
    );
    garuda_test_assert($noOutboxForInProgress === null, 'Archiving an unsubmitted attempt must NOT enqueue outbox');

    // 11. Stage-1 regression: pre_controller() fails closed with HTTP 503 when DB is unavailable on local auth routes
    $failClosedHooks = (new Integration_hooks())
        ->setTestMode(true)
        ->setTestContext(null, ['class' => 'auth', 'method' => 'cek_login', 'segments' => [], 'simulate_db_failure' => true]);
    garuda_test_assert(
        $failClosedHooks->pre_controller() === false && ($failClosedHooks->getLastResponse()['status'] ?? 0) === 503,
        'pre_controller must fail closed with 503 on auth/cek_login when DB is unreachable'
    );
    $failClosedHooks->setTestContext(null, ['class' => 'auth', 'method' => 'forgot_password', 'segments' => [], 'simulate_db_failure' => true]);
    garuda_test_assert(
        $failClosedHooks->pre_controller() === false && ($failClosedHooks->getLastResponse()['status'] ?? 0) === 503,
        'pre_controller must fail closed with 503 on auth/forgot_password when DB is unreachable'
    );

    echo "[PASS] IntegrationModelAndArchiveTest\n";
})();
