<?php

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'scripts' . DIRECTORY_SEPARATOR . 'integration_retry_outbox.php';

(static function (): void {
    $pdo = garuda_test_create_sqlite_db();
    $model = new Integration_model($pdo);

    $key = 'ws-cbt-key';
    $secret = 'garuda-outbox-test-secret-123456';
    $sentRequests = [];
    $nextHttpStatus = 200;

    $client = new Integration_client([
        'db' => $pdo,
        'config' => [
            'workspace_url' => 'https://workspace.example.test',
            'integration_key' => $key,
            'hmac_secret' => $secret,
            'hmac_secrets' => [$key => $secret],
            'http_timeout_seconds' => 3,
        ],
        'http_transport' => static function ($method, $url, $headers, $rawBody, $timeout) use (&$sentRequests, &$nextHttpStatus): array {
            $sentRequests[] = compact('method', 'url', 'headers', 'rawBody', 'timeout');
            if ($nextHttpStatus >= 400) {
                return [
                    'status' => $nextHttpStatus,
                    'body' => json_encode(['status' => 'error', 'message' => 'Simulated failure']),
                    'error' => 'HTTP ' . $nextHttpStatus,
                ];
            }

            return [
                'status' => 200,
                'body' => json_encode(['status' => 'ok', 'accepted' => true]),
            ];
        },
    ]);

    // Sync two events: #42 (objective-only) and #43 (essay exam)
    $syncObj = $model->syncEvent([
        'event_source' => 'exam_schedule',
        'workspace_event_id' => '42',
        'audience_type' => 'internal_student',
        'exam_type' => 'ASAS',
        'academic_year' => '2026/2027',
        'semester' => 'ganjil',
        'event' => [
            'title' => 'ASAS Matematika (Objektif)',
            'subject_name' => 'Matematika',
            'exam_date' => '2026-12-10',
            'starts_at' => '07:30:00',
            'ends_at' => '09:00:00',
            'duration_minutes' => 90,
            'require_token' => true,
        ],
        'teachers' => [
            ['workspace_user_id' => 15, 'nip_nik' => '198501012010011001', 'name' => 'Guru MTK'],
        ],
        'participants' => [
            [
                'participant_type' => 'student',
                'workspace_participant_id' => '101',
                'participant_code' => '0091234567',
                'nis' => '24001',
                'name' => 'Adiba Khansa',
                'group_label' => '7A',
                'grade' => 7,
            ],
            [
                'participant_type' => 'student',
                'workspace_participant_id' => '102',
                'participant_code' => '4399887766',
                'nis' => '24002',
                'name' => 'Zaki Pratama',
                'group_label' => '7A',
                'grade' => 7,
            ],
        ],
    ]);

    $syncEssay = $model->syncEvent([
        'event_source' => 'exam_schedule',
        'workspace_event_id' => '43',
        'audience_type' => 'internal_student',
        'exam_type' => 'ASAS',
        'academic_year' => '2026/2027',
        'semester' => 'ganjil',
        'event' => [
            'title' => 'ASAS Bahasa Indonesia (Esai)',
            'subject_name' => 'Bahasa Indonesia',
            'exam_date' => '2026-12-11',
            'starts_at' => '07:30:00',
            'ends_at' => '09:00:00',
            'duration_minutes' => 90,
            'require_token' => true,
        ],
        'teachers' => [
            ['workspace_user_id' => 15, 'nip_nik' => '198501012010011001', 'name' => 'Guru MTK'],
        ],
        'participants' => [
            [
                'participant_type' => 'student',
                'workspace_participant_id' => '101',
                'participant_code' => '0091234567',
                'nis' => '24001',
                'name' => 'Adiba Khansa',
                'group_label' => '7A',
                'grade' => 7,
            ],
        ],
    ]);

    $idJadwalObj = (int) $syncObj['id_jadwal'];
    $idBankObj = (int) $syncObj['id_bank'];
    $idJadwalEssay = (int) $syncEssay['id_jadwal'];
    $idBankEssay = (int) $syncEssay['id_bank'];

    $siswa1 = (int) $model->fetchOne('SELECT id_siswa FROM master_siswa WHERE nisn = ?', ['0091234567'])['id_siswa'];
    $siswa2 = (int) $model->fetchOne('SELECT id_siswa FROM master_siswa WHERE nisn = ?', ['4399887766'])['id_siswa'];

    // 1. Pure objective exam: cbt_nilai ABSENT -> fallback computes from cbt_soal_siswa, auto-finals, enqueues outbox (no answers!)
    $model->execute('UPDATE cbt_bank_soal SET tampil_pg = 2, bobot_pg = 80, tampil_kompleks = 1, bobot_kompleks = 20, tampil_esai = 0, tampil_isian = 0 WHERE id_bank = ?', [$idBankObj]);
    $attemptObj1 = $model->getOrCreateActiveAttempt($idJadwalObj, $siswa1);

    $model->insertRow('cbt_durasi_siswa', [
        'id_siswa' => $siswa1,
        'id_jadwal' => $idJadwalObj,
        'status' => 2,
        'mulai' => '2026-12-10 07:31:00',
        'selesai' => '2026-12-10 08:25:00',
    ]);
    $model->insertRow('cbt_soal_siswa', [
        'id_soal_siswa' => $siswa1 . '0' . $idJadwalObj . '1',
        'id_bank' => $idBankObj,
        'id_jadwal' => $idJadwalObj,
        'id_soal' => 1,
        'jenis_soal' => 1,
        'id_siswa' => $siswa1,
        'jawaban_siswa' => 'A',
        'jawaban_benar' => 'A',
    ]);
    $model->insertRow('cbt_soal_siswa', [
        'id_soal_siswa' => $siswa1 . '0' . $idJadwalObj . '2',
        'id_bank' => $idBankObj,
        'id_jadwal' => $idJadwalObj,
        'id_soal' => 2,
        'jenis_soal' => 1,
        'id_siswa' => $siswa1,
        'jawaban_siswa' => 'B',
        'jawaban_benar' => 'C',
    ]);
    $model->insertRow('cbt_soal_siswa', [
        'id_soal_siswa' => $siswa1 . '0' . $idJadwalObj . '3',
        'id_bank' => $idBankObj,
        'id_jadwal' => $idJadwalObj,
        'id_soal' => 3,
        'jenis_soal' => 2,
        'id_siswa' => $siswa1,
        'jawaban_siswa' => 'A,B',
        'jawaban_benar' => 'A,B',
        'nilai_koreksi' => '20',
    ]);

    // Hold delivery during hook by simulating 503 so outbox remains inspectable as 'failed' -> ready for retry test
    $nextHttpStatus = 503;
    $_POST = ['jadwal' => (string) $idJadwalObj, 'siswa' => (string) $siswa1];
    $ciObj = garuda_test_make_ci_stub($pdo, [
        'class' => 'siswa',
        'method' => 'selesaiujian',
        'integration_client' => $client,
    ]);
    $hooks = (new Integration_hooks())->setTestMode(true)->setTestContext($pdo, [
        'class' => 'siswa',
        'method' => 'selesaiujian',
        'ci' => $ciObj,
    ]);
    $hooks->post_controller();

    $savedAttemptObj = $model->fetchOne('SELECT * FROM integration_cbt_attempts WHERE attempt_id = ?', [$attemptObj1['attempt_id']]);
    garuda_test_assert($savedAttemptObj !== null, 'Objective attempt must exist');
    garuda_test_assert($savedAttemptObj['attempt_status'] === 'submitted', 'Objective attempt status must be submitted');
    garuda_test_assert($savedAttemptObj['grading_status'] === 'final', 'Pure objective exam must auto-finalize to final');
    garuda_test_assert((int) $savedAttemptObj['grading_revision'] === 1, 'First finalization must set grading_revision=1');
    garuda_test_assert((float) $savedAttemptObj['pg_nilai'] === 40.0, 'PG score fallback must compute 1/2 * 80 = 40.0');
    garuda_test_assert((float) $savedAttemptObj['kompleks_nilai'] === 20.0, 'Kompleks score fallback must read nilai_koreksi 20.0');
    garuda_test_assert((float) $savedAttemptObj['total_nilai'] === 60.0, 'Total score fallback must be 60.0');

    $outboxObj = $model->fetchOne('SELECT * FROM integration_result_outbox WHERE attempt_id = ? AND grading_revision = 1', [$attemptObj1['attempt_id']]);
    garuda_test_assert($outboxObj !== null && $outboxObj['status'] === 'failed', 'Failed synchronous flush must preserve outbox row as failed for cron retry');
    $decodedPayload = json_decode((string) $outboxObj['payload_json'], true);
    garuda_test_assert(is_array($decodedPayload), 'Outbox payload_json must be valid JSON');
    garuda_test_assert(! isset($decodedPayload['answers']) && ! isset($decodedPayload['jawaban_siswa']) && ! isset($decodedPayload['student_answers']), 'Outbox payload must NEVER contain student answers');
    garuda_test_assert((float) $decodedPayload['scores']['total'] === 60.0, 'Outbox payload total score must match 60.0');

    // 2. Siswa/applyaction force finish for student #2 on objective exam -> auto-finalizes & enqueues
    $nextHttpStatus = 200;
    $model->insertRow('cbt_durasi_siswa', [
        'id_siswa' => $siswa2,
        'id_jadwal' => $idJadwalObj,
        'status' => 2,
        'mulai' => '2026-12-10 07:32:00',
        'selesai' => '2026-12-10 08:30:00',
    ]);
    $model->insertRow('cbt_nilai', [
        'id_siswa' => $siswa2,
        'id_jadwal' => $idJadwalObj,
        'pg_nilai' => '80',
        'kompleks_nilai' => '15',
        'jodohkan_nilai' => '0',
        'isian_nilai' => '0',
        'essai_nilai' => '0',
        'dikoreksi' => 0,
    ]);
    $_POST = [
        'jadwal' => (string) $idJadwalObj,
        'aksi' => json_encode(['force' => [$siswa2 . '0' . $idJadwalObj]]),
    ];
    $ciForce = garuda_test_make_ci_stub($pdo, [
        'class' => 'siswa',
        'method' => 'applyaction',
        'integration_client' => $client,
    ]);
    (new Integration_hooks())->setTestMode(true)->setTestContext($pdo, [
        'class' => 'siswa',
        'method' => 'applyaction',
        'ci' => $ciForce,
    ])->post_controller();

    $forcedAttempt = $model->getLatestActiveAttempt($idJadwalObj, $siswa2);
    garuda_test_assert($forcedAttempt !== null && $forcedAttempt['grading_status'] === 'final' && (float) $forcedAttempt['total_nilai'] === 95.0, 'Force finish on objective exam must auto-finalize with 95.0');
    $forcedOutbox = $model->fetchOne('SELECT * FROM integration_result_outbox WHERE attempt_id = ?', [$forcedAttempt['attempt_id']]);
    garuda_test_assert($forcedOutbox !== null && $forcedOutbox['status'] === 'sent', 'Successful flush on force finish must mark outbox sent');

    // 3. Essay / short-answer exam: pending_grading at finish -> final on dikoreksi=1 -> regrade increments grading_revision
    $model->execute('UPDATE cbt_bank_soal SET tampil_pg = 1, bobot_pg = 60, tampil_esai = 1, bobot_esai = 40 WHERE id_bank = ?', [$idBankEssay]);
    $attemptEssay = $model->getOrCreateActiveAttempt($idJadwalEssay, $siswa1);
    $model->insertRow('cbt_durasi_siswa', [
        'id_siswa' => $siswa1,
        'id_jadwal' => $idJadwalEssay,
        'status' => 2,
        'mulai' => '2026-12-11 07:31:00',
        'selesai' => '2026-12-11 08:30:00',
    ]);
    $model->insertRow('cbt_nilai', [
        'id_siswa' => $siswa1,
        'id_jadwal' => $idJadwalEssay,
        'pg_nilai' => '60',
        'kompleks_nilai' => '0',
        'jodohkan_nilai' => '0',
        'isian_nilai' => '0',
        'essai_nilai' => '0',
        'dikoreksi' => 0,
    ]);

    $_POST = ['jadwal' => (string) $idJadwalEssay, 'siswa' => (string) $siswa1];
    $ciEssayFinish = garuda_test_make_ci_stub($pdo, [
        'class' => 'siswa',
        'method' => 'selesaiujian',
        'integration_client' => $client,
    ]);
    (new Integration_hooks())->setTestMode(true)->setTestContext($pdo, [
        'class' => 'siswa',
        'method' => 'selesaiujian',
        'ci' => $ciEssayFinish,
    ])->post_controller();

    $essayAfterFinish = $model->fetchOne('SELECT * FROM integration_cbt_attempts WHERE attempt_id = ?', [$attemptEssay['attempt_id']]);
    garuda_test_assert($essayAfterFinish['attempt_status'] === 'submitted' && $essayAfterFinish['grading_status'] === 'pending_grading', 'Essay exam must remain pending_grading before dikoreksi=1');
    garuda_test_assert($model->fetchOne('SELECT * FROM integration_result_outbox WHERE attempt_id = ?', [$attemptEssay['attempt_id']]) === null, 'pending_grading exam must NOT enqueue outbox before correction');

    // Teacher grades essay -> dikoreksi = 1
    $model->execute("UPDATE cbt_nilai SET essai_nilai = '30', dikoreksi = 1 WHERE id_jadwal = ? AND id_siswa = ?", [$idJadwalEssay, $siswa1]);
    $_POST = [
        'jadwal' => (string) $idJadwalEssay,
        'nilai' => json_encode([['id_siswa' => $siswa1, 'id_jadwal' => $idJadwalEssay]]),
    ];
    $ciGrade = garuda_test_make_ci_stub($pdo, [
        'class' => 'cbtnilai',
        'method' => 'simpankoreksiessai',
        'integration_client' => $client,
    ]);
    (new Integration_hooks())->setTestMode(true)->setTestContext($pdo, [
        'class' => 'cbtnilai',
        'method' => 'simpankoreksiessai',
        'ci' => $ciGrade,
    ])->post_controller();

    $essayAfterGrade = $model->fetchOne('SELECT * FROM integration_cbt_attempts WHERE attempt_id = ?', [$attemptEssay['attempt_id']]);
    garuda_test_assert($essayAfterGrade['grading_status'] === 'final' && (int) $essayAfterGrade['grading_revision'] === 1 && (float) $essayAfterGrade['total_nilai'] === 90.0, 'Essay grading must set final, rev=1, total=90.0');

    // Teacher re-grades essay -> updated score & revision 2 enqueued
    $model->execute("UPDATE cbt_nilai SET essai_nilai = '35', dikoreksi = 1 WHERE id_jadwal = ? AND id_siswa = ?", [$idJadwalEssay, $siswa1]);
    (new Integration_hooks())->setTestMode(true)->setTestContext($pdo, [
        'class' => 'cbtnilai',
        'method' => 'simpankoreksiessai',
        'ci' => $ciGrade,
    ])->post_controller();

    $essayAfterRegrade = $model->fetchOne('SELECT * FROM integration_cbt_attempts WHERE attempt_id = ?', [$attemptEssay['attempt_id']]);
    garuda_test_assert((int) $essayAfterRegrade['grading_revision'] === 2 && (float) $essayAfterRegrade['total_nilai'] === 95.0, 'Re-grading must increment grading_revision to 2 and update total to 95.0');
    $regradeOutbox = $model->fetchOne('SELECT * FROM integration_result_outbox WHERE attempt_id = ? AND grading_revision = 2', [$attemptEssay['attempt_id']]);
    garuda_test_assert($regradeOutbox !== null, 'Re-grading must enqueue outbox row for revision 2');
    $regradePayload = json_decode((string) $regradeOutbox['payload_json'], true);
    garuda_test_assert(! isset($regradePayload['answers']) && (float) $regradePayload['scores']['total'] === 95.0, 'Re-grade outbox payload must exclude answers and have total=95.0');

    // 4. scripts/integration_retry_outbox.php: retry due rows + backoff + expired nonce cleanup
    // Seed 1 expired nonce and 1 active nonce
    $expiredUtc = gmdate('Y-m-d H:i:s', time() - 600);
    $futureUtc = gmdate('Y-m-d H:i:s', time() + 600);
    $model->insertRow('integration_nonces', [
        'integration_key' => $key,
        'nonce' => 'expired-nonce-0000000001',
        'expires_at' => $expiredUtc,
        'created_at' => $expiredUtc,
    ]);
    $model->insertRow('integration_nonces', [
        'integration_key' => $key,
        'nonce' => 'active-nonce-00000000002',
        'expires_at' => $futureUtc,
        'created_at' => gmdate('Y-m-d H:i:s'),
    ]);

    // Make attemptObj1 outbox row due now (past next_retry_at) and simulate another failure first
    $pastDueJakarta = (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->modify('-5 minutes')->format('Y-m-d H:i:s');
    $model->execute("UPDATE integration_result_outbox SET next_retry_at = ? WHERE attempt_id = ?", [$pastDueJakarta, $attemptObj1['attempt_id']]);

    $nextHttpStatus = 500;
    $retryFailRun = garuda_run_outbox_retry_and_cleanup($pdo, $client, 50, null, false);
    garuda_test_assert($retryFailRun['processed'] === 1 && $retryFailRun['failed'] === 1 && $retryFailRun['sent'] === 0, 'Due outbox failure must increment failed count');
    garuda_test_assert($retryFailRun['purged_nonces'] === 1, 'Expired nonce must be purged by cron helper');

    $remainingExpired = $model->fetchOne("SELECT id FROM integration_nonces WHERE nonce = 'expired-nonce-0000000001'");
    $remainingActive = $model->fetchOne("SELECT id FROM integration_nonces WHERE nonce = 'active-nonce-00000000002'");
    garuda_test_assert($remainingExpired === null && $remainingActive !== null, 'Only expired nonces may be deleted; active nonces must remain');

    $outboxAfterFail = $model->fetchOne('SELECT * FROM integration_result_outbox WHERE attempt_id = ?', [$attemptObj1['attempt_id']]);
    garuda_test_assert((int) $outboxAfterFail['attempts'] === 2 && $outboxAfterFail['status'] === 'failed', 'Failed retry must increment attempts and keep status=failed');

    // Non-forced retry right after backoff must skip it (next_retry_at is in the future)
    $nextHttpStatus = 200;
    $skippedRun = garuda_run_outbox_retry_and_cleanup($pdo, $client, 50, null, false);
    garuda_test_assert($skippedRun['processed'] === 0, 'Backoff row not yet due must be skipped when force=false');

    // Once due again, cron retries and marks sent
    $model->execute("UPDATE integration_result_outbox SET next_retry_at = ? WHERE attempt_id = ?", [$pastDueJakarta, $attemptObj1['attempt_id']]);
    $successRun = garuda_run_outbox_retry_and_cleanup($pdo, $client, 50, null, false);
    garuda_test_assert($successRun['processed'] === 1 && $successRun['sent'] === 1 && $successRun['failed'] === 0, 'Due outbox row must succeed and mark sent');

    $outboxAfterSuccess = $model->fetchOne('SELECT * FROM integration_result_outbox WHERE attempt_id = ?', [$attemptObj1['attempt_id']]);
    garuda_test_assert($outboxAfterSuccess['status'] === 'sent' && ! empty($outboxAfterSuccess['sent_at']) && $outboxAfterSuccess['last_error'] === null, 'Sent outbox row must record sent_at and clear last_error');

    // 5. Stage-1 regression: bestEffortFlushOutbox captures JSON code+message on 409 and marks 422 permanent_failed
    $hookRespStatus = 409;
    $hookRespBody = ['status' => 'rejected', 'code' => 'grading_closed', 'message' => 'Penilaian sudah ditutup'];
    $hookClient = new Integration_client([
        'db' => $pdo,
        'config' => [
            'workspace_url' => 'https://workspace.example.test',
            'integration_key' => $key,
            'hmac_secret' => $secret,
            'hmac_secrets' => [$key => $secret],
            'http_timeout_seconds' => 10,
        ],
        'http_transport' => static function ($method, $url, $headers, $rawBody, $timeout) use (&$hookRespStatus, &$hookRespBody, &$sentRequests): array {
            $sentRequests[] = compact('method', 'url', 'headers', 'rawBody', 'timeout');

            return [
                'status' => $hookRespStatus,
                'body' => json_encode($hookRespBody),
            ];
        },
    ]);

    $model->execute("UPDATE cbt_nilai SET essai_nilai = '38', dikoreksi = 1 WHERE id_jadwal = ? AND id_siswa = ?", [$idJadwalEssay, $siswa1]);
    $_POST = [
        'jadwal' => (string) $idJadwalEssay,
        'nilai' => json_encode([['id_siswa' => $siswa1, 'id_jadwal' => $idJadwalEssay]]),
    ];
    $ci409 = garuda_test_make_ci_stub($pdo, [
        'class' => 'cbtnilai',
        'method' => 'simpankoreksiessai',
        'integration_client' => $hookClient,
    ]);
    (new Integration_hooks())->setTestMode(true)->setTestContext($pdo, [
        'class' => 'cbtnilai',
        'method' => 'simpankoreksiessai',
        'ci' => $ci409,
    ])->post_controller();

    $outbox409 = $model->fetchOne('SELECT status, last_error FROM integration_result_outbox WHERE attempt_id = ? AND grading_revision = 3', [$attemptEssay['attempt_id']]);
    garuda_test_assert(
        $outbox409 !== null
        && $outbox409['status'] === 'failed'
        && str_contains((string) $outbox409['last_error'], 'grading_closed')
        && str_contains((string) $outbox409['last_error'], 'Penilaian sudah ditutup'),
        'bestEffortFlushOutbox must capture JSON code and message in last_error on 409'
    );

    // Trigger 422 via CLI helper -> must use configured timeout (10s) and mark permanent_failed
    $hookRespStatus = 422;
    $hookRespBody = ['status' => 'rejected', 'code' => 'participant_not_in_event', 'message' => 'Tidak terdaftar'];
    $model->execute("UPDATE integration_result_outbox SET next_retry_at = ? WHERE attempt_id = ? AND grading_revision = 3", [$pastDueJakarta, $attemptEssay['attempt_id']]);
    $cli422Run = garuda_run_outbox_retry_and_cleanup($pdo, $hookClient, 50, $attemptEssay['attempt_id'], false);
    $lastSent = end($sentRequests);
    $outbox422 = $model->fetchOne('SELECT status, next_retry_at, last_error FROM integration_result_outbox WHERE attempt_id = ? AND grading_revision = 3', [$attemptEssay['attempt_id']]);
    garuda_test_assert(
        $cli422Run['permanent_failed'] === 1
        && ($lastSent['timeout'] ?? 0) === 10
        && $outbox422 !== null
        && $outbox422['status'] === 'permanent_failed'
        && $outbox422['next_retry_at'] === null
        && str_contains((string) $outbox422['last_error'], 'participant_not_in_event'),
        'CLI retry helper must use configured timeout (10s) and mark HTTP 422 permanent_failed'
    );

    $cliSkipRun = garuda_run_outbox_retry_and_cleanup($pdo, $hookClient, 50, $attemptEssay['attempt_id'], true);
    garuda_test_assert($cliSkipRun['processed'] === 0, 'CLI retry helper must skip permanent_failed rows even with force=true');

    echo "[PASS] ResultOutboxAndRetryTest\n";
})();
