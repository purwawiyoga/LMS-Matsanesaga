<?php

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once APPPATH . 'controllers' . DIRECTORY_SEPARATOR . 'Integration_api.php';

(static function (): void {
    $pdo = garuda_test_create_sqlite_db();
    $model = new Integration_model($pdo);

    $key = 'ws-cbt-key';
    $secret = 'garuda-test-hmac-secret-999999999';
    $outboxTransportCalls = [];
    $outboxShouldSucceed = true;

    $config = [
        'workspace_url' => 'https://workspace.example.test',
        'integration_key' => $key,
        'hmac_secret' => $secret,
        'hmac_secrets' => [$key => $secret],
        'allowed_ips' => ['127.0.0.1'],
        'hmac_tolerance_seconds' => 300,
        'http_timeout_seconds' => 5,
        'verify_ssl' => true,
        'enabled_event_sources' => ['exam_schedule'],
        'enabled_audience_types' => ['internal_student'],
        'enabled_participant_types' => ['student'],
    ];

    $signer = new Integration_client(['config' => $config, 'db' => $pdo]);

    $api = new Integration_api([
        'db' => $pdo,
        'config' => $config,
        'test_mode' => true,
        'http_transport' => static function ($method, $url, $headers, $rawBody, $timeout) use (&$outboxTransportCalls, &$outboxShouldSucceed): array {
            $outboxTransportCalls[] = compact('method', 'url', 'headers', 'rawBody', 'timeout');
            if (! $outboxShouldSucceed) {
                return [
                    'status' => 503,
                    'body' => json_encode(['status' => 'error', 'message' => 'Upstream unavailable']),
                    'error' => 'HTTP 503',
                ];
            }

            return [
                'status' => 200,
                'body' => json_encode(['status' => 'ok', 'accepted' => true]),
            ];
        },
    ]);

    $callApi = static function (string $method, string $path, ?array $payload = null, ?array $overrideHeaders = null, ?string $remoteAddr = '127.0.0.1') use ($api, $signer, $key): array {
        $rawBody = $payload !== null ? (string) json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : '';
        $headers = $overrideHeaders ?? $signer->signHeaders($method, $path, $rawBody, $key);
        $server = [
            'REQUEST_METHOD' => strtoupper($method),
            'REQUEST_URI' => $path,
            'REMOTE_ADDR' => $remoteAddr,
        ];

        $api->setRequestContext($server, $rawBody, $headers);
        $action = ltrim((string) basename($path), '/');
        $response = $api->{$action}();
        garuda_test_assert(is_array($response), "API method {$action} must return response array in test_mode");
        garuda_test_assert(
            str_contains($response['headers']['Cache-Control'] ?? '', 'no-store')
            && str_contains($response['headers']['Cache-Control'] ?? '', 'private'),
            "Endpoint {$path} must set Cache-Control: private, no-store, max-age=0"
        );

        return $response;
    };

    // 1. HMAC rejection & replay protection
    $missingAuth = $callApi('GET', '/integration_api/health', null, []);
    garuda_test_assert($missingAuth['status'] === 401 && ($missingAuth['json']['code'] ?? '') === 'missing_hmac_headers', 'Missing HMAC headers must return 401');

    $disallowedIp = $callApi('GET', '/integration_api/health', null, null, '10.20.30.40');
    garuda_test_assert($disallowedIp['status'] === 403 && ($disallowedIp['json']['code'] ?? '') === 'ip_not_allowed', 'Disallowed IP must return 403');

    $replayHeaders = $signer->signHeaders('GET', '/integration_api/health', '', $key);
    $firstHealth = $callApi('GET', '/integration_api/health', null, $replayHeaders);
    garuda_test_assert($firstHealth['status'] === 200 && ($firstHealth['json']['status'] ?? '') === 'ok', 'Valid health request must return 200');

    $replayedHealth = $callApi('GET', '/integration_api/health', null, $replayHeaders);
    garuda_test_assert($replayedHealth['status'] === 409 && ($replayedHealth['json']['code'] ?? '') === 'nonce_replayed', 'Replayed nonce must return 409');

    // 2. Unsupported participant_type & event_source -> 422
    $unsupportedParticipant = $callApi('POST', '/integration_api/sync_event', [
        'event_source' => 'exam_schedule',
        'workspace_event_id' => '99',
        'audience_type' => 'internal_student',
        'exam_type' => 'ASAS',
        'academic_year' => '2026/2027',
        'semester' => 'ganjil',
        'event' => ['title' => 'Test'],
        'teachers' => [],
        'participants' => [
            [
                'participant_type' => 'ppdb_applicant',
                'workspace_participant_id' => '999',
                'participant_code' => 'EXT-PPDB-001',
                'name' => 'Calon PPDB',
                'group_label' => 'PPDB',
                'grade' => 7,
            ],
        ],
    ]);
    garuda_test_assert(
        $unsupportedParticipant['status'] === 422 && ($unsupportedParticipant['json']['code'] ?? '') === 'unsupported_participant_type',
        'Unsupported participant_type must return 422'
    );

    $unsupportedSource = $callApi('POST', '/integration_api/sync_event', [
        'event_source' => 'competition_event',
        'workspace_event_id' => '99',
        'audience_type' => 'internal_student',
        'exam_type' => 'ASAS',
        'academic_year' => '2026/2027',
        'semester' => 'ganjil',
        'event' => ['title' => 'Test'],
        'teachers' => [],
        'participants' => [],
    ]);
    garuda_test_assert(
        $unsupportedSource['status'] === 422 && ($unsupportedSource['json']['code'] ?? '') === 'unsupported_event_source',
        'Unsupported event_source must return 422'
    );

    // 3. Term mismatch -> 422 with garuda_active_term
    $termMismatch = $callApi('POST', '/integration_api/sync_event', [
        'event_source' => 'exam_schedule',
        'workspace_event_id' => '42',
        'audience_type' => 'internal_student',
        'exam_type' => 'ASAS',
        'academic_year' => '2025/2026',
        'semester' => 'genap',
        'event' => ['title' => 'ASAS Matematika'],
        'teachers' => [],
        'participants' => [],
    ]);
    garuda_test_assert(
        $termMismatch['status'] === 422
        && ($termMismatch['json']['code'] ?? '') === 'term_mismatch'
        && ($termMismatch['json']['garuda_active_term']['tahun'] ?? '') === '2026/2027',
        'Term mismatch must return 422 with garuda_active_term'
    );

    // 4. Initial sync_event -> creates bank, jadwal, sesi_siswa, nomor_peserta, string bank_kelas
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
            [
                'workspace_user_id' => 16,
                'nip_nik' => '198802022015012001',
                'name' => 'Siti Guru, S.Pd',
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

    $sync1 = $callApi('POST', '/integration_api/sync_event', $syncPayload);
    garuda_test_assert($sync1['status'] === 200 && ($sync1['json']['status'] ?? '') === 'ok', 'First sync_event must succeed');
    $idBank = (int) $sync1['json']['id_bank'];
    $idJadwal = (int) $sync1['json']['id_jadwal'];
    garuda_test_assert($idBank > 0 && $idJadwal > 0, 'sync_event must return id_bank and id_jadwal');
    garuda_test_assert((int) $sync1['json']['synced_teachers'] === 2 && (int) $sync1['json']['synced_students'] === 2, 'Synced counts must match 2 teachers and 2 students');

    $bankRow = $model->fetchOne('SELECT * FROM cbt_bank_soal WHERE id_bank = ?', [$idBank]);
    garuda_test_assert($bankRow !== null && (int) $bankRow['status'] === 0, 'New bank shell must default to status=0');
    $decodedBankKelas = unserialize((string) $bankRow['bank_kelas']);
    garuda_test_assert(
        is_array($decodedBankKelas) && isset($decodedBankKelas[0]['kelas_id']) && is_string($decodedBankKelas[0]['kelas_id']),
        'bank_kelas must serialize kelas_id strictly as strings'
    );

    $siswa1 = $model->fetchOne('SELECT id_siswa FROM master_siswa WHERE nisn = ?', ['0091234567']);
    $siswa2 = $model->fetchOne('SELECT id_siswa FROM master_siswa WHERE nisn = ?', ['4399887766']);
    garuda_test_assert($siswa1 !== null && $siswa2 !== null, 'Both students must be created in master_siswa');

    $bukuInduk1 = $model->fetchOne('SELECT id_siswa, uid, status FROM buku_induk WHERE id_siswa = ?', [(int) $siswa1['id_siswa']]);
    $bukuInduk2 = $model->fetchOne('SELECT id_siswa, uid, status FROM buku_induk WHERE id_siswa = ?', [(int) $siswa2['id_siswa']]);
    garuda_test_assert(
        $bukuInduk1 !== null && trim((string) $bukuInduk1['uid']) !== '' && (int) $bukuInduk1['status'] === 1
        && $bukuInduk2 !== null && trim((string) $bukuInduk2['uid']) !== '' && (int) $bukuInduk2['status'] === 1,
        'sync_event must provision active buku_induk rows (status=1) with non-empty uid'
    );

    $sesiSiswa1 = $model->fetchOne('SELECT * FROM cbt_sesi_siswa WHERE siswa_id = ?', [(int) $siswa1['id_siswa']]);
    $nomor1 = $model->fetchOne('SELECT * FROM cbt_nomor_peserta WHERE id_siswa = ? AND id_tp = 1 AND id_smt = 1', [(int) $siswa1['id_siswa']]);
    garuda_test_assert($sesiSiswa1 !== null && $nomor1 !== null, 'cbt_sesi_siswa and cbt_nomor_peserta must be provisioned for synced students');

    $kelasAgama = $model->fetchOne('SELECT jumlah_siswa FROM master_kelas WHERE id_tp = 1 AND id_smt = 1 AND nama_kelas = ?', ['7 AGAMA']);
    $kelasAgamaList = ($kelasAgama !== null && is_string($kelasAgama['jumlah_siswa'])) ? @unserialize($kelasAgama['jumlah_siswa']) : false;
    garuda_test_assert(
        is_array($kelasAgamaList) && in_array(['id' => (string) $siswa1['id_siswa']], $kelasAgamaList, true),
        'sync_event must populate master_kelas.jumlah_siswa with serialized student IDs'
    );

    // Populate questions in cbt_soal and activate bank & schedule, then verify second sync_event NEVER overwrites them
    $model->insertRow('cbt_soal', [
        'bank_id' => $idBank,
        'mapel_id' => (int) $bankRow['bank_mapel_id'],
        'jenis' => 1,
        'nomor_soal' => 1,
        'soal' => '<p>Berapakah 2 + 2?</p>',
        'jawaban' => 'A',
        'tampilkan' => 1,
        'deskripsi' => '',
    ]);
    $model->execute('UPDATE cbt_bank_soal SET jml_soal = 1, tampil_pg = 1, bobot_pg = 100, status = 1, status_soal = 1 WHERE id_bank = ?', [$idBank]);
    $model->execute('UPDATE cbt_jadwal SET status = 1 WHERE id_jadwal = ?', [$idJadwal]);

    // Record an attempt for student #2 before revoking student #2
    $attempt2 = $model->getOrCreateActiveAttempt($idJadwal, (int) $siswa2['id_siswa']);
    garuda_test_assert(! empty($attempt2['attempt_id']), 'Attempt for student 2 must exist before revocation');

    // 5. Second sync_event: idempotent shell + revokes teacher #2 and student #2 while preserving cbt_soal & attempt history
    $syncPayloadRevoke = $syncPayload;
    $syncPayloadRevoke['teachers'] = [$syncPayload['teachers'][0]];
    $syncPayloadRevoke['participants'] = [$syncPayload['participants'][0]];

    $sync2 = $callApi('POST', '/integration_api/sync_event', $syncPayloadRevoke);
    garuda_test_assert($sync2['status'] === 200, 'Second sync_event must succeed');
    garuda_test_assert((int) $sync2['json']['id_bank'] === $idBank && (int) $sync2['json']['id_jadwal'] === $idJadwal, 'Repeated sync_event must reuse same id_bank and id_jadwal');
    garuda_test_assert((int) $sync2['json']['revoked_teachers'] === 1 && (int) $sync2['json']['revoked_students'] === 1, 'Removed teacher and student must be counted as revoked');

    $soalRow = $model->fetchOne('SELECT * FROM cbt_soal WHERE bank_id = ?', [$idBank]);
    $bankAfter = $model->fetchOne('SELECT jml_soal, tampil_pg, bobot_pg, status FROM cbt_bank_soal WHERE id_bank = ?', [$idBank]);
    garuda_test_assert($soalRow !== null && str_contains((string) $soalRow['soal'], '2 + 2'), 'Existing cbt_soal questions must NEVER be overwritten');
    garuda_test_assert((int) $bankAfter['jml_soal'] === 1 && (int) $bankAfter['status'] === 1, 'Existing bank question counts and active status must NEVER be overwritten');

    $revokedStudentUser = $model->fetchOne('SELECT active FROM users WHERE username = ?', ['4399887766']);
    $revokedTeacherLink = $model->fetchOne('SELECT id_user, is_active FROM integration_teacher_links WHERE workspace_user_id = 16');
    $revokedTeacherUser = $model->fetchOne('SELECT active FROM users WHERE id = ?', [(int) $revokedTeacherLink['id_user']]);
    garuda_test_assert($revokedStudentUser !== null && (int) $revokedStudentUser['active'] === 0, 'Removed student users.active must be set to 0');
    garuda_test_assert((int) $revokedTeacherLink['is_active'] === 0 && (int) $revokedTeacherUser['active'] === 0, 'Removed teacher users.active must be set to 0');

    $preservedAttempt = $model->fetchOne('SELECT * FROM integration_cbt_attempts WHERE attempt_id = ?', [(string) $attempt2['attempt_id']]);
    garuda_test_assert($preservedAttempt !== null, 'Revoked student attempt history must be preserved');

    // 6. Health & retry_outbox endpoints
    $attemptIdOutbox = $model->generateUuidV4();
    $model->enqueueOutbox($attemptIdOutbox, 1, [
        'attempt_id' => $attemptIdOutbox,
        'event_source' => 'exam_schedule',
        'workspace_event_id' => '42',
        'participant_type' => 'student',
        'workspace_participant_id' => '101',
        'scores' => ['total' => 95.0],
    ]);

    $healthResp = $callApi('GET', '/integration_api/health');
    garuda_test_assert(
        $healthResp['status'] === 200
        && ($healthResp['json']['php_version'] ?? '') === PHP_VERSION
        && (int) ($healthResp['json']['outbox_pending'] ?? 0) === 1
        && ($healthResp['json']['active_term']['tahun'] ?? '') === '2026/2027'
        && ! empty($healthResp['json']['server_time_utc']),
        'Health endpoint must report php_version, active_term, outbox counts, and server_time_utc'
    );

    // Simulate failed delivery first, then forced retry success
    $outboxShouldSucceed = false;
    $retryFail = $callApi('POST', '/integration_api/retry_outbox', ['force' => true, 'attempt_id' => $attemptIdOutbox]);
    garuda_test_assert(
        $retryFail['status'] === 200 && (int) $retryFail['json']['processed'] === 1 && (int) $retryFail['json']['failed'] === 1,
        'retry_outbox must record failed attempt when upstream fails'
    );

    $outboxShouldSucceed = true;
    $retryOk = $callApi('POST', '/integration_api/retry_outbox', ['force' => true, 'attempt_id' => $attemptIdOutbox]);
    garuda_test_assert(
        $retryOk['status'] === 200 && (int) $retryOk['json']['processed'] === 1 && (int) $retryOk['json']['sent'] === 1,
        'retry_outbox with force=true must deliver failed outbox row when upstream recovers'
    );
    garuda_test_assert(count($outboxTransportCalls) === 2, 'retry_outbox must invoke Integration_client::sendResult');

    // 7. Layer 1: sync_master endpoint (classes, subjects, teachers, students, fast unusable hash, term mismatch, Stage-1 allowlist, deactivation)
    $masterPayload = [
        'academic_year' => '2026/2027',
        'semester' => 'ganjil',
        'classes' => [
            ['group_label' => '7B', 'grade' => 7],
            ['group_label' => '8A', 'grade' => 8],
        ],
        'subjects' => [
            ['name' => 'Bahasa Indonesia', 'code' => 'BIN'],
            ['name' => 'IPA Terpadu', 'code' => 'IPA'],
        ],
        'teachers' => [
            [
                'workspace_user_id' => 21,
                'nip_nik' => '198801012015011009',
                'name' => 'Siti Aminah',
                'position_code' => 'wali_kelas',
                'position_label' => 'Wali Kelas',
                'homeroom_class_label' => '7B',
                'homeroom_class_grade' => 7,
                'teaching_assignments' => [
                    [
                        'subject_name' => 'Bahasa Indonesia',
                        'subject_code' => 'BIN',
                        'classes' => [
                            ['group_label' => '7B', 'grade' => 7],
                            ['group_label' => '8A', 'grade' => 8],
                        ],
                    ],
                ],
            ],
        ],
        'students' => [
            [
                'participant_type' => 'student',
                'workspace_participant_id' => '201',
                'participant_code' => '0011223344',
                'nis' => '25001',
                'name' => 'Bima Pratama',
                'group_label' => '7B',
                'grade' => 7,
            ],
            [
                'participant_type' => 'student',
                'workspace_participant_id' => '202',
                'participant_code' => '0055667788',
                'nis' => '25002',
                'name' => 'Citra Dewi',
                'group_label' => '8A',
                'grade' => 8,
            ],
        ],
        'timetables' => [
            [
                'group_label' => '7B',
                'grade' => 7,
                'kbm_jam_mulai' => '07:00',
                'kbm_jam_pel' => 40,
                'kbm_jml_mapel_hari' => 9,
                'istirahat' => [
                    ['ist' => '5', 'dur' => '15'],
                ],
                'slots' => [
                    ['id_hari' => 1, 'jam_ke' => 1, 'subject_name' => 'Bahasa Indonesia', 'subject_code' => 'BIN'],
                ],
            ],
        ],
    ];

    $masterTermMismatch = $callApi('POST', '/integration_api/sync_master', array_merge($masterPayload, ['semester' => 'genap']));
    garuda_test_assert($masterTermMismatch['status'] === 422 && ($masterTermMismatch['json']['code'] ?? '') === 'term_mismatch', 'sync_master must reject mismatched term with 422');

    $masterBadParticipant = $masterPayload;
    $masterBadParticipant['students'][0]['participant_type'] = 'ppdb_applicant';
    $masterBadResp = $callApi('POST', '/integration_api/sync_master', $masterBadParticipant);
    garuda_test_assert($masterBadResp['status'] === 422 && ($masterBadResp['json']['code'] ?? '') === 'unsupported_participant_type', 'sync_master must reject non-enabled participant_type with 422');

    $masterOk1 = $callApi('POST', '/integration_api/sync_master', $masterPayload);
    garuda_test_assert(
        $masterOk1['status'] === 200
        && ($masterOk1['json']['status'] ?? '') === 'ok'
        && (int) $masterOk1['json']['synced_classes'] === 2
        && (int) $masterOk1['json']['synced_subjects'] === 2
        && (int) $masterOk1['json']['synced_teachers'] === 1
        && (int) $masterOk1['json']['synced_students'] === 2
        && (int) ($masterOk1['json']['synced_timetables'] ?? 0) === 1
        && (int) ($masterOk1['json']['synced_timetable_slots'] ?? 0) === 1,
        'First sync_master must sync classes, subjects, teachers, students, and timetables'
    );

    $bimaUser = $model->fetchOne('SELECT password, active FROM users WHERE username = ?', ['0011223344']);
    garuda_test_assert(
        $bimaUser !== null
        && str_starts_with((string) $bimaUser['password'], '!SSO_DISABLED!')
        && password_verify('anything', (string) $bimaUser['password']) === false,
        'Synced SSO users must store locked !SSO_DISABLED! hash that cannot pass password_verify()'
    );

    $masterOk2 = $callApi('POST', '/integration_api/sync_master', $masterPayload);
    garuda_test_assert($masterOk2['status'] === 200, 'Repeated sync_master must be idempotent');
    $bimaCount = $model->fetchOne('SELECT COUNT(*) AS cnt FROM master_siswa WHERE nisn = ?', ['0011223344']);
    garuda_test_assert((int) $bimaCount['cnt'] === 1, 'Repeated sync_master must not duplicate master_siswa rows');

    $bimaRow = $model->fetchOne('SELECT id_siswa, uid FROM master_siswa WHERE nisn = ?', ['0011223344']);
    $kelas7B = $model->fetchOne('SELECT id_kelas, jumlah_siswa FROM master_kelas WHERE id_tp = 1 AND id_smt = 1 AND nama_kelas = ?', ['7B']);
    $kelas7BList = ($kelas7B !== null && is_string($kelas7B['jumlah_siswa'])) ? @unserialize($kelas7B['jumlah_siswa']) : false;
    garuda_test_assert(
        $bimaRow !== null && is_array($kelas7BList) && in_array(['id' => (string) $bimaRow['id_siswa']], $kelas7BList, true),
        'sync_master must populate master_kelas.jumlah_siswa with serialized student IDs'
    );

    $bimaBukuInduk = $model->fetchOne('SELECT id_siswa, uid, status FROM buku_induk WHERE id_siswa = ?', [(int) $bimaRow['id_siswa']]);
    garuda_test_assert(
        $bimaBukuInduk !== null
        && (int) $bimaBukuInduk['status'] === 1
        && (string) $bimaBukuInduk['uid'] === (string) $bimaRow['uid'],
        'sync_master must provision buku_induk row matching master_siswa.uid with status=1'
    );
    $kelasJoinCount = $model->fetchOne(
        'SELECT COUNT(*) AS cnt FROM kelas_siswa a JOIN master_siswa b ON b.id_siswa = a.id_siswa JOIN buku_induk i ON i.id_siswa = a.id_siswa AND i.status = 1 WHERE a.id_tp = 1 AND a.id_smt = 1 AND a.id_kelas = ?',
        [(int) $kelas7B['id_kelas']]
    );
    garuda_test_assert(
        $kelasJoinCount !== null && (int) $kelasJoinCount['cnt'] >= 1,
        'Kelas_model join query with buku_induk status=1 must include synced students'
    );

    // Deactivate student 202 (missing from active_workspace_student_ids) without deleting master_siswa
    $masterDeact = $masterPayload;
    $masterDeact['students'] = [$masterPayload['students'][0]];
    $masterDeact['deactivate_missing_students'] = true;
    $masterDeact['active_workspace_student_ids'] = ['101', '201'];
    $masterDeactResp = $callApi('POST', '/integration_api/sync_master', $masterDeact);
    garuda_test_assert(
        $masterDeactResp['status'] === 200 && (int) $masterDeactResp['json']['deactivated_students'] >= 1,
        'sync_master with deactivate_missing_students must deactivate removed students'
    );
    $citraSiswa = $model->fetchOne('SELECT id_siswa FROM master_siswa WHERE nisn = ?', ['0055667788']);
    $citraUser = $model->fetchOne('SELECT active FROM users WHERE username = ?', ['0055667788']);
    $citraLink = $model->fetchOne('SELECT is_active FROM integration_student_links WHERE workspace_participant_id = ?', ['202']);
    $citraBukuInduk = $model->fetchOne('SELECT status FROM buku_induk WHERE id_siswa = ?', [(int) $citraSiswa['id_siswa']]);
    garuda_test_assert(
        $citraSiswa !== null && $citraUser !== null && (int) $citraUser['active'] === 0 && (int) $citraLink['is_active'] === 0,
        'Deactivated student must keep master_siswa row while setting active=0 and is_active=0'
    );
    garuda_test_assert(
        $citraBukuInduk !== null && (int) $citraBukuInduk['status'] === 4,
        'Deactivated student must have buku_induk.status updated to 4 while preserving master_siswa row'
    );

    // Verify jabatan_guru and master_kelas.guru_id synced from sync_master
    $sitiGuru = $model->fetchOne('SELECT id_guru FROM master_guru WHERE nip = ?', ['198801012015011009']);
    garuda_test_assert($sitiGuru !== null, 'Teacher Siti Aminah must exist in master_guru');
    $sitiJabatan = $model->fetchOne(
        'SELECT * FROM jabatan_guru WHERE id_jabatan_guru = ?',
        [((int) $sitiGuru['id_guru']) . '11']
    );
    $kelas7BAfter = $model->fetchOne('SELECT id_kelas, guru_id FROM master_kelas WHERE id_tp = 1 AND id_smt = 1 AND nama_kelas = ?', ['7B']);
    $kelas8AAfter = $model->fetchOne('SELECT id_kelas FROM master_kelas WHERE id_tp = 1 AND id_smt = 1 AND nama_kelas = ?', ['8A']);
    garuda_test_assert(
        $sitiJabatan !== null
        && (int) $sitiJabatan['id_jabatan'] === 4
        && (int) $sitiJabatan['id_kelas'] === (int) $kelas7BAfter['id_kelas'],
        'sync_master must populate jabatan_guru with Walikelas id_jabatan=4 and homeroom id_kelas'
    );
    garuda_test_assert(
        (int) $kelas7BAfter['guru_id'] === (int) $sitiGuru['id_guru'],
        'sync_master must update master_kelas.guru_id for the homeroom teacher'
    );
    $decodedMapelKelas = @unserialize((string) $sitiJabatan['mapel_kelas']);
    garuda_test_assert(
        is_array($decodedMapelKelas)
        && count($decodedMapelKelas) === 1
        && ($decodedMapelKelas[0]['nama_mapel'] ?? '') === 'Bahasa Indonesia'
        && in_array(['kelas' => (string) $kelas7BAfter['id_kelas']], $decodedMapelKelas[0]['kelas_mapel'] ?? [], true)
        && in_array(['kelas' => (string) $kelas8AAfter['id_kelas']], $decodedMapelKelas[0]['kelas_mapel'] ?? [], true),
        'sync_master must serialize mapel_kelas teaching assignments with string class IDs'
    );

    // 8. Room & proctor sync via sync_event room_assignments without expanding allowed_teacher_ids
    $roomSyncPayload = $syncPayloadRevoke;
    $roomSyncPayload['room_assignments'] = [
        [
            'room_name' => 'Ruang 9',
            'room_code' => 'R9',
            'session_code' => 'S1',
            'proctors' => [
                [
                    'workspace_user_id' => 99,
                    'nip_nik' => '199001012020011099',
                    'name' => 'Pengawas Ruang Sembilan',
                ],
            ],
            'student_workspace_ids' => ['101'],
        ],
    ];
    $roomSyncResp = $callApi('POST', '/integration_api/sync_event', $roomSyncPayload);
    garuda_test_assert(
        $roomSyncResp['status'] === 200
        && (int) ($roomSyncResp['json']['synced_rooms'] ?? 0) === 1
        && (int) ($roomSyncResp['json']['synced_proctors'] ?? 0) === 1,
        'sync_event must process room_assignments and report synced_rooms and synced_proctors'
    );
    $ruang9 = $model->fetchOne('SELECT id_ruang FROM cbt_ruang WHERE nama_ruang = ?', ['Ruang 9']);
    $proctorGuru = $model->fetchOne('SELECT id_guru FROM master_guru WHERE nip = ?', ['199001012020011099']);
    garuda_test_assert($ruang9 !== null && $proctorGuru !== null, 'Ruang 9 and proctor teacher must be provisioned');
    $expectedPengawasId = '11' . $idJadwal . (int) $ruang9['id_ruang'] . '1';
    $pengawasRow = $model->fetchOne('SELECT * FROM cbt_pengawas WHERE id_pengawas = ?', [$expectedPengawasId]);
    garuda_test_assert(
        $pengawasRow !== null && (string) $pengawasRow['id_guru'] === (string) $proctorGuru['id_guru'],
        'cbt_pengawas row must use id_pengawas={tp}{smt}{jadwal}{ruang}{sesi} and store proctor id_guru'
    );
    $sesiSiswaUpdated = $model->fetchOne('SELECT ruang_id, sesi_id FROM cbt_sesi_siswa WHERE siswa_id = ?', [(int) $siswa1['id_siswa']]);
    garuda_test_assert(
        $sesiSiswaUpdated !== null && (int) $sesiSiswaUpdated['ruang_id'] === (int) $ruang9['id_ruang'],
        'Seated student cbt_sesi_siswa.ruang_id must be updated to Ruang 9'
    );
    $eventAfterProctor = $model->getExamEventByWorkspace('exam_schedule', '42');
    $allowedTeachersAfter = json_decode((string) ($eventAfterProctor['allowed_teacher_ids'] ?? '[]'), true);
    garuda_test_assert(
        is_array($allowedTeachersAfter) && ! in_array((int) $proctorGuru['id_guru'], $allowedTeachersAfter, true),
        'Exam proctor must NOT be added to allowed_teacher_ids bank-editor scope'
    );

    // 9. Verify synced class timetable (kelas_jadwal_kbm & kelas_jadwal_mapel) and non-destructive stale slot reset
    $expectedKbmId = (int) ('11' . $kelas7BAfter['id_kelas']);
    $kbmRow = $model->fetchOne('SELECT * FROM kelas_jadwal_kbm WHERE id_kbm = ?', [$expectedKbmId]);
    garuda_test_assert(
        $kbmRow !== null
        && (string) $kbmRow['kbm_jam_mulai'] === '07:00'
        && (int) $kbmRow['kbm_jam_pel'] === 40
        && (int) $kbmRow['kbm_jml_mapel_hari'] === 9,
        'sync_master must populate kelas_jadwal_kbm with explicit PK and KBM settings'
    );
    $decodedIst = @unserialize((string) $kbmRow['istirahat']);
    garuda_test_assert(
        is_array($decodedIst) && ($decodedIst[0]['ist'] ?? '') === '5' && ($decodedIst[0]['dur'] ?? '') === '15',
        'kelas_jadwal_kbm.istirahat must serialize break entries properly'
    );
    $expectedSlotId = (int) ('11' . $kelas7BAfter['id_kelas'] . '11');
    $binMapel = $model->fetchOne('SELECT id_mapel FROM master_mapel WHERE nama_mapel = ?', ['Bahasa Indonesia']);
    $slotRow = $model->fetchOne('SELECT * FROM kelas_jadwal_mapel WHERE id_jadwal = ?', [$expectedSlotId]);
    garuda_test_assert(
        $slotRow !== null && $binMapel !== null && (int) $slotRow['id_mapel'] === (int) $binMapel['id_mapel'],
        'sync_master must populate kelas_jadwal_mapel with explicit PK and resolved id_mapel'
    );

    $emptyTtPayload = $masterPayload;
    $emptyTtPayload['timetables'] = [
        [
            'group_label' => '7B',
            'grade' => 7,
            'kbm_jam_mulai' => '07:00',
            'kbm_jam_pel' => 40,
            'kbm_jml_mapel_hari' => 9,
            'istirahat' => [],
            'slots' => [],
        ],
    ];
    $emptyTtResp = $callApi('POST', '/integration_api/sync_master', $emptyTtPayload);
    garuda_test_assert($emptyTtResp['status'] === 200, 'Re-sync with empty slots must succeed');
    $slotAfterReset = $model->fetchOne('SELECT id_mapel FROM kelas_jadwal_mapel WHERE id_jadwal = ?', [$expectedSlotId]);
    garuda_test_assert(
        $slotAfterReset !== null && (int) $slotAfterReset['id_mapel'] === 0,
        'Stale kelas_jadwal_mapel slot must be reset to id_mapel=0 without deleting the row'
    );

    // 10. SKS numeric semesters (3, 4, 5, 6) and 'aktif' accepted when academic_year matches; wrong year rejected
    $sksPayload = $masterPayload;
    $sksPayload['semester'] = '3';
    $sksResp3 = $callApi('POST', '/integration_api/sync_master', $sksPayload);
    garuda_test_assert($sksResp3['status'] === 200 && ($sksResp3['json']['status'] ?? '') === 'ok', 'sync_master must accept SKS numeric semester 3 on active academic year');

    $sksPayload['semester'] = 'aktif';
    $sksRespAktif = $callApi('POST', '/integration_api/sync_master', $sksPayload);
    garuda_test_assert($sksRespAktif['status'] === 200 && ($sksRespAktif['json']['status'] ?? '') === 'ok', 'sync_master must accept combined semester aktif on active academic year');

    $sksPayloadWrongYear = $sksPayload;
    $sksPayloadWrongYear['academic_year'] = '2025/2026';
    $sksPayloadWrongYear['semester'] = '3';
    $sksWrongResp = $callApi('POST', '/integration_api/sync_master', $sksPayloadWrongYear);
    garuda_test_assert($sksWrongResp['status'] === 422 && ($sksWrongResp['json']['code'] ?? '') === 'term_mismatch', 'sync_master must reject mismatched academic_year even for SKS semester');

    // 11. In-place class rename without duplicating master_kelas row or losing kelas_siswa
    $beforeRenameId = (int) $kelas7BAfter['id_kelas'];
    $beforeRenameCount = (int) ($model->fetchOne('SELECT COUNT(*) AS cnt FROM master_kelas WHERE id_tp = 1 AND id_smt = 1')['cnt'] ?? 0);
    $renameResp = $callApi('POST', '/integration_api/rename_class', [
        'academic_year' => '2026/2027',
        'old_class_name' => '7B',
        'new_class_name' => '7 BAHASA',
        'new_grade' => 7,
    ]);
    garuda_test_assert(
        $renameResp['status'] === 200
        && ($renameResp['json']['action'] ?? '') === 'renamed'
        && (int) ($renameResp['json']['id_kelas'] ?? 0) === $beforeRenameId,
        'rename_class must update master_kelas in-place keeping the same id_kelas'
    );
    $afterRenameCount = (int) ($model->fetchOne('SELECT COUNT(*) AS cnt FROM master_kelas WHERE id_tp = 1 AND id_smt = 1')['cnt'] ?? 0);
    $renamedRow = $model->fetchOne('SELECT nama_kelas, kode_kelas FROM master_kelas WHERE id_kelas = ?', [$beforeRenameId]);
    $renamedStudentsCnt = (int) ($model->fetchOne('SELECT COUNT(*) AS cnt FROM kelas_siswa WHERE id_kelas = ?', [$beforeRenameId])['cnt'] ?? 0);
    garuda_test_assert(
        $afterRenameCount === $beforeRenameCount
        && ($renamedRow['nama_kelas'] ?? '') === '7 BAHASA'
        && ($renamedRow['kode_kelas'] ?? '') === '7-BAHASA'
        && $renamedStudentsCnt >= 1,
        'rename_class must not duplicate master_kelas and must preserve kelas_siswa links'
    );

    // 12. Non-destructive deactivate_event sets status=0 and grading_closed=1 while keeping questions & attempts
    $deactResp = $callApi('POST', '/integration_api/deactivate_event', [
        'event_source' => 'exam_schedule',
        'workspace_event_id' => '42',
    ]);
    garuda_test_assert(
        $deactResp['status'] === 200 && (int) ($deactResp['json']['deactivated_events'] ?? 0) === 1,
        'deactivate_event must deactivate matching synced exam event'
    );
    $deactJadwal = $model->fetchOne('SELECT status FROM cbt_jadwal WHERE id_jadwal = ?', [$idJadwal]);
    $deactBank = $model->fetchOne('SELECT status FROM cbt_bank_soal WHERE id_bank = ?', [$idBank]);
    $deactEvent = $model->getExamEventByWorkspace('exam_schedule', '42');
    $keptSoal = $model->fetchOne('SELECT COUNT(*) AS cnt FROM cbt_soal WHERE bank_id = ?', [$idBank]);
    $keptAttempt = $model->fetchOne('SELECT COUNT(*) AS cnt FROM integration_cbt_attempts WHERE id_jadwal = ?', [$idJadwal]);
    garuda_test_assert(
        (int) ($deactJadwal['status'] ?? -1) === 0
        && (int) ($deactBank['status'] ?? -1) === 0
        && (int) ($deactEvent['grading_closed'] ?? 0) === 1
        && (int) ($keptSoal['cnt'] ?? 0) === 1
        && (int) ($keptAttempt['cnt'] ?? 0) >= 1,
        'deactivate_event must set status=0 without deleting cbt_soal or attempt history'
    );

    // 13. Stage-1 regression: per-student nisn_conflict in syncEvent does not abort valid students
    $conflictEventResp = $callApi('POST', '/integration_api/sync_event', [
        'event_source' => 'exam_schedule',
        'workspace_event_id' => '9901',
        'audience_type' => 'internal_student',
        'exam_type' => 'PTS',
        'academic_year' => '2026/2027',
        'semester' => 'ganjil',
        'event' => [
            'title' => 'PTS Konflik NISN',
            'subject_name' => 'IPA',
            'exam_date' => '2026-12-20',
            'starts_at' => '07:30:00',
            'ends_at' => '09:00:00',
            'duration_minutes' => 60,
        ],
        'teachers' => [],
        'participants' => [
            [
                'participant_type' => 'student',
                'workspace_participant_id' => '990101',
                // Already linked to workspace_participant_id '101' in earlier syncEvent
                'participant_code' => '0091234567',
                'nis' => '99001',
                'name' => 'Siswa Konflik',
                'group_label' => '7 AGAMA',
                'grade' => 7,
            ],
            [
                'participant_type' => 'student',
                'workspace_participant_id' => '990102',
                'participant_code' => '0099887755',
                'nis' => '99002',
                'name' => 'Siswa Valid Baru',
                'group_label' => '7 AGAMA',
                'grade' => 7,
            ],
        ],
    ]);
    garuda_test_assert(
        $conflictEventResp['status'] === 200
        && (int) ($conflictEventResp['json']['synced_students'] ?? 0) === 1
        && count($conflictEventResp['json']['conflicts'] ?? []) === 1
        && ($conflictEventResp['json']['conflicts'][0]['code'] ?? '') === 'nisn_conflict',
        'sync_event must skip nisn_conflict per student, keep valid students, and report conflicts[]'
    );

    // 14. Stage-1 regression: retry_outbox uses configured http_timeout_seconds and marks 422 permanent_failed
    $permAttemptId = $model->generateUuidV4();
    $model->enqueueOutbox($permAttemptId, 1, ['attempt_id' => $permAttemptId, 'scores' => ['total' => 80]]);
    $retryConfig = array_merge($config, ['http_timeout_seconds' => 11]);
    $capturedTimeouts = [];
    $retryApi = new Integration_api([
        'db' => $pdo,
        'config' => $retryConfig,
        'test_mode' => true,
        'http_transport' => static function ($method, $url, $headers, $rawBody, $timeout) use (&$capturedTimeouts): array {
            $capturedTimeouts[] = $timeout;

            return [
                'status' => 422,
                'body' => json_encode(['status' => 'rejected', 'code' => 'participant_not_in_event', 'message' => 'Peserta tidak terdaftar']),
            ];
        },
    ]);
    $retryBody = (string) json_encode(['attempt_id' => $permAttemptId, 'force' => true]);
    $retryApi->setRequestContext([
        'REQUEST_METHOD' => 'POST',
        'REQUEST_URI' => '/integration_api/retry_outbox',
        'REMOTE_ADDR' => '127.0.0.1',
    ], $retryBody, $signer->signHeaders('POST', '/integration_api/retry_outbox', $retryBody, $key));
    $retry422Resp = $retryApi->retry_outbox();
    garuda_test_assert(
        is_array($retry422Resp)
        && $retry422Resp['status'] === 200
        && (int) ($retry422Resp['json']['permanent_failed'] ?? 0) === 1
        && ($capturedTimeouts[0] ?? 0) === 11,
        'retry_outbox must honor configured http_timeout_seconds (11s) and flag HTTP 422 as permanent_failed'
    );

    // Subsequent retry_outbox must skip permanent_failed row
    $retryBody2 = (string) json_encode(['attempt_id' => $permAttemptId, 'force' => true]);
    $retryApi->setRequestContext([
        'REQUEST_METHOD' => 'POST',
        'REQUEST_URI' => '/integration_api/retry_outbox',
        'REMOTE_ADDR' => '127.0.0.1',
    ], $retryBody2, $signer->signHeaders('POST', '/integration_api/retry_outbox', $retryBody2, $key));
    $retrySkipResp = $retryApi->retry_outbox();
    garuda_test_assert(
        is_array($retrySkipResp) && (int) ($retrySkipResp['json']['processed'] ?? -1) === 0,
        'permanent_failed outbox row must not be retried automatically'
    );

    $healthAfterPerm = $callApi('GET', '/integration_api/health');
    garuda_test_assert(
        (int) ($healthAfterPerm['json']['outbox_permanent_failed'] ?? 0) >= 1,
        'health endpoint must report outbox_permanent_failed count'
    );

    // 15. Stage-2 regression: auto_activate_term creates/activates new term & syncs school_profile to setting
    $autoTermResp = $callApi('POST', '/integration_api/sync_master', [
        'academic_year' => '2027/2028',
        'semester' => 'genap',
        'auto_activate_term' => true,
        'school_profile' => [
            'sekolah' => 'MTsN 1 Trenggalek',
            'kepsek' => 'Kepala Madrasah Test',
            'nip' => '197001012000031001',
            'alamat' => 'Jl. Raya Trenggalek',
            'telp' => '0355791234',
            'email' => 'info@mtsn1trenggalek.sch.id',
        ],
        'classes' => [],
        'subjects' => [],
        'teachers' => [],
        'students' => [],
    ]);
    garuda_test_assert(
        $autoTermResp['status'] === 200
        && ($autoTermResp['json']['active_term']['tahun'] ?? '') === '2027/2028'
        && strtolower((string) ($autoTermResp['json']['active_term']['smt'] ?? '')) === 'genap'
        && ($autoTermResp['json']['synced_school_profile'] ?? false) === true,
        'sync_master with auto_activate_term must create/activate term and sync school_profile'
    );
    $settingRow = $model->fetchOne('SELECT sekolah, kepsek, nip, email FROM setting ORDER BY id_setting ASC LIMIT 1');
    garuda_test_assert(
        $settingRow !== null
        && $settingRow['sekolah'] === 'MTsN 1 Trenggalek'
        && $settingRow['kepsek'] === 'Kepala Madrasah Test'
        && $settingRow['nip'] === '197001012000031001',
        'setting table must be updated with school_profile values'
    );

    // 16. Stage-2 regression: official exam_participant_number, jam_ke, and session times synced via sync_event
    $stage2EventResp = $callApi('POST', '/integration_api/sync_event', [
        'event_source' => 'exam_schedule',
        'workspace_event_id' => '9950',
        'audience_type' => 'internal_student',
        'exam_type' => 'ASAS',
        'academic_year' => '2027/2028',
        'semester' => 'genap',
        'event' => [
            'title' => 'ASAS Sesi 2',
            'subject_name' => 'Bahasa Arab',
            'exam_date' => '2027-12-10',
            'starts_at' => '09:30:00',
            'ends_at' => '11:00:00',
            'duration_minutes' => 90,
            'jam_ke' => 2,
        ],
        'teachers' => [],
        'participants' => [
            [
                'participant_type' => 'student',
                'workspace_participant_id' => '101',
                'participant_code' => '0091234567',
                'nis' => '24001',
                'exam_participant_number' => '070101',
                'name' => 'Adiba Leading Zero',
                'group_label' => '7 AGAMA',
                'grade' => 7,
            ],
        ],
        'room_assignments' => [
            [
                'room_name' => 'Ruang 2',
                'room_code' => 'R2',
                'session_code' => 'S2',
                'session_name' => 'Sesi 2',
                'session_start' => '09:30:00',
                'session_end' => '11:00:00',
                'proctors' => [],
                'student_workspace_ids' => ['101'],
            ],
        ],
    ]);
    garuda_test_assert($stage2EventResp['status'] === 200, 'Stage-2 sync_event must succeed');
    $stage2Jadwal = $model->fetchOne('SELECT jam_ke FROM cbt_jadwal WHERE id_jadwal = ?', [(int) $stage2EventResp['json']['id_jadwal']]);
    $stage2Sesi = $model->fetchOne("SELECT nama_sesi, waktu_mulai, waktu_akhir FROM cbt_sesi WHERE kode_sesi = 'S2'");
    $siswa101 = $model->findStudentLinkByParticipant('student', '101');
    $stage2Term = $stage2EventResp['json']['active_term'];
    $stage2Nomor = $model->fetchOne(
        'SELECT nomor_peserta FROM cbt_nomor_peserta WHERE id_siswa = ? AND id_tp = ? AND id_smt = ?',
        [(int) $siswa101['id_siswa'], (int) $stage2Term['id_tp'], (int) $stage2Term['id_smt']]
    );
    garuda_test_assert(
        (int) ($stage2Jadwal['jam_ke'] ?? 0) === 2
        && $stage2Sesi !== null
        && $stage2Sesi['waktu_mulai'] === '09:30:00'
        && $stage2Sesi['waktu_akhir'] === '11:00:00'
        && ($stage2Nomor['nomor_peserta'] ?? '') === '070101',
        'sync_event must sync official exam_participant_number, jam_ke, and cbt_sesi times'
    );

    // 17. Media sync regression: logos, signature, teacher & student photos persisted safely; invalid payloads rejected
    $mediaTmpDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'gcbt_media_test_' . bin2hex(random_bytes(4));
    $tinyPng1 = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';
    $tinyPng2 = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';
    $maliciousFake = 'data:image/png;base64,' . base64_encode('<?php echo "evil"; ?>');

    $mediaModel = (new Integration_model($pdo))->setUploadBaseDir($mediaTmpDir);
    try {
        $mediaSync1 = $mediaModel->syncMaster([
            'academic_year' => '2027/2028',
            'semester' => 'genap',
            'school_profile' => [
                'logo_kiri_data' => $tinyPng1,
                'logo_kanan_data' => $tinyPng1,
                'tanda_tangan_data' => $tinyPng1,
            ],
            'teachers' => [
                [
                    'workspace_user_id' => 9101,
                    'nip_nik' => '198901012015011009',
                    'name' => 'Guru Berfoto',
                    'photo_data' => $tinyPng1,
                ],
            ],
            'students' => [
                [
                    'participant_type' => 'student',
                    'workspace_participant_id' => '9201',
                    'participant_code' => '0098765432',
                    'nis' => '9201',
                    'name' => 'Siswa Berfoto',
                    'group_label' => '7 AGAMA',
                    'grade' => 7,
                    'photo_data' => $tinyPng1,
                ],
            ],
        ]);
        garuda_test_assert(($mediaSync1['synced_school_profile'] ?? false) === true, 'Media sync must update school_profile');

        $settingMedia1 = $mediaModel->fetchOne('SELECT logo_kiri, logo_kanan, tanda_tangan FROM setting ORDER BY id_setting ASC LIMIT 1');
        $guruMedia1 = $mediaModel->fetchOne("SELECT foto FROM master_guru WHERE nip = '198901012015011009'");
        $siswaMedia1 = $mediaModel->fetchOne("SELECT foto FROM master_siswa WHERE nisn = '0098765432'");

        garuda_test_assert(
            $settingMedia1 !== null
            && str_starts_with((string) $settingMedia1['logo_kiri'], 'uploads/settings/logo_kiri_')
            && str_starts_with((string) $settingMedia1['logo_kanan'], 'uploads/settings/logo_kanan_')
            && str_starts_with((string) $settingMedia1['tanda_tangan'], 'uploads/settings/tanda_tangan_')
            && is_file($mediaTmpDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, (string) $settingMedia1['logo_kiri']))
            && $guruMedia1 !== null
            && str_starts_with((string) $guruMedia1['foto'], 'uploads/profiles/guru_')
            && is_file($mediaTmpDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, (string) $guruMedia1['foto']))
            && $siswaMedia1 !== null
            && str_starts_with((string) $siswaMedia1['foto'], 'uploads/foto_siswa/siswa_')
            && is_file($mediaTmpDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, (string) $siswaMedia1['foto'])),
            'Synced logos, signature, teacher photo, and student photo must be stored on disk and referenced in DB'
        );

        $oldLogoFile = $mediaTmpDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, (string) $settingMedia1['logo_kiri']);

        // Re-sync with new image replaces old hashed file; malicious payload is rejected without overwriting
        $mediaModel->syncMaster([
            'academic_year' => '2027/2028',
            'semester' => 'genap',
            'school_profile' => [
                'logo_kiri_data' => $tinyPng2,
                'logo_kanan_data' => $maliciousFake,
            ],
            'teachers' => [
                [
                    'workspace_user_id' => 9101,
                    'nip_nik' => '198901012015011009',
                    'name' => 'Guru Berfoto',
                    'photo_data' => $maliciousFake,
                ],
            ],
            'students' => [],
        ]);

        $settingMedia2 = $mediaModel->fetchOne('SELECT logo_kiri, logo_kanan FROM setting ORDER BY id_setting ASC LIMIT 1');
        $guruMedia2 = $mediaModel->fetchOne("SELECT foto FROM master_guru WHERE nip = '198901012015011009'");
        garuda_test_assert(
            $settingMedia2 !== null
            && $settingMedia2['logo_kiri'] !== $settingMedia1['logo_kiri']
            && ! is_file($oldLogoFile)
            && $settingMedia2['logo_kanan'] === $settingMedia1['logo_kanan']
            && $guruMedia2 !== null
            && $guruMedia2['foto'] === $guruMedia1['foto'],
            'Updated logo must replace stale file and malicious non-image payload must be rejected without overwriting existing media'
        );
    } finally {
        if (is_dir($mediaTmpDir)) {
            $it = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($mediaTmpDir, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::CHILD_FIRST
            );
            foreach ($it as $file) {
                $file->isDir() ? @rmdir($file->getPathname()) : @unlink($file->getPathname());
            }
            @rmdir($mediaTmpDir);
        }
    }

    echo "[PASS] IntegrationSyncEventTest\n";
})();
