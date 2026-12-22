<?php

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once APPPATH . 'controllers' . DIRECTORY_SEPARATOR . 'Integration_api.php';
require_once APPPATH . 'controllers' . DIRECTORY_SEPARATOR . 'Sso.php';

(static function (): void {
    $pdo = garuda_test_create_sqlite_db();
    $model = new Integration_model($pdo);

    $key = 'ws-ppdb-key';
    $secret = 'garuda-ppdb-hmac-secret-1234567890';
    $config = [
        'workspace_url' => 'https://workspace.example.test',
        'integration_key' => $key,
        'hmac_secret' => $secret,
        'hmac_secrets' => [$key => $secret],
        'allowed_ips' => ['127.0.0.1'],
        'hmac_tolerance_seconds' => 300,
        'http_timeout_seconds' => 5,
        'verify_ssl' => true,
        'enabled_event_sources' => ['exam_schedule', 'competition_event', 'ppdb_selection'],
        'enabled_audience_types' => ['internal_student', 'external_participant'],
        'enabled_participant_types' => ['student', 'competition_participant', 'ppdb_applicant'],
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

    // 1. Seed regular student
    $regularSync = $callApi('POST', '/integration_api/sync_event', [
        'event_source' => 'exam_schedule',
        'workspace_event_id' => '900',
        'audience_type' => 'internal_student',
        'exam_type' => 'ASAS',
        'academic_year' => '2026/2027',
        'semester' => 'ganjil',
        'event' => [
            'title' => 'ASAS Bahasa Indonesia',
            'subject_name' => 'Bahasa Indonesia',
            'subject_code' => 'BIN',
            'exam_date' => '2026-12-10',
            'starts_at' => '07:30:00',
            'ends_at' => '09:00:00',
            'duration_minutes' => 90,
            'require_token' => true,
        ],
        'teachers' => [
            ['workspace_user_id' => 25, 'nip_nik' => '198602022011011002', 'name' => 'Guru Bahasa'],
        ],
        'participants' => [
            [
                'participant_type' => 'student',
                'workspace_participant_id' => '801',
                'participant_code' => '0099112244',
                'nis' => '24099',
                'name' => 'Siswa Aktif',
                'group_label' => '7A',
                'grade' => 7,
            ],
        ],
    ]);
    garuda_test_assert($regularSync['status'] === 200, 'Regular exam_schedule sync must succeed');

    // 2. Reject mismatched pairings & sync_master contamination
    $badAudience = $callApi('POST', '/integration_api/sync_event', [
        'event_source' => 'ppdb_selection',
        'workspace_event_id' => 'bad-1',
        'audience_type' => 'internal_student',
        'exam_type' => 'PPDB',
        'academic_year' => '2026/2027',
        'semester' => 'ganjil',
        'event' => ['title' => 'Bad Audience'],
        'teachers' => [],
        'participants' => [],
    ]);
    garuda_test_assert(
        $badAudience['status'] === 422 && ($badAudience['json']['code'] ?? '') === 'unsupported_audience_type',
        'ppdb_selection with internal_student must return 422'
    );

    $badCrossParticipant = $callApi('POST', '/integration_api/sync_event', [
        'event_source' => 'ppdb_selection',
        'workspace_event_id' => 'bad-2',
        'audience_type' => 'external_participant',
        'exam_type' => 'PPDB',
        'academic_year' => '2026/2027',
        'semester' => 'ganjil',
        'event' => ['title' => 'Bad Participant Type'],
        'teachers' => [],
        'participants' => [
            [
                'participant_type' => 'competition_participant',
                'workspace_participant_id' => '1',
                'participant_code' => 'TLT2026000001',
                'name' => 'Peserta Salah Tipe',
                'grade' => 6,
            ],
        ],
    ]);
    garuda_test_assert(
        $badCrossParticipant['status'] === 422 && ($badCrossParticipant['json']['code'] ?? '') === 'unsupported_participant_type',
        'ppdb_selection must reject competition_participant'
    );

    $badCode = $callApi('POST', '/integration_api/sync_event', [
        'event_source' => 'ppdb_selection',
        'workspace_event_id' => 'bad-3',
        'audience_type' => 'external_participant',
        'exam_type' => 'PPDB',
        'academic_year' => '2026/2027',
        'semester' => 'ganjil',
        'event' => ['title' => 'Bad Code'],
        'teachers' => [],
        'participants' => [
            [
                'participant_type' => 'ppdb_applicant',
                'workspace_participant_id' => '10',
                'participant_code' => '0099112255',
                'name' => 'Kode Numerik',
                'grade' => 6,
            ],
        ],
    ]);
    garuda_test_assert(
        $badCode['status'] === 422 && ($badCode['json']['code'] ?? '') === 'invalid_participant_code',
        'ppdb_applicant must reject numeric-only participant_code'
    );

    $syncMasterReject = $callApi('POST', '/integration_api/sync_master', [
        'academic_year' => '2026/2027',
        'semester' => 'ganjil',
        'students' => [
            [
                'participant_type' => 'ppdb_applicant',
                'workspace_participant_id' => '10',
                'participant_code' => 'PPDB2026000010',
                'name' => 'Calon Siswa',
                'grade' => 6,
            ],
        ],
    ]);
    garuda_test_assert(
        $syncMasterReject['status'] === 422 && ($syncMasterReject['json']['code'] ?? '') === 'unsupported_participant_type',
        'sync_master must reject ppdb_applicant'
    );

    // 3. Sync valid ppdb_selection event
    $ppdbSync = $callApi('POST', '/integration_api/sync_event', [
        'event_source' => 'ppdb_selection',
        'workspace_event_id' => '77',
        'audience_type' => 'external_participant',
        'exam_type' => 'PPDB',
        'academic_year' => '2026/2027',
        'semester' => 'ganjil',
        'event' => [
            'title' => 'Tes Akademik Reguler PPDB',
            'subject_name' => 'Tes Potensi Akademik',
            'subject_code' => 'TPA',
            'virtual_class_label' => 'REG-AKAD-2026',
            'exam_date' => '2026-12-23',
            'starts_at' => '08:00:00',
            'ends_at' => '10:00:00',
            'access_expires_at' => '2026-12-23 12:00:00',
            'duration_minutes' => 90,
            'require_token' => false,
        ],
        'teachers' => [
            ['workspace_user_id' => 25, 'nip_nik' => '198602022011011002', 'name' => 'Guru Bahasa'],
        ],
        'participants' => [
            [
                'participant_type' => 'ppdb_applicant',
                'workspace_participant_id' => '55',
                'participant_code' => 'PPDB2026000055',
                'name' => 'Alya Pendaftar',
                'grade' => 6,
            ],
        ],
    ]);
    garuda_test_assert($ppdbSync['status'] === 200, 'Valid ppdb_selection sync must return 200');

    $idJadwalPpdb = (int) ($ppdbSync['json']['id_jadwal'] ?? 0);
    garuda_test_assert($idJadwalPpdb > 0, 'ppdb_selection sync must return id_jadwal');

    $mapelRow = $model->fetchOne('SELECT nama_mapel, kode FROM master_mapel WHERE nama_mapel LIKE ? LIMIT 1', ['PPDB -%']);
    garuda_test_assert($mapelRow !== null && str_starts_with((string) $mapelRow['kode'], 'PPDB-'), 'PPDB subject must be prefixed with PPDB - and PPDB-');

    $kelasRow = $model->fetchOne('SELECT nama_kelas FROM master_kelas WHERE nama_kelas LIKE ? LIMIT 1', ['PPDB-%']);
    garuda_test_assert($kelasRow !== null, 'PPDB virtual class must be prefixed with PPDB-');

    $linkRow = $model->findStudentLinkByParticipant('ppdb_applicant', '55');
    garuda_test_assert(
        $linkRow !== null && (int) $linkRow['is_temporary'] === 1 && (int) $linkRow['is_active'] === 1,
        'ppdb_applicant must be stored as temporary active link'
    );
    $idSiswaPpdb = (int) $linkRow['id_siswa'];

    // Ensure regular student is untouched
    $regLink = $model->findStudentLinkByParticipant('student', '801');
    garuda_test_assert($regLink !== null && (int) $regLink['is_temporary'] === 0 && (int) $regLink['is_active'] === 1, 'Regular student must remain untouched');

    // 4. SSO launch, expiry, and portal rejection
    $makeIonAuthStub = static function (object $session): object {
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

    $beforeExpiryTs = (new DateTimeImmutable('2026-12-23 08:30:00', new DateTimeZone('Asia/Jakarta')))->getTimestamp();
    $afterExpiryTs = (new DateTimeImmutable('2026-12-23 12:05:00', new DateTimeZone('Asia/Jakarta')))->getTimestamp();

    $_GET = ['ticket' => str_repeat('p', 64)];
    $ppdbSession = new GarudaTestSession();
    $ppdbClient = new Integration_client([
        'config' => $config,
        'http_transport' => static fn (): array => [
            'status' => 200,
            'body' => json_encode([
                'event_source' => 'ppdb_selection',
                'workspace_event_id' => '77',
                'audience_type' => 'external_participant',
                'role' => 'student',
                'participant_type' => 'ppdb_applicant',
                'workspace_participant_id' => '55',
                'participant_code' => 'PPDB2026000055',
            ]),
        ],
    ]);
    $sso = new Sso([
        'integration_model' => $model,
        'integration_client' => $ppdbClient,
        'config' => $config,
        'session' => $ppdbSession,
        'ion_auth_model' => $makeIonAuthStub($ppdbSession),
    ]);
    $sso->setTestMode(true)->setNowTimestamp($beforeExpiryTs);
    garuda_test_assert(
        $sso->launch() === true && ($sso->getLastResult()['redirect'] ?? '') === 'siswa/konfirmasi/' . $idJadwalPpdb,
        'SSO launch for ppdb_applicant must redirect to siswa/konfirmasi/{id_jadwal}'
    );
    garuda_test_assert($ppdbSession->userdata('cbt_sso_is_temporary') === true, 'SSO session must set cbt_sso_is_temporary = true');

    $sso->setNowTimestamp($afterExpiryTs);
    garuda_test_assert(
        $sso->launch() === false && ($sso->getLastResult()['status'] ?? 0) === 403,
        'Expired PPDB SSO launch must return 403'
    );

    // Portal launch must reject ppdb_applicant
    $portalSession = new GarudaTestSession();
    $portalClient = new Integration_client([
        'config' => $config,
        'http_transport' => static fn (): array => [
            'status' => 200,
            'body' => json_encode([
                'event_source' => 'portal_cbt',
                'workspace_event_id' => 'portal_cbt',
                'role' => 'student',
                'participant_type' => 'ppdb_applicant',
                'workspace_participant_id' => '55',
                'participant_code' => 'PPDB2026000055',
            ]),
        ],
    ]);
    $ssoPortal = new Sso([
        'integration_model' => $model,
        'integration_client' => $portalClient,
        'config' => $config,
        'session' => $portalSession,
        'ion_auth_model' => $makeIonAuthStub($portalSession),
    ]);
    $ssoPortal->setTestMode(true);
    garuda_test_assert(
        $ssoPortal->launch() === false && ($ssoPortal->getLastResult()['status'] ?? 0) === 403,
        'launchPortal must reject ppdb_applicant with 403'
    );

    // 5. Deactivate event closes temporary ppdb_applicant safely
    $deact = $callApi('POST', '/integration_api/deactivate_event', [
        'event_source' => 'ppdb_selection',
        'workspace_event_id' => '77',
    ]);
    garuda_test_assert(
        $deact['status'] === 200
        && (int) $deact['json']['deactivated_events'] === 1
        && (int) $deact['json']['deactivated_temporary_students'] === 1,
        'Deactivating final ppdb_selection event must deactivate temporary applicant'
    );

    $biFinal = $model->fetchOne('SELECT status FROM buku_induk WHERE id_siswa = ?', [$idSiswaPpdb]);
    $userFinal = $model->fetchOne('SELECT active FROM users WHERE username = ?', ['PPDB2026000055']);
    garuda_test_assert(
        (int) $biFinal['status'] === 4 && (int) $userFinal['active'] === 0,
        'Deactivated ppdb_applicant must have buku_induk.status=4 and users.active=0'
    );

    echo "[PASS] PpdbSelectionIntegrationTest" . PHP_EOL;
})();
