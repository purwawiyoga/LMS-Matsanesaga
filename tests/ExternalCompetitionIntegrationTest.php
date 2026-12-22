<?php

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once APPPATH . 'controllers' . DIRECTORY_SEPARATOR . 'Integration_api.php';
require_once APPPATH . 'controllers' . DIRECTORY_SEPARATOR . 'Sso.php';

(static function (): void {
    $pdo = garuda_test_create_sqlite_db();
    $model = new Integration_model($pdo);

    $key = 'ws-talenta-key';
    $secret = 'garuda-talenta-hmac-secret-1234567890';
    $config = [
        'workspace_url' => 'https://workspace.example.test',
        'integration_key' => $key,
        'hmac_secret' => $secret,
        'hmac_secrets' => [$key => $secret],
        'allowed_ips' => ['127.0.0.1'],
        'hmac_tolerance_seconds' => 300,
        'http_timeout_seconds' => 5,
        'verify_ssl' => true,
        'enabled_event_sources' => ['exam_schedule', 'competition_event'],
        'enabled_audience_types' => ['internal_student', 'external_participant'],
        'enabled_participant_types' => ['student', 'competition_participant'],
    ];

    $signer = new Integration_client(['config' => $config, 'db' => $pdo]);
    $api = new Integration_api([
        'db' => $pdo,
        'config' => $config,
        'test_mode' => true,
    ]);

    $callApi = static function (string $method, string $path, ?array $payload = null) use ($api, $signer, $key): array {
        $rawBody = $payload !== null ? (string) json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : '';
        $headers = $signer->signHeaders($method, $path, $rawBody, $key);
        $server = [
            'REQUEST_METHOD' => strtoupper($method),
            'REQUEST_URI' => $path,
            'REMOTE_ADDR' => '127.0.0.1',
        ];
        $api->setRequestContext($server, $rawBody, $headers);
        $action = ltrim((string) basename($path), '/');
        $response = $api->{$action}();
        garuda_test_assert(is_array($response), "API method {$action} must return array");

        return $response;
    };

    // ------------------------------------------------------------------
    // 1. Seed a regular internal MTsN student via exam_schedule
    // ------------------------------------------------------------------
    $regularSync = $callApi('POST', '/integration_api/sync_event', [
        'event_source' => 'exam_schedule',
        'workspace_event_id' => '100',
        'audience_type' => 'internal_student',
        'exam_type' => 'ASAS',
        'academic_year' => '2026/2027',
        'semester' => 'ganjil',
        'event' => [
            'title' => 'ASAS Matematika Kelas 7',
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
                'workspace_participant_id' => '501',
                'participant_code' => '0099112233',
                'nis' => '24001',
                'name' => 'Siswa Reguler',
                'group_label' => '7A',
                'grade' => 7,
            ],
        ],
    ]);
    garuda_test_assert($regularSync['status'] === 200, 'Regular exam_schedule sync must succeed');

    // ------------------------------------------------------------------
    // 2. Reject mismatched pairings & invalid codes with 422
    // ------------------------------------------------------------------
    $mismatchAudience = $callApi('POST', '/integration_api/sync_event', [
        'event_source' => 'competition_event',
        'workspace_event_id' => 'bad-1',
        'audience_type' => 'internal_student',
        'exam_type' => 'TALENTA',
        'academic_year' => '2026/2027',
        'semester' => 'ganjil',
        'event' => ['title' => 'Mismatch Audience'],
        'teachers' => [],
        'participants' => [],
    ]);
    garuda_test_assert(
        $mismatchAudience['status'] === 422 && ($mismatchAudience['json']['code'] ?? '') === 'unsupported_audience_type',
        'competition_event with internal_student must return 422 unsupported_audience_type'
    );

    $mismatchParticipant = $callApi('POST', '/integration_api/sync_event', [
        'event_source' => 'exam_schedule',
        'workspace_event_id' => 'bad-2',
        'audience_type' => 'internal_student',
        'exam_type' => 'ASAS',
        'academic_year' => '2026/2027',
        'semester' => 'ganjil',
        'event' => ['title' => 'Mismatch Participant'],
        'teachers' => [],
        'participants' => [
            [
                'participant_type' => 'competition_participant',
                'workspace_participant_id' => '1',
                'participant_code' => 'TLT2026000001',
                'name' => 'Salah Jalur',
                'grade' => 6,
            ],
        ],
    ]);
    garuda_test_assert(
        $mismatchParticipant['status'] === 422 && ($mismatchParticipant['json']['code'] ?? '') === 'unsupported_participant_type',
        'exam_schedule with competition_participant must return 422 unsupported_participant_type'
    );

    $numericCompCode = $callApi('POST', '/integration_api/sync_event', [
        'event_source' => 'competition_event',
        'workspace_event_id' => 'bad-3',
        'audience_type' => 'external_participant',
        'exam_type' => 'TALENTA',
        'academic_year' => '2026/2027',
        'semester' => 'ganjil',
        'event' => [
            'title' => 'Invalid Numeric Code',
            'exam_date' => '2026-12-23',
        ],
        'teachers' => [],
        'participants' => [
            [
                'participant_type' => 'competition_participant',
                'workspace_participant_id' => '999',
                'participant_code' => '1234567890',
                'name' => 'Numeric Code',
                'grade' => 6,
            ],
        ],
    ]);
    garuda_test_assert(
        $numericCompCode['status'] === 422 && ($numericCompCode['json']['code'] ?? '') === 'invalid_participant_code',
        'competition_participant with numeric-only code must return 422 invalid_participant_code'
    );

    $unknownSource = $callApi('POST', '/integration_api/sync_event', [
        'event_source' => 'unknown_event_source',
        'workspace_event_id' => 'bad-4',
        'audience_type' => 'external_participant',
        'exam_type' => 'TALENTA',
        'academic_year' => '2026/2027',
        'semester' => 'ganjil',
        'event' => ['title' => 'Unknown'],
        'teachers' => [],
        'participants' => [],
    ]);
    garuda_test_assert(
        $unknownSource['status'] === 422 && ($unknownSource['json']['code'] ?? '') === 'unsupported_event_source',
        'unknown_event_source must return 422 unsupported_event_source'
    );

    // ------------------------------------------------------------------
    // 3. Valid competition_event sync (2 events sharing 1 temporary participant)
    // ------------------------------------------------------------------
    $event1Payload = [
        'event_source' => 'competition_event',
        'workspace_event_id' => '1',
        'audience_type' => 'external_participant',
        'exam_type' => 'TALENTA',
        'academic_year' => '2026/2027',
        'semester' => 'ganjil',
        'event' => [
            'title' => 'Olimpiade Matematika Talenta',
            'subject_name' => 'Olimpiade Matematika Tingkat Kabupaten Sangat Panjang Sekali',
            'subject_code' => 'MTK',
            'virtual_class_label' => 'MTK-CABANG-1',
            'exam_date' => '2026-12-23',
            'starts_at' => '08:00:00',
            'ends_at' => '10:00:00',
            'access_expires_at' => '2026-12-23 12:00:00',
            'duration_minutes' => 90,
            'require_token' => true,
        ],
        'teachers' => [
            ['workspace_user_id' => 15, 'nip_nik' => '198501012010011001', 'name' => 'Guru Matematika'],
        ],
        'participants' => [
            [
                'participant_type' => 'competition_participant',
                'workspace_participant_id' => '11',
                'participant_code' => 'TLT2026000001',
                'name' => 'Aisyah Putri SD',
                'group_label' => 'MTK',
                'grade' => 6,
            ],
        ],
    ];

    $syncComp1 = $callApi('POST', '/integration_api/sync_event', $event1Payload);
    garuda_test_assert($syncComp1['status'] === 200, 'competition_event 1 sync must return 200');
    $idJadwal1 = (int) $syncComp1['json']['id_jadwal'];
    $virtualClassId1 = (int) ($syncComp1['json']['virtual_class_id'] ?? 0);
    garuda_test_assert($virtualClassId1 > 0, 'competition_event must return non-null virtual_class_id');

    $eventRow1 = $model->getExamEventByWorkspace('competition_event', '1');
    garuda_test_assert($eventRow1 !== null && (int) $eventRow1['virtual_class_id'] === $virtualClassId1, 'integration_exam_events.virtual_class_id must match');

    $classRow1 = $model->fetchOne('SELECT nama_kelas, kode_kelas FROM master_kelas WHERE id_kelas = ?', [$virtualClassId1]);
    garuda_test_assert($classRow1 !== null && stripos((string) $classRow1['nama_kelas'], 'TALENTA') === 0, 'Virtual class name must start with TALENTA');

    $bankRow1 = $model->fetchOne('SELECT bank_mapel_id FROM cbt_bank_soal WHERE id_bank = ?', [(int) $syncComp1['json']['id_bank']]);
    $mapelRow1 = $model->fetchOne('SELECT nama_mapel, kode FROM master_mapel WHERE id_mapel = ?', [(int) $bankRow1['bank_mapel_id']]);
    garuda_test_assert(
        $mapelRow1 !== null
        && str_starts_with((string) $mapelRow1['nama_mapel'], 'TALENTA - ')
        && strlen((string) $mapelRow1['nama_mapel']) <= 50
        && str_starts_with((string) $mapelRow1['kode'], 'TLT-'),
        'Competition mapel must be prefixed TALENTA - (<=50 chars) and code TLT-'
    );

    $link1 = $model->findStudentLinkByParticipant('competition_participant', '11');
    garuda_test_assert(
        $link1 !== null
        && (int) $link1['is_temporary'] === 1
        && (int) $link1['is_active'] === 1
        && (string) $link1['expires_at'] === '2026-12-23 12:00:00',
        'competition_participant link must be temporary with Jakarta expires_at'
    );

    $idSiswa1 = (int) $link1['id_siswa'];
    $bi1 = $model->fetchOne('SELECT status FROM buku_induk WHERE id_siswa = ?', [$idSiswa1]);
    garuda_test_assert($bi1 !== null && (int) $bi1['status'] === 1, 'Active competition participant must have buku_induk.status = 1');

    $nomor1 = $model->fetchOne('SELECT nomor_peserta FROM cbt_nomor_peserta WHERE id_siswa = ?', [$idSiswa1]);
    garuda_test_assert($nomor1 !== null && (string) $nomor1['nomor_peserta'] === 'TLT2026000001', 'cbt_nomor_peserta must use TLT participant code');

    // Sync second competition event containing the same registration (multi-event safety)
    $event2Payload = $event1Payload;
    $event2Payload['workspace_event_id'] = '2';
    $event2Payload['event']['title'] = 'Olimpiade IPA Talenta';
    $event2Payload['event']['subject_name'] = 'IPA';
    $event2Payload['event']['subject_code'] = 'IPA';
    $event2Payload['event']['virtual_class_label'] = 'IPA-CABANG-2';
    $syncComp2 = $callApi('POST', '/integration_api/sync_event', $event2Payload);
    garuda_test_assert($syncComp2['status'] === 200, 'competition_event 2 sync must return 200');
    $idJadwal2 = (int) $syncComp2['json']['id_jadwal'];

    // ------------------------------------------------------------------
    // 4. sync_master for regular students must NOT deactivate competition_participant
    // ------------------------------------------------------------------
    $masterSync = $callApi('POST', '/integration_api/sync_master', [
        'academic_year' => '2026/2027',
        'semester' => 'ganjil',
        'deactivate_missing_students' => true,
        'students' => [
            [
                'participant_type' => 'student',
                'workspace_participant_id' => '501',
                'participant_code' => '0099112233',
                'nis' => '24001',
                'name' => 'Siswa Reguler',
                'group_label' => '7A',
                'grade' => 7,
            ],
        ],
    ]);
    garuda_test_assert($masterSync['status'] === 200, 'sync_master must return 200');
    $linkAfterMaster = $model->findStudentLinkByParticipant('competition_participant', '11');
    $biAfterMaster = $model->fetchOne('SELECT status FROM buku_induk WHERE id_siswa = ?', [$idSiswa1]);
    $userAfterMaster = $model->fetchOne('SELECT active FROM users WHERE username = ?', ['TLT2026000001']);
    garuda_test_assert(
        (int) $linkAfterMaster['is_active'] === 1
        && (int) $biAfterMaster['status'] === 1
        && (int) $userAfterMaster['active'] === 1,
        'sync_master must never deactivate competition_participant'
    );

    // ------------------------------------------------------------------
    // 5. SSO Launch & Portal Rejection + Hooks Scope / Expiry Enforcement
    // ------------------------------------------------------------------
    $makeIonAuthStub = static function ($session): object {
        return new class($session) {
            private object $session;
            public function __construct(object $session)
            {
                $this->session = $session;
            }
            public function set_session(object $user): bool
            {
                $this->session->set_userdata(['user_id' => $user->id, 'username' => $user->username]);

                return true;
            }
            public function update_last_login($id): bool
            {
                return true;
            }
        };
    };

    $makeSessionWithDestroy = static function (array $initial = []): object {
        return new class($initial) extends GarudaTestSession {
            public bool $destroyed = false;
            public function sess_destroy(): void
            {
                $this->destroyed = true;
            }
        };
    };

    $beforeExpiryTs = (new DateTimeImmutable('2026-12-23 08:30:00', new DateTimeZone('Asia/Jakarta')))->getTimestamp();
    $afterExpiryTs = (new DateTimeImmutable('2026-12-23 12:05:00', new DateTimeZone('Asia/Jakarta')))->getTimestamp();

    $_GET = ['ticket' => str_repeat('t', 64)];
    $compSession = $makeSessionWithDestroy();
    $compClient = new Integration_client([
        'config' => $config,
        'http_transport' => static fn (): array => [
            'status' => 200,
            'body' => json_encode([
                'event_source' => 'competition_event',
                'workspace_event_id' => '1',
                'audience_type' => 'external_participant',
                'role' => 'student',
                'participant_type' => 'competition_participant',
                'workspace_participant_id' => '11',
                'participant_code' => 'TLT2026000001',
            ]),
        ],
    ]);
    $sso = new Sso([
        'integration_model' => $model,
        'integration_client' => $compClient,
        'config' => $config,
        'session' => $compSession,
        'ion_auth_model' => $makeIonAuthStub($compSession),
    ]);
    $sso->setTestMode(true)->setNowTimestamp($beforeExpiryTs);
    $ok = $sso->launch();
    garuda_test_assert($ok === true && ($sso->getLastResult()['redirect'] ?? '') === 'siswa/konfirmasi/' . $idJadwal1, 'SSO launch for competition_participant must redirect to siswa/konfirmasi/{id_jadwal}');
    garuda_test_assert($compSession->userdata('cbt_sso_is_temporary') === true, 'SSO session must mark cbt_sso_is_temporary = true');

    // Expired SSO launch -> 403
    $sso->setNowTimestamp($afterExpiryTs);
    $expiredLaunch = $sso->launch();
    garuda_test_assert($expiredLaunch === false && ($sso->getLastResult()['status'] ?? 0) === 403, 'Expired competition SSO launch must return 403');

    // Portal launch must reject competition_participant while allowing teacher
    $portalCompSession = $makeSessionWithDestroy();
    $portalCompClient = new Integration_client([
        'config' => $config,
        'http_transport' => static fn (): array => [
            'status' => 200,
            'body' => json_encode([
                'event_source' => 'portal_lms',
                'workspace_event_id' => 'portal_lms',
                'role' => 'student',
                'participant_type' => 'competition_participant',
                'workspace_participant_id' => '11',
                'participant_code' => 'TLT2026000001',
            ]),
        ],
    ]);
    $ssoPortalComp = new Sso([
        'integration_model' => $model,
        'integration_client' => $portalCompClient,
        'config' => $config,
        'session' => $portalCompSession,
        'ion_auth_model' => $makeIonAuthStub($portalCompSession),
    ]);
    $ssoPortalComp->setTestMode(true);
    garuda_test_assert($ssoPortalComp->launch() === false && ($ssoPortalComp->getLastResult()['status'] ?? 0) === 403, 'launchPortal must reject competition_participant with 403');

    $portalTeacherSession = $makeSessionWithDestroy();
    $portalTeacherClient = new Integration_client([
        'config' => $config,
        'http_transport' => static fn (): array => [
            'status' => 200,
            'body' => json_encode([
                'event_source' => 'portal_cbt',
                'workspace_event_id' => 'portal_cbt',
                'role' => 'teacher',
                'teacher_identifier' => '198501012010011001',
            ]),
        ],
    ]);
    $ssoPortalTeacher = new Sso([
        'integration_model' => $model,
        'integration_client' => $portalTeacherClient,
        'config' => $config,
        'session' => $portalTeacherSession,
        'ion_auth_model' => $makeIonAuthStub($portalTeacherSession),
    ]);
    $ssoPortalTeacher->setTestMode(true);
    garuda_test_assert($ssoPortalTeacher->launch() === true, 'launchPortal for teacher must remain allowed');

    // Hook enforcement for temporary student
    $compUserId = (int) $compSession->userdata('user_id');
    $runHook = static function (string $class, string $method, array $segments, int $nowTs, object $sess) use ($pdo, $compUserId): array {
        $ci = new stdClass();
        $ci->ion_auth = new GarudaTestIonAuth(true, false, ['siswa']);
        $ci->session = $sess;
        $ci->router = (object) ['class' => $class, 'method' => $method];
        $ci->uri = (object) ['segment_array' => static fn (): array => $segments];

        $hooks = new Integration_hooks();
        $hooks->setTestMode(true)->setTestContext($pdo, [
            'ci' => $ci,
            'now_timestamp' => $nowTs,
            'class' => $class,
            'method' => $method,
            'segments' => $segments,
        ]);
        $allowed = $hooks->post_controller_constructor();

        return ['allowed' => $allowed, 'response' => $hooks->getLastResponse(), 'destroyed' => $sess->destroyed];
    };

    $s1 = $makeSessionWithDestroy(['user_id' => $compUserId, 'cbt_sso_active' => true, 'cbt_sso_mode' => 'cbt']);
    $allowKonfirmasi = $runHook('siswa', 'konfirmasi', [1 => 'siswa', 2 => 'konfirmasi', 3 => (string) $idJadwal1], $beforeExpiryTs, $s1);
    garuda_test_assert($allowKonfirmasi['allowed'] === true, 'Temporary student must be allowed on siswa/konfirmasi/{allowed_jadwal}');

    $s2 = $makeSessionWithDestroy(['user_id' => $compUserId, 'cbt_sso_active' => true, 'cbt_sso_mode' => 'cbt']);
    $blockDash = $runHook('dashboard', 'index', [1 => 'dashboard', 2 => 'index'], $beforeExpiryTs, $s2);
    garuda_test_assert($blockDash['allowed'] === false && ($blockDash['response']['status'] ?? 0) === 403, 'Temporary student must be blocked from dashboard');

    $s3 = $makeSessionWithDestroy(['user_id' => $compUserId, 'cbt_sso_active' => true, 'cbt_sso_mode' => 'cbt']);
    $blockCbtList = $runHook('siswa', 'cbt', [1 => 'siswa', 2 => 'cbt'], $beforeExpiryTs, $s3);
    garuda_test_assert($blockCbtList['allowed'] === false && ($blockCbtList['response']['status'] ?? 0) === 403, 'Temporary student must be blocked from siswa/cbt');

    $s4 = $makeSessionWithDestroy(['user_id' => $compUserId, 'cbt_sso_active' => true, 'cbt_sso_mode' => 'cbt']);
    $blockExpired = $runHook('siswa', 'konfirmasi', [1 => 'siswa', 2 => 'konfirmasi', 3 => (string) $idJadwal1], $afterExpiryTs, $s4);
    garuda_test_assert(
        $blockExpired['allowed'] === false
        && ($blockExpired['response']['status'] ?? 0) === 403
        && $blockExpired['destroyed'] === true,
        'Expired temporary student must receive 403 and have session destroyed'
    );

    // ------------------------------------------------------------------
    // 6. Multi-event safe deactivate_event
    // ------------------------------------------------------------------
    $deact1 = $callApi('POST', '/integration_api/deactivate_event', [
        'event_source' => 'competition_event',
        'workspace_event_id' => '1',
    ]);
    garuda_test_assert($deact1['status'] === 200 && (int) $deact1['json']['deactivated_events'] === 1, 'Deactivating event 1 must succeed');

    $linkMid = $model->findStudentLinkByParticipant('competition_participant', '11');
    $biMid = $model->fetchOne('SELECT status FROM buku_induk WHERE id_siswa = ?', [$idSiswa1]);
    garuda_test_assert(
        (int) $linkMid['is_active'] === 1 && (int) $biMid['status'] === 1,
        'Participant still enrolled in event 2 must remain active when event 1 closes'
    );

    $scopeMid = $model->getAllowedScheduleIdsForStudentUser($compUserId);
    garuda_test_assert(
        ! in_array($idJadwal1, $scopeMid['allowed_jadwal_ids'], true)
        && in_array($idJadwal2, $scopeMid['allowed_jadwal_ids'], true),
        'Deactivated competition jadwal must be removed from allowed_jadwal_ids'
    );

    $deact2 = $callApi('POST', '/integration_api/deactivate_event', [
        'event_source' => 'competition_event',
        'workspace_event_id' => '2',
    ]);
    garuda_test_assert(
        $deact2['status'] === 200
        && (int) $deact2['json']['deactivated_events'] === 1
        && (int) $deact2['json']['deactivated_temporary_students'] === 1,
        'Deactivating final event must deactivate temporary student'
    );

    $linkFinal = $model->findStudentLinkByParticipant('competition_participant', '11');
    $biFinal = $model->fetchOne('SELECT status FROM buku_induk WHERE id_siswa = ?', [$idSiswa1]);
    $userFinal = $model->fetchOne('SELECT active FROM users WHERE username = ?', ['TLT2026000001']);
    garuda_test_assert(
        (int) $linkFinal['is_active'] === 0
        && (int) $biFinal['status'] === 4
        && (int) $userFinal['active'] === 0,
        'Temporary student must be deactivated (is_active=0, users.active=0, buku_induk.status=4) once no active competition remains'
    );

    echo "[PASS] ExternalCompetitionIntegrationTest" . PHP_EOL;
})();
