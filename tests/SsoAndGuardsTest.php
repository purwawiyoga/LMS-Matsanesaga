<?php

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once APPPATH . 'controllers' . DIRECTORY_SEPARATOR . 'Sso.php';

(static function (): void {
    $pdo = garuda_test_create_sqlite_db();
    $model = new Integration_model($pdo);

    $integrationKey = 'garudacbt-sso-test';
    $secret = 'super-secret-sso-key-for-garuda-tests';

    $config = [
        'workspace_url' => 'https://workspace.example.test',
        'integration_key' => $integrationKey,
        'hmac_secret' => $secret,
        'hmac_secrets' => [$integrationKey => $secret],
        'enabled_event_sources' => ['exam_schedule'],
        'enabled_audience_types' => ['internal_student'],
        'enabled_participant_types' => ['student'],
    ];

    // Seed two synced events: Event 42 (Teacher A + Student 101) and Event 43 (Teacher B + Student 102)
    $syncA = $model->syncEvent([
        'event_source' => 'exam_schedule',
        'workspace_event_id' => '42',
        'audience_type' => 'internal_student',
        'exam_type' => 'ASAS',
        'academic_year' => '2026/2027',
        'semester' => 'ganjil',
        'event' => [
            'title' => 'ASAS Matematika',
            'subject_name' => 'Matematika',
            'subject_code' => 'MTK',
            'exam_date' => '2026-12-10',
            'starts_at' => '07:30:00',
            'ends_at' => '09:00:00',
            'duration_minutes' => 90,
            'require_token' => true,
        ],
        'teachers' => [
            ['workspace_user_id' => 15, 'nip_nik' => '198501012010011001', 'name' => 'Guru Matematika'],
        ],
        'participants' => [
            [
                'participant_type' => 'student',
                'workspace_participant_id' => '101',
                'participant_code' => '0091234567',
                'nis' => '24001',
                'name' => 'Adiba Khansa',
                'group_label' => '7 AGAMA',
                'grade' => 7,
            ],
        ],
    ]);

    $syncB = $model->syncEvent([
        'event_source' => 'exam_schedule',
        'workspace_event_id' => '43',
        'audience_type' => 'internal_student',
        'exam_type' => 'ASAS',
        'academic_year' => '2026/2027',
        'semester' => 'ganjil',
        'event' => [
            'title' => 'ASAS IPA',
            'subject_name' => 'IPA',
            'subject_code' => 'IPA',
            'exam_date' => '2026-12-10',
            'starts_at' => '09:30:00',
            'ends_at' => '11:00:00',
            'duration_minutes' => 90,
            'require_token' => true,
        ],
        'teachers' => [
            ['workspace_user_id' => 16, 'nip_nik' => '198602022011011002', 'name' => 'Guru IPA'],
        ],
        'participants' => [
            [
                'participant_type' => 'student',
                'workspace_participant_id' => '102',
                'participant_code' => '4399887766',
                'nis' => '24002',
                'name' => 'Zaki Pratama',
                'group_label' => '7B',
                'grade' => 7,
            ],
        ],
    ]);

    $idJadwalA = (int) $syncA['id_jadwal'];
    $idBankA = (int) $syncA['id_bank'];
    $idJadwalB = (int) $syncB['id_jadwal'];
    $idBankB = (int) $syncB['id_bank'];

    // Verify cbt_jadwal.token = 1 (6-digit token mandatory)
    $jadwalARow = $model->fetchOne('SELECT token FROM cbt_jadwal WHERE id_jadwal = ?', [$idJadwalA]);
    garuda_test_assert($jadwalARow !== null && (int) $jadwalARow['token'] === 1, 'Synced cbt_jadwal must enforce token = 1');

    // Helper for ion_auth_model stub
    $makeIonAuthModelStub = static function () use ($pdo): object {
        return new class($pdo) {
            private PDO $pdo;
            public ?int $lastLoginUserId = null;
            public ?object $lastSessionUser = null;
            public ?GarudaTestSession $session = null;

            public function __construct(PDO $pdo)
            {
                $this->pdo = $pdo;
            }

            public function set_session(object $user): bool
            {
                $this->lastSessionUser = $user;
                if ($this->session !== null) {
                    $this->session->set_userdata([
                        'identity' => $user->username,
                        'username' => $user->username,
                        'email' => $user->email,
                        'user_id' => $user->id,
                        'old_last_login' => $user->last_login,
                        'last_check' => time(),
                    ]);
                }

                return true;
            }

            public function update_last_login($id): bool
            {
                $this->lastLoginUserId = (int) $id;
                $stmt = $this->pdo->prepare('UPDATE users SET last_login = ? WHERE id = ?');
                $stmt->execute([time(), (int) $id]);

                return true;
            }
        };
    };

    $insideWindowTs = (new DateTimeImmutable('2026-12-10 08:00:00', new DateTimeZone('Asia/Jakarta')))->getTimestamp();
    $outsideWindowTs = (new DateTimeImmutable('2026-12-10 06:00:00', new DateTimeZone('Asia/Jakarta')))->getTimestamp();

    // ------------------------------------------------------------------
    // 1. Sso::launch happy path for student -> siswa/konfirmasi/{id_jadwal}
    // ------------------------------------------------------------------
    $_GET = ['ticket' => str_repeat('a', 64)];
    $studentSession = new GarudaTestSession();
    $ionStub = $makeIonAuthModelStub();
    $ionStub->session = $studentSession;

    $client = new Integration_client([
        'config' => $config,
        'http_transport' => static function (string $method, string $url, array $headers, string $body): array {
            garuda_test_assert($method === 'POST', 'consumeSsoTicket must use POST');
            garuda_test_assert(str_ends_with($url, '/api/v1/cbt/sso/consume'), 'consumeSsoTicket must call /api/v1/cbt/sso/consume');
            garuda_test_assert(isset($headers['X-Integration-Signature']) && $headers['X-Integration-Signature'] !== '', 'HMAC signature header must be present');

            return [
                'status' => 200,
                'body' => json_encode([
                    'status' => 'ok',
                    'role' => 'student',
                    'event_source' => 'exam_schedule',
                    'workspace_event_id' => '42',
                    'audience_type' => 'internal_student',
                    'exam_type' => 'ASAS',
                    'participant_type' => 'student',
                    'workspace_participant_id' => '101',
                    'participant_code' => '0091234567',
                    'teacher_identifier' => null,
                    'name' => 'Adiba Khansa',
                    'group_label' => '7 AGAMA',
                    'require_token' => true,
                    'exam_window' => [
                        'starts_at' => '2026-12-10T07:30:00+07:00',
                        'ends_at' => '2026-12-10T09:00:00+07:00',
                    ],
                    'allowed_events' => [],
                ]),
            ];
        },
    ]);

    $sso = new Sso([
        'test_mode' => true,
        'integration_model' => $model,
        'integration_client' => $client,
        'session' => $studentSession,
        'ion_auth_model' => $ionStub,
        'config' => $config,
        'now' => $insideWindowTs,
    ]);

    garuda_test_assert($sso->launch() === true, 'Student Sso::launch must succeed');
    $res = $sso->getLastResult();
    garuda_test_assert($res !== null && $res['status'] === 302 && $res['redirect'] === 'siswa/konfirmasi/' . $idJadwalA, 'Student must redirect to siswa/konfirmasi/{id_jadwal}');
    garuda_test_assert($studentSession->userdata('cbt_sso_active') === true, 'Student session must set cbt_sso_active');
    garuda_test_assert($studentSession->userdata('cbt_sso_role') === 'student', 'Student session must set cbt_sso_role=student');
    garuda_test_assert($studentSession->userdata('username') === '0091234567', 'Student Ion Auth session username must match NISN');

    $studentLink101 = $model->findStudentLinkByParticipant('student', '101');
    $activeAttempt = $model->getLatestActiveAttempt($idJadwalA, (int) $studentLink101['id_siswa']);
    garuda_test_assert($activeAttempt !== null && preg_match('/^[0-9a-f-]{36}$/i', (string) $activeAttempt['attempt_id']) === 1, 'Student SSO launch must allocate active UUID attempt');

    // ------------------------------------------------------------------
    // 2. Sso::launch happy path for teacher -> cbtbanksoal
    // ------------------------------------------------------------------
    $_GET = ['ticket' => str_repeat('b', 64)];
    $teacherSession = new GarudaTestSession();
    $ionStubTeacher = $makeIonAuthModelStub();
    $ionStubTeacher->session = $teacherSession;

    $teacherClient = new Integration_client([
        'config' => $config,
        'http_transport' => static fn (): array => [
            'status' => 200,
            'body' => json_encode([
                'status' => 'ok',
                'role' => 'teacher',
                'event_source' => 'exam_schedule',
                'workspace_event_id' => '42',
                'audience_type' => 'internal_student',
                'exam_type' => 'ASAS',
                'participant_type' => null,
                'workspace_participant_id' => null,
                'participant_code' => null,
                'teacher_identifier' => '198501012010011001',
                'name' => 'Guru Matematika',
                'group_label' => null,
                'require_token' => true,
                'exam_window' => [
                    'starts_at' => '2026-12-10T07:30:00+07:00',
                    'ends_at' => '2026-12-10T09:00:00+07:00',
                ],
                'allowed_events' => ['42'],
            ]),
        ],
    ]);

    $ssoTeacher = new Sso([
        'test_mode' => true,
        'integration_model' => $model,
        'integration_client' => $teacherClient,
        'session' => $teacherSession,
        'ion_auth_model' => $ionStubTeacher,
        'config' => $config,
        'now' => $outsideWindowTs, // Teachers can launch outside student exam window to manage question bank
    ]);

    garuda_test_assert($ssoTeacher->launch() === true, 'Teacher Sso::launch must succeed');
    $teacherRes = $ssoTeacher->getLastResult();
    garuda_test_assert($teacherRes !== null && $teacherRes['redirect'] === 'cbtbanksoal', 'Teacher must redirect to cbtbanksoal');
    garuda_test_assert($teacherSession->userdata('cbt_sso_role') === 'teacher', 'Teacher session must set cbt_sso_role=teacher');
    garuda_test_assert($teacherSession->userdata('cbt_sso_allowed_bank_ids') === [$idBankA], 'Teacher session must store allowed bank IDs');

    // ------------------------------------------------------------------
    // 3. Sso::launch rejected cases
    // ------------------------------------------------------------------
    // 3a. Missing / malformed ticket
    $_GET = ['ticket' => 'bad'];
    garuda_test_assert($sso->launch() === false && $sso->getLastResult()['status'] === 401, 'Malformed ticket must be rejected with 401');

    // 3b. Replayed/expired ticket from Workspace (410 / 401)
    $_GET = ['ticket' => str_repeat('c', 64)];
    $replayedClient = new Integration_client([
        'config' => $config,
        'http_transport' => static fn (): array => [
            'status' => 410,
            'body' => json_encode(['status' => 'error', 'code' => 'ticket_already_consumed', 'message' => 'Already consumed']),
        ],
    ]);
    $ssoReplayed = new Sso([
        'test_mode' => true,
        'integration_model' => $model,
        'integration_client' => $replayedClient,
        'session' => new GarudaTestSession(),
        'ion_auth_model' => $makeIonAuthModelStub(),
        'config' => $config,
    ]);
    garuda_test_assert($ssoReplayed->launch() === false && $ssoReplayed->getLastResult()['status'] === 410, 'Replayed ticket must return 410');

    // 3c. Unsupported participant_type (ppdb_applicant) -> 422
    $_GET = ['ticket' => str_repeat('d', 64)];
    $unsupportedClient = new Integration_client([
        'config' => $config,
        'http_transport' => static fn (): array => [
            'status' => 200,
            'body' => json_encode([
                'status' => 'ok',
                'role' => 'student',
                'event_source' => 'exam_schedule',
                'workspace_event_id' => '42',
                'audience_type' => 'internal_student',
                'participant_type' => 'ppdb_applicant',
                'workspace_participant_id' => '999',
            ]),
        ],
    ]);
    $ssoUnsupported = new Sso([
        'test_mode' => true,
        'integration_model' => $model,
        'integration_client' => $unsupportedClient,
        'session' => new GarudaTestSession(),
        'ion_auth_model' => $makeIonAuthModelStub(),
        'config' => $config,
    ]);
    garuda_test_assert($ssoUnsupported->launch() === false && $ssoUnsupported->getLastResult()['status'] === 422, 'Unsupported participant_type must be rejected with 422');

    // 3d. Unlinked student -> 403
    $_GET = ['ticket' => str_repeat('e', 64)];
    $unlinkedClient = new Integration_client([
        'config' => $config,
        'http_transport' => static fn (): array => [
            'status' => 200,
            'body' => json_encode([
                'status' => 'ok',
                'role' => 'student',
                'event_source' => 'exam_schedule',
                'workspace_event_id' => '42',
                'audience_type' => 'internal_student',
                'participant_type' => 'student',
                'workspace_participant_id' => '999999',
            ]),
        ],
    ]);
    $ssoUnlinked = new Sso([
        'test_mode' => true,
        'integration_model' => $model,
        'integration_client' => $unlinkedClient,
        'session' => new GarudaTestSession(),
        'ion_auth_model' => $makeIonAuthModelStub(),
        'config' => $config,
    ]);
    garuda_test_assert($ssoUnlinked->launch() === false && $ssoUnlinked->getLastResult()['status'] === 403, 'Unlinked student must be rejected with 403');

    // 3e. Non-roster student (student 102 trying to launch event 42) -> 403
    $_GET = ['ticket' => str_repeat('f', 64)];
    $nonRosterClient = new Integration_client([
        'config' => $config,
        'http_transport' => static fn (): array => [
            'status' => 200,
            'body' => json_encode([
                'status' => 'ok',
                'role' => 'student',
                'event_source' => 'exam_schedule',
                'workspace_event_id' => '42',
                'audience_type' => 'internal_student',
                'participant_type' => 'student',
                'workspace_participant_id' => '102',
                'exam_window' => [
                    'starts_at' => '2026-12-10T07:30:00+07:00',
                    'ends_at' => '2026-12-10T09:00:00+07:00',
                ],
            ]),
        ],
    ]);
    $ssoNonRoster = new Sso([
        'test_mode' => true,
        'integration_model' => $model,
        'integration_client' => $nonRosterClient,
        'session' => new GarudaTestSession(),
        'ion_auth_model' => $makeIonAuthModelStub(),
        'config' => $config,
        'now' => $insideWindowTs,
    ]);
    garuda_test_assert($ssoNonRoster->launch() === false && $ssoNonRoster->getLastResult()['status'] === 403, 'Non-roster student must be rejected with 403');

    // 3f. Outside exam window -> 422
    $_GET = ['ticket' => str_repeat('1', 64)];
    $ssoOutsideWindow = new Sso([
        'test_mode' => true,
        'integration_model' => $model,
        'integration_client' => $client,
        'session' => new GarudaTestSession(),
        'ion_auth_model' => $makeIonAuthModelStub(),
        'config' => $config,
        'now' => $outsideWindowTs,
    ]);
    garuda_test_assert($ssoOutsideWindow->launch() === false && $ssoOutsideWindow->getLastResult()['status'] === 422, 'Student outside exam window must be rejected with 422');

    // 3g. Inactive local user (users.active = 0) -> 403
    $model->execute('UPDATE users SET active = 0 WHERE username = ?', ['0091234567']);
    $_GET = ['ticket' => str_repeat('2', 64)];
    garuda_test_assert($sso->launch() === false && $sso->getLastResult()['status'] === 403, 'Inactive local student user must be rejected with 403');
    $model->execute('UPDATE users SET active = 1 WHERE username = ?', ['0091234567']);

    // ------------------------------------------------------------------
    // 4. Integration_hooks guards: local auth block + teacher/admin/student scopes
    // ------------------------------------------------------------------
    $model->insertRow('users', [
        'username' => 'admin_local',
        'password' => password_hash('adminpass', PASSWORD_BCRYPT),
        'active' => 1,
        'forgotten_password_selector' => 'seladmin1',
    ]);
    $adminRow = $model->fetchOne('SELECT id FROM users WHERE username = ?', ['admin_local']);
    $model->insertRow('users_groups', ['user_id' => (int) $adminRow['id'], 'group_id' => 1]);

    $hooks = (new Integration_hooks())->setTestMode(true);

    // 4a. Non-admin local Auth/cek_login, Auth/forgot_password, Auth/reset_password -> 403
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_POST = ['identity' => '0091234567'];
    $hooks->setTestContext($pdo, ['class' => 'auth', 'method' => 'cek_login', 'segments' => []]);
    garuda_test_assert($hooks->pre_controller() === false && $hooks->getLastResponse()['status'] === 403, 'Student cek_login must be blocked with 403');

    $_POST = ['identity' => 'guru_198501012010011001'];
    $hooks->setTestContext($pdo, ['class' => 'auth', 'method' => 'forgot_password', 'segments' => []]);
    garuda_test_assert($hooks->pre_controller() === false && $hooks->getLastResponse()['status'] === 403, 'Non-admin forgot_password must be blocked with 403');

    $_POST = [];
    $hooks->setTestContext($pdo, ['class' => 'auth', 'method' => 'reset_password', 'segments' => [3 => 'nonadminsel.val']]);
    garuda_test_assert($hooks->pre_controller() === false && $hooks->getLastResponse()['status'] === 403, 'Non-admin reset_password must be blocked with 403');

    // Admin passes cek_login, forgot_password, reset_password
    $_POST = ['identity' => 'admin_local'];
    $hooks->setTestContext($pdo, ['class' => 'auth', 'method' => 'cek_login', 'segments' => []]);
    garuda_test_assert($hooks->pre_controller() === true, 'Admin cek_login must pass');

    $hooks->setTestContext($pdo, ['class' => 'auth', 'method' => 'forgot_password', 'segments' => []]);
    garuda_test_assert($hooks->pre_controller() === true, 'Admin forgot_password must pass');

    $_POST = [];
    $hooks->setTestContext($pdo, ['class' => 'auth', 'method' => 'reset_password', 'segments' => [3 => 'seladmin1.val']]);
    garuda_test_assert($hooks->pre_controller() === true, 'Admin reset_password must pass');

    // 4b. Teacher scope enforcement + mid-session revocation
    $teacherLinkA = $model->fetchOne('SELECT id_user FROM integration_teacher_links WHERE workspace_user_id = 15');
    $teacherUserIdA = (int) $teacherLinkA['id_user'];

    $ciTeacher = garuda_test_make_ci_stub($pdo, [
        'groups' => ['guru'],
        'session' => [
            'user_id' => $teacherUserIdA,
            'cbt_sso_active' => true,
            'cbt_sso_allowed_bank_ids' => [$idBankA],
            'cbt_sso_allowed_jadwal_ids' => [$idJadwalA],
        ],
    ]);

    // Teacher can edit/author on assigned bank A
    $_POST = [];
    $_GET = [];
    $hooks->setTestContext($pdo, ['ci' => $ciTeacher, 'class' => 'cbtbanksoal', 'method' => 'buatsoal', 'segments' => [3 => (string) $idBankA]]);
    garuda_test_assert($hooks->post_controller_constructor() === true, 'Teacher must be allowed on assigned bank A');

    // Teacher CAN create new local UH bank soal and new local UH schedule
    $teacherLinkARow = $model->fetchOne('SELECT id_guru FROM integration_teacher_links WHERE workspace_user_id = 15');
    $teacherLinkBRow = $model->fetchOne('SELECT id_guru FROM integration_teacher_links WHERE workspace_user_id = 16');
    $idGuruA = (int) $teacherLinkARow['id_guru'];
    $idGuruB = (int) $teacherLinkBRow['id_guru'];

    $hooks->setTestContext($pdo, ['ci' => $ciTeacher, 'class' => 'cbtbanksoal', 'method' => 'addbank', 'segments' => []]);
    garuda_test_assert($hooks->post_controller_constructor() === true, 'Teacher must be allowed to open cbtbanksoal/addbank for local UH');

    $_POST = ['id_bank' => '', 'guru' => (string) $idGuruA, 'kode' => 'UH-MTK-1'];
    $hooks->setTestContext($pdo, ['ci' => $ciTeacher, 'class' => 'cbtbanksoal', 'method' => 'savebank', 'segments' => []]);
    garuda_test_assert($hooks->post_controller_constructor() === true, 'Teacher must be allowed to save a new local UH bank for self');

    $_POST = ['id_bank' => '', 'guru' => (string) $idGuruB, 'kode' => 'UH-SPOOF'];
    $hooks->setTestContext($pdo, ['ci' => $ciTeacher, 'class' => 'cbtbanksoal', 'method' => 'savebank', 'segments' => []]);
    garuda_test_assert($hooks->post_controller_constructor() === false && $hooks->getLastResponse()['status'] === 403, 'Teacher must be blocked from creating bank impersonating another teacher');

    // Seed local UH banks & schedules for Teacher A and Teacher B (NOT in integration_exam_events)
    $model->insertRow('cbt_bank_soal', [
        'bank_jenis_id' => 1,
        'bank_kode' => 'UH-MTK-LOCAL',
        'bank_level' => '7',
        'bank_kelas' => serialize([]),
        'bank_guru_id' => $idGuruA,
        'bank_nama' => 'Ulangan Harian Matematika',
        'id_tp' => 1,
        'id_smt' => 1,
        'status' => 1,
    ]);
    $localBankA = (int) $model->fetchOne('SELECT id_bank FROM cbt_bank_soal WHERE bank_kode = ?', ['UH-MTK-LOCAL'])['id_bank'];
    $model->insertRow('cbt_jadwal', [
        'id_tp' => '1',
        'id_smt' => '1',
        'id_bank' => $localBankA,
        'id_jenis' => 1,
        'tgl_mulai' => '2026-12-12',
        'tgl_selesai' => '2026-12-13',
        'durasi_ujian' => 45,
        'token' => 0,
        'status' => 1,
    ]);
    $localJadwalA = (int) $model->fetchOne('SELECT id_jadwal FROM cbt_jadwal WHERE id_bank = ?', [$localBankA])['id_jadwal'];

    $model->insertRow('cbt_bank_soal', [
        'bank_jenis_id' => 1,
        'bank_kode' => 'UH-IPA-LOCAL',
        'bank_level' => '7',
        'bank_kelas' => serialize([]),
        'bank_guru_id' => $idGuruB,
        'bank_nama' => 'Ulangan Harian IPA',
        'id_tp' => 1,
        'id_smt' => 1,
        'status' => 1,
    ]);
    $localBankB = (int) $model->fetchOne('SELECT id_bank FROM cbt_bank_soal WHERE bank_kode = ?', ['UH-IPA-LOCAL'])['id_bank'];
    $model->insertRow('cbt_jadwal', [
        'id_tp' => '1',
        'id_smt' => '1',
        'id_bank' => $localBankB,
        'id_jenis' => 1,
        'tgl_mulai' => '2026-12-12',
        'tgl_selesai' => '2026-12-13',
        'durasi_ujian' => 45,
        'token' => 0,
        'status' => 1,
    ]);
    $localJadwalB = (int) $model->fetchOne('SELECT id_jadwal FROM cbt_jadwal WHERE id_bank = ?', [$localBankB])['id_jadwal'];

    // Teacher A full access on own local UH bank & schedule
    $_POST = [];
    $hooks->setTestContext($pdo, ['ci' => $ciTeacher, 'class' => 'cbtbanksoal', 'method' => 'buatsoal', 'segments' => [3 => (string) $localBankA]]);
    garuda_test_assert($hooks->post_controller_constructor() === true, 'Teacher A must be allowed to author own local UH bank');

    $hooks->setTestContext($pdo, ['ci' => $ciTeacher, 'class' => 'cbtbanksoal', 'method' => 'editbank', 'segments' => [3 => (string) $localBankA]]);
    garuda_test_assert($hooks->post_controller_constructor() === true, 'Teacher A must be allowed to edit own local UH bank');

    $hooks->setTestContext($pdo, ['ci' => $ciTeacher, 'class' => 'cbtjadwal', 'method' => 'add', 'segments' => [3 => '0']]);
    garuda_test_assert($hooks->post_controller_constructor() === true, 'Teacher A must be allowed to open cbtjadwal/add/0 for local UH');

    $_POST = ['id_jadwal' => '0', 'bank_id' => (string) $localBankA];
    $hooks->setTestContext($pdo, ['ci' => $ciTeacher, 'class' => 'cbtjadwal', 'method' => 'savejadwal', 'segments' => []]);
    garuda_test_assert($hooks->post_controller_constructor() === true, 'Teacher A must be allowed to save new local UH schedule using own local bank');

    $_POST = ['id_jadwal' => '0', 'bank_id' => (string) $idBankA];
    $hooks->setTestContext($pdo, ['ci' => $ciTeacher, 'class' => 'cbtjadwal', 'method' => 'savejadwal', 'segments' => []]);
    garuda_test_assert($hooks->post_controller_constructor() === false && $hooks->getLastResponse()['status'] === 403, 'Teacher A must be blocked from attaching new schedule to Workspace-synced bank');

    $_POST = ['id_jadwal' => '0', 'bank_id' => (string) $localBankB];
    $hooks->setTestContext($pdo, ['ci' => $ciTeacher, 'class' => 'cbtjadwal', 'method' => 'savejadwal', 'segments' => []]);
    garuda_test_assert($hooks->post_controller_constructor() === false && $hooks->getLastResponse()['status'] === 403, 'Teacher A must be blocked from attaching new schedule to another teacher local bank');

    $_POST = ['id_jadwal' => (string) $localJadwalA];
    $hooks->setTestContext($pdo, ['ci' => $ciTeacher, 'class' => 'cbtjadwal', 'method' => 'deletejadwal', 'segments' => []]);
    garuda_test_assert($hooks->post_controller_constructor() === true, 'Teacher A must be allowed to delete own local UH schedule');

    $_POST = ['id_bank' => (string) $localBankA];
    $hooks->setTestContext($pdo, ['ci' => $ciTeacher, 'class' => 'cbtbanksoal', 'method' => 'deletebank', 'segments' => []]);
    garuda_test_assert($hooks->post_controller_constructor() === true, 'Teacher A must be allowed to delete own local UH bank');

    $_POST = ['id_bank' => (string) $idBankA];
    $hooks->setTestContext($pdo, ['ci' => $ciTeacher, 'class' => 'cbtbanksoal', 'method' => 'deletebank', 'segments' => []]);
    garuda_test_assert($hooks->post_controller_constructor() === false && $hooks->getLastResponse()['status'] === 403, 'Teacher A must be blocked from deleting Workspace-synced bank');

    $_POST = ['id_jadwal' => (string) $idJadwalA];
    $hooks->setTestContext($pdo, ['ci' => $ciTeacher, 'class' => 'cbtjadwal', 'method' => 'deletejadwal', 'segments' => []]);
    garuda_test_assert($hooks->post_controller_constructor() === false && $hooks->getLastResponse()['status'] === 403, 'Teacher A must be blocked from deleting Workspace-synced schedule');

    $_POST = ['jadwal' => (string) $localJadwalA];
    $hooks->setTestContext($pdo, ['ci' => $ciTeacher, 'class' => 'cbtnilai', 'method' => 'simpankoreksi', 'segments' => []]);
    garuda_test_assert($hooks->post_controller_constructor() === true, 'Teacher A must be allowed to grade own local UH schedule');

    // Teacher A still blocked from unassigned Workspace bank B, Workspace schedule B, and Teacher B local UH bank/schedule
    $_POST = [];
    $hooks->setTestContext($pdo, ['ci' => $ciTeacher, 'class' => 'cbtbanksoal', 'method' => 'editbank', 'segments' => [3 => (string) $idBankB]]);
    garuda_test_assert($hooks->post_controller_constructor() === false && $hooks->getLastResponse()['status'] === 403, 'Teacher must be blocked from unassigned bank B');

    $hooks->setTestContext($pdo, ['ci' => $ciTeacher, 'class' => 'cbtbanksoal', 'method' => 'editbank', 'segments' => [3 => (string) $localBankB]]);
    garuda_test_assert($hooks->post_controller_constructor() === false && $hooks->getLastResponse()['status'] === 403, 'Teacher A must be blocked from Teacher B local UH bank');

    $_POST = ['jadwal' => (string) $idJadwalB];
    $hooks->setTestContext($pdo, ['ci' => $ciTeacher, 'class' => 'cbtnilai', 'method' => 'simpankoreksi', 'segments' => []]);
    garuda_test_assert($hooks->post_controller_constructor() === false && $hooks->getLastResponse()['status'] === 403, 'Teacher must be blocked from grading unassigned schedule B');

    $_POST = ['jadwal' => (string) $localJadwalB];
    $hooks->setTestContext($pdo, ['ci' => $ciTeacher, 'class' => 'cbtnilai', 'method' => 'simpankoreksi', 'segments' => []]);
    garuda_test_assert($hooks->post_controller_constructor() === false && $hooks->getLastResponse()['status'] === 403, 'Teacher A must be blocked from grading Teacher B local UH schedule');

    // post_controller on local UH schedule must NOT enqueue outbox rows
    $outboxBeforeLocal = (int) $model->fetchOne('SELECT COUNT(*) AS cnt FROM integration_result_outbox')['cnt'];
    $_POST = ['jadwal' => (string) $localJadwalA, 'siswa' => (string) $studentLink101['id_siswa']];
    $hooks->setTestContext($pdo, ['ci' => $ciTeacher, 'class' => 'cbtnilai', 'method' => 'simpankoreksi', 'segments' => []]);
    $hooks->post_controller();
    $outboxAfterLocal = (int) $model->fetchOne('SELECT COUNT(*) AS cnt FROM integration_result_outbox')['cnt'];
    garuda_test_assert($outboxAfterLocal === $outboxBeforeLocal, 'Local UH grading must not enqueue Workspace result outbox rows');

    // Mid-session revocation: remove Teacher A via syncEvent while session still holds [$idBankA]
    $model->syncEvent([
        'event_source' => 'exam_schedule',
        'workspace_event_id' => '42',
        'audience_type' => 'internal_student',
        'exam_type' => 'ASAS',
        'academic_year' => '2026/2027',
        'semester' => 'ganjil',
        'event' => [
            'title' => 'ASAS Matematika',
            'subject_name' => 'Matematika',
            'subject_code' => 'MTK',
            'exam_date' => '2026-12-10',
            'starts_at' => '07:30:00',
            'ends_at' => '09:00:00',
            'duration_minutes' => 90,
            'require_token' => true,
        ],
        'teachers' => [],
        'participants' => [
            [
                'participant_type' => 'student',
                'workspace_participant_id' => '101',
                'participant_code' => '0091234567',
                'nis' => '24001',
                'name' => 'Adiba Khansa',
                'group_label' => '7 AGAMA',
                'grade' => 7,
            ],
        ],
    ]);

    $_POST = [];
    $hooks->setTestContext($pdo, ['ci' => $ciTeacher, 'class' => 'cbtbanksoal', 'method' => 'buatsoal', 'segments' => [3 => (string) $idBankA]]);
    garuda_test_assert($hooks->post_controller_constructor() === false && $hooks->getLastResponse()['status'] === 403, 'Mid-session teacher revocation must block next request immediately');

    // Mid-session Workspace revocation must NOT lock teacher out of own local UH bank
    $hooks->setTestContext($pdo, ['ci' => $ciTeacher, 'class' => 'cbtbanksoal', 'method' => 'buatsoal', 'segments' => [3 => (string) $localBankA]]);
    garuda_test_assert($hooks->post_controller_constructor() === true, 'Teacher A must retain access to own local UH bank after Workspace revocation');

    // 4c. Admin retains full cross-subject access
    $ciAdmin = garuda_test_make_ci_stub($pdo, [
        'is_admin' => true,
        'groups' => ['admin'],
        'session' => ['user_id' => (int) $adminRow['id']],
    ]);
    $hooks->setTestContext($pdo, ['ci' => $ciAdmin, 'class' => 'cbtbanksoal', 'method' => 'addbank', 'segments' => []]);
    garuda_test_assert($hooks->post_controller_constructor() === true, 'Admin must retain cbtbanksoal/addbank access');

    $hooks->setTestContext($pdo, ['ci' => $ciAdmin, 'class' => 'cbtbanksoal', 'method' => 'editbank', 'segments' => [3 => (string) $idBankB]]);
    garuda_test_assert($hooks->post_controller_constructor() === true, 'Admin must retain full cross-subject bank access');

    // 4d. Student scope enforcement
    $studentUserRow = $model->fetchOne('SELECT id FROM users WHERE username = ?', ['0091234567']);
    $ciStudent = garuda_test_make_ci_stub($pdo, [
        'groups' => ['siswa'],
        'session' => [
            'user_id' => (int) $studentUserRow['id'],
            'cbt_sso_active' => true,
        ],
    ]);

    $hooks->setTestContext($pdo, ['ci' => $ciStudent, 'class' => 'siswa', 'method' => 'konfirmasi', 'segments' => [3 => (string) $idJadwalA]]);
    garuda_test_assert($hooks->post_controller_constructor() === true, 'Student must be allowed on assigned siswa/konfirmasi/{idJadwalA}');

    $hooks->setTestContext($pdo, ['ci' => $ciStudent, 'class' => 'siswa', 'method' => 'konfirmasi', 'segments' => [3 => (string) $idJadwalB]]);
    garuda_test_assert($hooks->post_controller_constructor() === false && $hooks->getLastResponse()['status'] === 403, 'Student must be blocked from unassigned siswa/konfirmasi/{idJadwalB}');

    $hooks->setTestContext($pdo, ['ci' => $ciStudent, 'class' => 'cbtbanksoal', 'method' => 'index', 'segments' => []]);
    garuda_test_assert($hooks->post_controller_constructor() === false && $hooks->getLastResponse()['status'] === 403, 'Student must be blocked from non-siswa controller');

    // 4e. Portal LMS & CBT SSO launch flows + mode-aware scope guards
    // Re-link teacher A to event 42 for portal check
    $model->syncEvent([
        'event_source' => 'exam_schedule',
        'workspace_event_id' => '42',
        'audience_type' => 'internal_student',
        'exam_type' => 'ASAS',
        'academic_year' => '2026/2027',
        'semester' => 'ganjil',
        'event' => [
            'title' => 'ASAS Matematika',
            'subject_name' => 'Matematika',
            'subject_code' => 'MTK',
            'exam_date' => '2026-12-10',
            'starts_at' => '07:30:00',
            'ends_at' => '09:00:00',
            'duration_minutes' => 90,
            'require_token' => true,
        ],
        'teachers' => [
            ['workspace_user_id' => 15, 'nip_nik' => '198501012010011001', 'name' => 'Guru Matematika'],
        ],
        'participants' => [
            [
                'participant_type' => 'student',
                'workspace_participant_id' => '101',
                'participant_code' => '0091234567',
                'nis' => '24001',
                'name' => 'Adiba Khansa',
                'group_label' => '7 AGAMA',
                'grade' => 7,
            ],
        ],
    ]);

    // Student portal_lms -> dashboard, cbt_sso_mode = lms
    $_GET = ['ticket' => str_repeat('7', 64)];
    $studentLmsSession = new GarudaTestSession();
    $ionStudentLms = $makeIonAuthModelStub();
    $ionStudentLms->session = $studentLmsSession;
    $studentLmsClient = new Integration_client([
        'config' => $config,
        'http_transport' => static fn (): array => [
            'status' => 200,
            'body' => json_encode([
                'status' => 'ok',
                'role' => 'student',
                'event_source' => 'portal_lms',
                'launch_mode' => 'lms',
                'workspace_event_id' => 'portal_lms',
                'audience_type' => 'internal_student',
                'participant_type' => 'student',
                'workspace_participant_id' => '101',
                'participant_code' => '0091234567',
            ]),
        ],
    ]);
    $ssoStudentLms = new Sso([
        'test_mode' => true,
        'integration_model' => $model,
        'integration_client' => $studentLmsClient,
        'session' => $studentLmsSession,
        'ion_auth_model' => $ionStudentLms,
        'config' => $config,
    ]);
    garuda_test_assert($ssoStudentLms->launch() === true && $ssoStudentLms->getLastResult()['redirect'] === 'dashboard', 'Student portal_lms must redirect to dashboard');
    garuda_test_assert($studentLmsSession->userdata('cbt_sso_mode') === 'lms', 'Student portal_lms must set cbt_sso_mode=lms');

    $ciStudentLms = garuda_test_make_ci_stub($pdo, [
        'groups' => ['siswa'],
        'session' => [
            'user_id' => (int) $studentUserRow['id'],
            'cbt_sso_active' => true,
            'cbt_sso_mode' => 'lms',
        ],
    ]);
    $hooks->setTestContext($pdo, ['ci' => $ciStudentLms, 'class' => 'dashboard', 'method' => 'index', 'segments' => []]);
    garuda_test_assert($hooks->post_controller_constructor() === true, 'Student portal_lms must allow dashboard');
    $hooks->setTestContext($pdo, ['ci' => $ciStudentLms, 'class' => 'siswa', 'method' => 'materi', 'segments' => []]);
    garuda_test_assert($hooks->post_controller_constructor() === true, 'Student portal_lms must allow siswa/materi');
    $hooks->setTestContext($pdo, ['ci' => $ciStudentLms, 'class' => 'cbtbanksoal', 'method' => 'index', 'segments' => []]);
    garuda_test_assert($hooks->post_controller_constructor() === false && $hooks->getLastResponse()['status'] === 403, 'Student portal_lms must still block cbtbanksoal');
    $hooks->setTestContext($pdo, ['ci' => $ciStudentLms, 'class' => 'siswa', 'method' => 'konfirmasi', 'segments' => [3 => (string) $idJadwalB]]);
    garuda_test_assert($hooks->post_controller_constructor() === false && $hooks->getLastResponse()['status'] === 403, 'Student portal_lms must still block unassigned exam schedule');
    $hooks->setTestContext($pdo, ['ci' => $ciStudentLms, 'class' => 'siswa', 'method' => 'konfirmasi', 'segments' => [3 => (string) $localJadwalA]]);
    garuda_test_assert($hooks->post_controller_constructor() === true, 'Student portal_lms must allow local UH exam schedule');

    // Student portal_cbt -> siswa/cbt, strict on Workspace exams but allows local UH
    $_GET = ['ticket' => str_repeat('8', 64)];
    $studentCbtSession = new GarudaTestSession();
    $ionStudentCbt = $makeIonAuthModelStub();
    $ionStudentCbt->session = $studentCbtSession;
    $studentCbtClient = new Integration_client([
        'config' => $config,
        'http_transport' => static fn (): array => [
            'status' => 200,
            'body' => json_encode([
                'status' => 'ok',
                'role' => 'student',
                'event_source' => 'portal_cbt',
                'launch_mode' => 'cbt',
                'workspace_event_id' => 'portal_cbt',
                'audience_type' => 'internal_student',
                'participant_type' => 'student',
                'workspace_participant_id' => '101',
                'participant_code' => '0091234567',
            ]),
        ],
    ]);
    $ssoStudentCbt = new Sso([
        'test_mode' => true,
        'integration_model' => $model,
        'integration_client' => $studentCbtClient,
        'session' => $studentCbtSession,
        'ion_auth_model' => $ionStudentCbt,
        'config' => $config,
    ]);
    garuda_test_assert($ssoStudentCbt->launch() === true && $ssoStudentCbt->getLastResult()['redirect'] === 'siswa/cbt', 'Student portal_cbt must redirect to siswa/cbt');
    garuda_test_assert($studentCbtSession->userdata('cbt_sso_mode') === 'cbt', 'Student portal_cbt must set cbt_sso_mode=cbt');

    $ciStudentPortalCbt = garuda_test_make_ci_stub($pdo, [
        'groups' => ['siswa'],
        'session' => [
            'user_id' => (int) $studentUserRow['id'],
            'cbt_sso_active' => true,
            'cbt_sso_mode' => 'cbt',
            'cbt_sso_event_source' => 'portal_cbt',
        ],
    ]);
    $hooks->setTestContext($pdo, ['ci' => $ciStudentPortalCbt, 'class' => 'siswa', 'method' => 'konfirmasi', 'segments' => [3 => (string) $localJadwalA]]);
    garuda_test_assert($hooks->post_controller_constructor() === true, 'Student portal_cbt must allow local UH exam schedule');
    $hooks->setTestContext($pdo, ['ci' => $ciStudentPortalCbt, 'class' => 'siswa', 'method' => 'konfirmasi', 'segments' => [3 => (string) $idJadwalB]]);
    garuda_test_assert($hooks->post_controller_constructor() === false && $hooks->getLastResponse()['status'] === 403, 'Student portal_cbt must still block unassigned Workspace exam schedule');

    // Teacher portal_lms -> dashboard
    $_GET = ['ticket' => str_repeat('9', 64)];
    $teacherLmsSession = new GarudaTestSession();
    $ionTeacherLms = $makeIonAuthModelStub();
    $ionTeacherLms->session = $teacherLmsSession;
    $teacherLmsClient = new Integration_client([
        'config' => $config,
        'http_transport' => static fn (): array => [
            'status' => 200,
            'body' => json_encode([
                'status' => 'ok',
                'role' => 'teacher',
                'event_source' => 'portal_lms',
                'launch_mode' => 'lms',
                'workspace_event_id' => 'portal_lms',
                'teacher_identifier' => '198501012010011001',
            ]),
        ],
    ]);
    $ssoTeacherLms = new Sso([
        'test_mode' => true,
        'integration_model' => $model,
        'integration_client' => $teacherLmsClient,
        'session' => $teacherLmsSession,
        'ion_auth_model' => $ionTeacherLms,
        'config' => $config,
    ]);
    garuda_test_assert($ssoTeacherLms->launch() === true && $ssoTeacherLms->getLastResult()['redirect'] === 'dashboard', 'Teacher portal_lms must redirect to dashboard');

    // Admin portal_cbt -> dashboard as active admin user
    $_GET = ['ticket' => str_repeat('a', 63) . 'z'];
    $adminSession = new GarudaTestSession();
    $ionAdmin = $makeIonAuthModelStub();
    $ionAdmin->session = $adminSession;
    $adminClient = new Integration_client([
        'config' => $config,
        'http_transport' => static fn (): array => [
            'status' => 200,
            'body' => json_encode([
                'status' => 'ok',
                'role' => 'admin',
                'event_source' => 'portal_cbt',
                'launch_mode' => 'cbt',
                'workspace_event_id' => 'portal_cbt',
                'admin_identifier' => 'admin_local',
            ]),
        ],
    ]);
    $ssoAdmin = new Sso([
        'test_mode' => true,
        'integration_model' => $model,
        'integration_client' => $adminClient,
        'session' => $adminSession,
        'ion_auth_model' => $ionAdmin,
        'config' => $config,
    ]);
    garuda_test_assert($ssoAdmin->launch() === true && $ssoAdmin->getLastResult()['redirect'] === 'dashboard', 'Admin portal_cbt must redirect to dashboard');
    garuda_test_assert($adminSession->userdata('username') === 'admin_local', 'Admin portal_cbt must log in as active admin');

    // 5. Regression: pre_controller loading Integration_model must load real CI_Model with __get()
    $sysPath = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'system' . DIRECTORY_SEPARATOR;
    $modelPath = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'application' . DIRECTORY_SEPARATOR . 'models' . DIRECTORY_SEPARATOR . 'Integration_model.php';
    $probeFile = tempnam(sys_get_temp_dir(), 'gcbt_ci_model_');
    garuda_test_assert($probeFile !== false, 'Failed to allocate temp file for CI_Model probe');
    file_put_contents(
        $probeFile,
        sprintf(
            "<?php\ndefine('BASEPATH', %s);\nrequire %s;\necho method_exists('CI_Model', '__get') ? 'REAL_CI_MODEL' : 'STUB_CI_MODEL';\n",
            var_export($sysPath, true),
            var_export($modelPath, true)
        )
    );
    $probeOut = [];
    $probeExit = 0;
    try {
        exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($probeFile), $probeOut, $probeExit);
    } finally {
        @unlink($probeFile);
    }
    garuda_test_assert(
        $probeExit === 0 && trim(implode("\n", $probeOut)) === 'REAL_CI_MODEL',
        'Integration_model.php must load system/core/Model.php when BASEPATH is defined so Ion_auth_model::__get works'
    );

    echo "[PASS] SsoAndGuardsTest\n";
})();
