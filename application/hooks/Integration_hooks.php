<?php

defined('BASEPATH') || define('INTEGRATION_HOOKS_STANDALONE', true);

class Integration_hooks
{
    private bool $testMode = false;
    /** @var array<string, mixed>|null */
    private ?array $testContext = null;
    /** @var PDO|mysqli|null */
    private $testConnection = null;
    /** @var array{status:int, body:string}|null */
    private ?array $lastResponse = null;

    public function setTestMode(bool $enabled): self
    {
        $this->testMode = $enabled;

        return $this;
    }

    /**
     * @param PDO|mysqli|null $connection
     * @param array<string, mixed>|null $context
     */
    public function setTestContext($connection, ?array $context = null): self
    {
        $this->testConnection = $connection;
        $this->testContext = $context;

        return $this;
    }

    /**
     * @return array{status:int, body:string}|null
     */
    public function getLastResponse(): ?array
    {
        return $this->lastResponse;
    }

    public function pre_controller(): bool
    {
        $this->lastResponse = null;
        [$class, $method, $segments] = $this->resolvePreControllerRoute();

        $isAuthAction = ($class === 'auth' && in_array($method, ['cek_login', 'forgot_password', 'reset_password'], true));
        $isResetAction = ($class === 'siswa' && in_array($method, ['ulangiujian', 'applyaction'], true));

        if (! $isAuthAction && ! $isResetAction) {
            return true;
        }

        $openedMysqli = null;
        $connection = $this->testConnection;

        if ($connection === null && empty($this->testContext['simulate_db_failure'])) {
            $openedMysqli = $this->openLightweightMysqli();
            $connection = $openedMysqli;
        }

        if ($connection === null) {
            if ($isAuthAction) {
                if ($method === 'cek_login') {
                    return $this->abortServiceUnavailable(
                        json_encode([
                            'status' => false,
                            'failed' => 'Layanan autentikasi sedang tidak tersedia. Silakan coba lagi nanti.',
                        ], JSON_UNESCAPED_SLASHES),
                        true
                    );
                }

                return $this->abortServiceUnavailable(
                    'Layanan autentikasi sedang tidak tersedia. Silakan coba lagi nanti.',
                    false
                );
            }

            return true;
        }

        try {
            $model = $this->makeIntegrationModel($connection);

            if ($isAuthAction) {
                return $this->guardLocalAuthInPreController($model, $method, $segments);
            }

            if ($isResetAction) {
                $this->archiveAttemptsBeforeReset($model, $method, $segments);
            }

            return true;
        } finally {
            if ($openedMysqli instanceof mysqli) {
                @$openedMysqli->close();
            }
        }
    }

    public function post_controller_constructor(): bool
    {
        $this->lastResponse = null;
        $CI = $this->resolveCiInstance();
        if ($CI === null || ! isset($CI->ion_auth) || ! $CI->ion_auth->logged_in()) {
            return true;
        }

        [$class, $method, $segments] = $this->resolvePostControllerRoute($CI);

        if ($this->isReadonlySyncedModulesEnabled($CI) && ! $this->enforceSyncedReadOnlyGuard($class, $method)) {
            return false;
        }

        if ($CI->ion_auth->is_admin()) {
            return true;
        }

        $model = $this->resolveCiIntegrationModel($CI);
        if ($model === null) {
            return true;
        }

        $userId = (int) $CI->session->userdata('user_id');

        if ($CI->ion_auth->in_group('guru')) {
            if (in_array($class, ['rapor', 'bukurapor', 'walistruktur', 'pengumuman'], true)) {
                $isAjax = $this->isJsonExpectingRequest();
                $message = 'Menu ini dinonaktifkan karena dikelola melalui RDM / App Workspace.';

                return $this->abortForbidden(
                    $isAjax ? (string) json_encode(['status' => false, 'message' => $message], JSON_UNESCAPED_SLASHES) : $message,
                    $isAjax
                );
            }

            return $this->enforceTeacherScope($model, $userId, $class, $method, $segments);
        }

        if ($CI->ion_auth->in_group('siswa')) {
            $ssoActive = (bool) $CI->session->userdata('cbt_sso_active');
            $ssoMode = strtolower(trim((string) ($CI->session->userdata('cbt_sso_mode') ?? '')));
            $ssoEventSource = strtolower(trim((string) ($CI->session->userdata('cbt_sso_event_source') ?? '')));

            return $this->enforceStudentScope($model, $userId, $ssoActive, $class, $method, $segments, $ssoMode, $ssoEventSource);
        }

        return true;
    }

    public function post_controller(): void
    {
        $CI = $this->resolveCiInstance();
        if ($CI === null) {
            return;
        }

        [$class, $method] = $this->resolvePostControllerRoute($CI);

        $isStudentFinish = ($class === 'siswa' && in_array($method, ['selesaiujian', 'applyaction'], true));
        $isTeacherGrade = ($class === 'cbtnilai' && in_array($method, ['tandaikoreksi', 'tandaisemua', 'simpankoreksi', 'simpankoreksiessai'], true));

        if (! $isStudentFinish && ! $isTeacherGrade) {
            return;
        }

        $model = $this->resolveCiIntegrationModel($CI);
        if ($model === null) {
            return;
        }

        $pairs = $this->extractTargetPairsForPostController($class, $method);
        if ($pairs === []) {
            return;
        }

        $enqueuedAttemptIds = [];
        foreach ($pairs as $pair) {
            if ($model->getExamEventByJadwal($pair['id_jadwal']) === null) {
                continue;
            }
            $isRegrade = $isTeacherGrade;
            $res = $model->finalizeOrUpdateAttempt($pair['id_jadwal'], $pair['id_siswa'], $isRegrade);
            if ($res !== null && ! empty($res['outbox_id']) && ! empty($res['attempt']['attempt_id'])) {
                $enqueuedAttemptIds[] = (string) $res['attempt']['attempt_id'];
            }
        }

        if ($enqueuedAttemptIds !== []) {
            $this->bestEffortFlushOutbox($CI, $model, array_values(array_unique($enqueuedAttemptIds)));
        }
    }

    public function log_queries_guarded(): void
    {
        $CI = $this->resolveCiInstance();
        if ($CI === null || ! isset($CI->router)) {
            return;
        }

        $class = strtolower((string) ($CI->router->class ?? ''));
        if (in_array($class, ['integration_api', 'sso'], true)) {
            return;
        }

        $dbLogPath = (defined('APPPATH') ? APPPATH : dirname(__DIR__) . DIRECTORY_SEPARATOR) . 'hooks' . DIRECTORY_SEPARATOR . 'Db_log.php';
        if (is_file($dbLogPath)) {
            if (! class_exists('Db_log', false)) {
                require_once $dbLogPath;
            }
            if (class_exists('Db_log', false)) {
                $logger = new Db_log();
                $logger->logQueries();
            }
        }
    }

    /**
     * @param array<int, string> $segments
     */
    private function guardLocalAuthInPreController(Integration_model $model, string $method, array $segments): bool
    {
        if ($method === 'cek_login') {
            $identity = trim((string) ($_POST['identity'] ?? ''));
            if (! $model->isActiveAdminUsername($identity)) {
                return $this->abortForbidden(
                    json_encode([
                        'status' => false,
                        'failed' => 'Login lokal dinonaktifkan. Gunakan SSO Workspace.',
                    ], JSON_UNESCAPED_SLASHES),
                    true
                );
            }

            return true;
        }

        if ($method === 'forgot_password') {
            $requestMethod = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
            if ($requestMethod === 'POST' || isset($_POST['identity'])) {
                $identity = trim((string) ($_POST['identity'] ?? ''));
                if (! $model->isActiveAdminUsername($identity)) {
                    return $this->abortForbidden('Reset password lokal hanya tersedia untuk akun admin darurat.', false);
                }
            }

            return true;
        }

        if ($method === 'reset_password') {
            $code = (string) ($segments[3] ?? ($_GET['code'] ?? ($_POST['code'] ?? '')));
            $selector = $code !== '' ? explode('.', $code)[0] : '';
            $userId = (int) ($_POST['user_id'] ?? 0);

            if (! $model->isActiveAdminResetTarget($selector, $userId)) {
                return $this->abortForbidden('Reset password lokal hanya tersedia untuk akun admin darurat.', false);
            }

            return true;
        }

        return true;
    }

    /**
     * @param array<int, string> $segments
     */
    private function archiveAttemptsBeforeReset(Integration_model $model, string $method, array $segments): void
    {
        if ($method === 'applyaction') {
            $idJadwal = (int) ($_POST['jadwal'] ?? ($_POST['id_jadwal'] ?? 0));
            if ($idJadwal <= 0) {
                return;
            }

            $aksiRaw = (string) ($_POST['aksi'] ?? '');
            $aksi = json_decode($aksiRaw, true);
            if (! is_array($aksi)) {
                return;
            }

            $studentIds = [];
            if (is_array($aksi['ulang'] ?? null)) {
                foreach ($aksi['ulang'] as $sid) {
                    $idSiswa = (int) $sid;
                    if ($idSiswa > 0) {
                        $studentIds[] = $idSiswa;
                    }
                }
            }

            if (is_array($aksi['hapus'] ?? null)) {
                $suffix = '0' . $idJadwal;
                foreach ($aksi['hapus'] as $entry) {
                    $entryStr = (string) $entry;
                    if ($entryStr !== '' && str_ends_with($entryStr, $suffix)) {
                        $prefix = substr($entryStr, 0, -strlen($suffix));
                        $idSiswa = (int) $prefix;
                        if ($idSiswa > 0) {
                            $studentIds[] = $idSiswa;
                        }
                    }
                }
            }

            foreach (array_values(array_unique($studentIds)) as $idSiswa) {
                $model->archiveActiveAttempt($idJadwal, $idSiswa);
            }

            return;
        }

        if ($method === 'ulangiujian') {
            $idJadwal = (int) ($_POST['id_jadwal'] ?? ($_POST['jadwal'] ?? ($_GET['id_jadwal'] ?? ($_GET['jadwal'] ?? 0))));
            $idSiswa = (int) ($_POST['id_siswa'] ?? ($_POST['siswa'] ?? ($_GET['id_siswa'] ?? ($_GET['siswa'] ?? 0))));

            if ($idJadwal > 0 && $idSiswa > 0) {
                $model->archiveActiveAttempt($idJadwal, $idSiswa);

                return;
            }

            $seg3 = (int) ($segments[3] ?? 0);
            $seg4 = (int) ($segments[4] ?? 0);

            if ($seg3 > 0 && $seg4 > 0) {
                // Check which segment order matches an active attempt or cbt_durasi_siswa row
                $matchFirstOrder = $model->getLatestActiveAttempt($seg3, $seg4) !== null
                    || $model->fetchOne('SELECT id_durasi FROM cbt_durasi_siswa WHERE id_jadwal = ? AND id_siswa = ? LIMIT 1', [$seg3, $seg4]) !== null;

                if ($matchFirstOrder) {
                    $model->archiveActiveAttempt($seg3, $seg4);
                } else {
                    $matchSecondOrder = $model->getLatestActiveAttempt($seg4, $seg3) !== null
                        || $model->fetchOne('SELECT id_durasi FROM cbt_durasi_siswa WHERE id_jadwal = ? AND id_siswa = ? LIMIT 1', [$seg4, $seg3]) !== null;
                    if ($matchSecondOrder) {
                        $model->archiveActiveAttempt($seg4, $seg3);
                    }
                }
            }
        }
    }

    /**
     * @param array<int, string> $segments
     */
    private function enforceTeacherScope(
        Integration_model $model,
        int $userId,
        string $class,
        string $method,
        array $segments
    ): bool {
        $guardedControllers = ['cbtbanksoal', 'cbtjadwal', 'cbtnilai', 'cbtstatus', 'cbtanalisis', 'cbtrekap', 'cbtcetak'];
        if (! in_array($class, $guardedControllers, true)) {
            return true;
        }

        $scope = $model->getTeacherAccessScope($userId);
        $idGuru = $scope['id_guru'];
        $syncedBankIds = $scope['synced_bank_ids'];
        $syncedJadwalIds = $scope['synced_jadwal_ids'];
        $ownLocalBankIds = $scope['own_local_bank_ids'];
        $ownLocalJadwalIds = $scope['own_local_jadwal_ids'];
        $accessibleBankIds = $scope['accessible_bank_ids'];
        $accessibleJadwalIds = $scope['accessible_jadwal_ids'];

        if ($class === 'cbtbanksoal') {
            if ($method === 'addbank') {
                if ($idGuru === null || $idGuru <= 0) {
                    return $this->abortForbidden('Akun guru belum terhubung untuk membuat bank soal.', false);
                }

                return true;
            }

            if ($method === 'savebank') {
                $targetBankIds = $this->extractIdsFromRequest(['id_bank', 'bank_id', 'bank'], $segments[3] ?? null);
                if ($targetBankIds === []) {
                    if ($idGuru === null || $idGuru <= 0) {
                        return $this->abortForbidden('Akun guru belum terhubung untuk membuat bank soal.', false);
                    }
                    if (
                        isset($_POST['guru'])
                        && is_numeric($_POST['guru'])
                        && (int) $_POST['guru'] > 0
                        && (int) $_POST['guru'] !== $idGuru
                    ) {
                        return $this->abortForbidden('Anda hanya dapat membuat bank soal atas nama akun guru Anda sendiri.', false);
                    }

                    return true;
                }

                foreach ($targetBankIds as $bankId) {
                    if (! in_array($bankId, $accessibleBankIds, true)) {
                        return $this->abortForbidden('Anda tidak ditugaskan pada bank soal ini.', false);
                    }
                }

                return true;
            }

            if (in_array($method, ['deletebank', 'deleteallbank'], true)) {
                $targetBankIds = $this->extractIdsFromRequest(['id_bank', 'bank_id', 'bank', 'ids', 'checked'], $segments[3] ?? null);
                if ($targetBankIds === []) {
                    return $this->abortForbidden('Akses bank soal tidak diizinkan.', false);
                }
                foreach ($targetBankIds as $bankId) {
                    if (in_array($bankId, $syncedBankIds, true)) {
                        return $this->abortForbidden('Bank soal sinkronisasi Workspace tidak dapat dihapus oleh guru.', false);
                    }
                    if (! in_array($bankId, $ownLocalBankIds, true)) {
                        return $this->abortForbidden('Anda tidak ditugaskan pada bank soal ini.', false);
                    }
                }

                return true;
            }

            $bankRestrictedMethods = [
                'editbank', 'detail', 'buatsoal', 'soal', 'importsoal', 'getsoalsiswa',
                'copybanksoal', 'savesoal', 'hapussoal', 'tambahsoal', 'uploadfile',
            ];

            if (in_array($method, $bankRestrictedMethods, true)) {
                $targetBankIds = $this->extractIdsFromRequest(['id_bank', 'bank_id', 'bank', 'ids', 'checked'], $segments[3] ?? null);
                if ($targetBankIds === [] && in_array($method, ['uploadfile', 'hapussoal'], true)) {
                    $soalIds = $this->extractIdsFromRequest(['id_soal', 'soal_id'], null);
                    foreach ($soalIds as $soalId) {
                        $mappedBankId = $model->findBankIdBySoalId($soalId);
                        if ($mappedBankId !== null) {
                            $targetBankIds[] = $mappedBankId;
                        }
                    }
                    $targetBankIds = array_values(array_unique($targetBankIds));
                }
                if ($targetBankIds === []) {
                    return $this->abortForbidden('Akses bank soal tidak diizinkan.', false);
                }
                foreach ($targetBankIds as $bankId) {
                    if (! in_array($bankId, $accessibleBankIds, true)) {
                        return $this->abortForbidden('Anda tidak ditugaskan pada bank soal ini.', false);
                    }
                }
            }

            return true;
        }

        if ($class === 'cbtjadwal') {
            if ($method === 'add') {
                $segId = (int) ($segments[3] ?? 0);
                if ($segId <= 0) {
                    if ($idGuru === null || $idGuru <= 0) {
                        return $this->abortForbidden('Akun guru belum terhubung untuk membuat jadwal.', false);
                    }

                    return true;
                }
                if (! in_array($segId, $accessibleJadwalIds, true)) {
                    return $this->abortForbidden('Pembuatan atau perubahan jadwal di luar penugasan Anda tidak diizinkan.', false);
                }

                return true;
            }

            if ($method === 'savejadwal') {
                $targetJadwalIds = $this->extractIdsFromRequest(['id_jadwal', 'jadwal'], $segments[3] ?? null);
                $targetBankIds = $this->extractIdsFromRequest(['id_bank', 'bank_id', 'bank'], null);

                if ($targetJadwalIds === []) {
                    if ($idGuru === null || $idGuru <= 0 || $targetBankIds === []) {
                        return $this->abortForbidden('Jadwal baru hanya dapat menggunakan bank soal Ulangan Harian milik Anda sendiri.', false);
                    }
                    foreach ($targetBankIds as $bid) {
                        if (! in_array($bid, $ownLocalBankIds, true)) {
                            return $this->abortForbidden('Jadwal baru hanya dapat menggunakan bank soal Ulangan Harian milik Anda sendiri.', false);
                        }
                    }

                    return true;
                }

                foreach ($targetJadwalIds as $jid) {
                    if (! in_array($jid, $accessibleJadwalIds, true)) {
                        return $this->abortForbidden('Anda tidak ditugaskan pada jadwal ujian ini.', false);
                    }
                }
                foreach ($targetBankIds as $bid) {
                    if (! in_array($bid, $accessibleBankIds, true)) {
                        return $this->abortForbidden('Anda tidak ditugaskan pada bank soal jadwal ini.', false);
                    }
                }

                return true;
            }

            if (in_array($method, ['deletejadwal', 'deletealljadwal'], true)) {
                $targetJadwalIds = $this->extractIdsFromRequest(['id_jadwal', 'jadwal', 'checked'], $segments[3] ?? null);
                if ($targetJadwalIds === []) {
                    return $this->abortForbidden('Akses jadwal tidak diizinkan.', false);
                }
                foreach ($targetJadwalIds as $jid) {
                    if (in_array($jid, $syncedJadwalIds, true)) {
                        return $this->abortForbidden('Jadwal ujian sinkronisasi Workspace tidak dapat dihapus oleh guru.', false);
                    }
                    if (! in_array($jid, $ownLocalJadwalIds, true)) {
                        return $this->abortForbidden('Anda tidak ditugaskan pada jadwal ujian ini.', false);
                    }
                }

                return true;
            }

            if ($method === 'edit') {
                $targetJadwalIds = $this->extractIdsFromRequest(['id_jadwal', 'jadwal', 'checked'], $segments[3] ?? null);
                $targetBankIds = $this->extractIdsFromRequest(['id_bank', 'bank_id', 'bank'], null);

                if ($targetJadwalIds === [] && $targetBankIds === []) {
                    return $this->abortForbidden('Akses jadwal tidak diizinkan.', false);
                }
                foreach ($targetJadwalIds as $jid) {
                    if (! in_array($jid, $accessibleJadwalIds, true)) {
                        return $this->abortForbidden('Anda tidak ditugaskan pada jadwal ujian ini.', false);
                    }
                }
                foreach ($targetBankIds as $bid) {
                    if (! in_array($bid, $accessibleBankIds, true)) {
                        return $this->abortForbidden('Anda tidak ditugaskan pada bank soal jadwal ini.', false);
                    }
                }
            }

            return true;
        }

        // cbtnilai, cbtstatus, cbtanalisis, cbtrekap, cbtcetak
        $targetJadwalIds = $this->extractIdsFromRequest(['id_jadwal', 'jadwal', 'checked'], is_numeric($segments[3] ?? null) ? $segments[3] : null);
        $targetBankIds = $this->extractIdsFromRequest(['id_bank', 'bank_id', 'bank'], null);

        $mutatingMethods = ['tandaikoreksi', 'tandaisemua', 'simpankoreksi', 'simpankoreksiessai', 'applyaction', 'ulangirekap', 'savekoreksi'];
        if (in_array($method, $mutatingMethods, true) && $targetJadwalIds === [] && $targetBankIds === []) {
            return $this->abortForbidden('Target jadwal tidak valid atau tidak diizinkan.', false);
        }

        foreach ($targetJadwalIds as $jid) {
            if (! in_array($jid, $accessibleJadwalIds, true)) {
                return $this->abortForbidden('Anda tidak memiliki akses ke jadwal ujian ini.', false);
            }
        }
        foreach ($targetBankIds as $bid) {
            if (! in_array($bid, $accessibleBankIds, true)) {
                return $this->abortForbidden('Anda tidak memiliki akses ke bank soal ini.', false);
            }
        }

        return true;
    }

    /**
     * @param array<int, string> $segments
     */
    private function enforceStudentScope(
        Integration_model $model,
        int $userId,
        bool $ssoActive,
        string $class,
        string $method,
        array $segments,
        string $ssoMode = '',
        string $ssoEventSource = ''
    ): bool {
        $studentScope = $model->getAllowedScheduleIdsForStudentUser($userId);
        if (! $ssoActive && ! $studentScope['is_linked']) {
            return true;
        }

        if ($class === 'sso' || ($class === 'auth' && $method === 'logout')) {
            return true;
        }

        if (! empty($studentScope['is_temporary'])) {
            $isExpired = false;
            if (! empty($studentScope['expires_at'])) {
                try {
                    $tz = new DateTimeZone('Asia/Jakarta');
                    $expiresAt = new DateTimeImmutable((string) $studentScope['expires_at'], $tz);
                    $nowTs = isset($this->testContext['now_timestamp']) && is_int($this->testContext['now_timestamp'])
                        ? $this->testContext['now_timestamp']
                        : time();
                    if ($nowTs > $expiresAt->getTimestamp()) {
                        $isExpired = true;
                    }
                } catch (Throwable $e) {
                    $isExpired = true;
                }
            }

            if (empty($studentScope['is_active']) || $isExpired) {
                $ci = $this->resolveCiInstance();
                if ($ci !== null && isset($ci->session) && is_object($ci->session) && method_exists($ci->session, 'sess_destroy')) {
                    $ci->session->sess_destroy();
                }

                return $this->abortForbidden('Akses sementara peserta ujian telah berakhir atau dinonaktifkan.', false);
            }

            if ($class !== 'siswa') {
                return $this->abortForbidden('Akses halaman non-ujian dinonaktifkan untuk peserta kompetisi.', false);
            }

            $tempAllowedMethods = [
                'konfirmasi', 'penilaian', 'validasisiswa',
                'loadnomorsoal', 'savejawaban', 'selesaiujian', 'leavecbt',
            ];
            if (! in_array($method, $tempAllowedMethods, true)) {
                return $this->abortForbidden('Akses fitur ini dinonaktifkan untuk peserta kompetisi.', false);
            }

            $allowedJadwalIds = $studentScope['allowed_jadwal_ids'];
            $targetJadwalIds = $this->extractIdsFromRequest(['jadwal', 'id_jadwal'], null);
            if (in_array($method, ['konfirmasi', 'penilaian'], true) && is_numeric($segments[3] ?? null)) {
                $targetJadwalIds[] = (int) $segments[3];
            }

            foreach (array_values(array_unique($targetJadwalIds)) as $jid) {
                if ($jid > 0 && ! in_array($jid, $allowedJadwalIds, true)) {
                    return $this->abortForbidden('Anda tidak terdaftar pada jadwal ujian ini.', false);
                }
            }

            return true;
        }

        $syncedJadwalIds = $model->getSyncedBankAndScheduleIds()['synced_jadwal_ids'];

        if ($ssoMode === 'lms') {
            if ($class === 'dashboard') {
                return true;
            }

            if ($class !== 'siswa') {
                return $this->abortForbidden('Akses halaman non-siswa dinonaktifkan.', false);
            }

            $allowedJadwalIds = $studentScope['allowed_jadwal_ids'];
            $examMethods = ['konfirmasi', 'penilaian', 'validasisiswa', 'loadnomorsoal', 'savejawaban', 'selesaiujian'];
            if (in_array($method, $examMethods, true)) {
                $targetJadwalIds = $this->extractIdsFromRequest(['jadwal', 'id_jadwal'], null);
                if (in_array($method, ['konfirmasi', 'penilaian'], true) && is_numeric($segments[3] ?? null)) {
                    $targetJadwalIds[] = (int) $segments[3];
                }
                foreach (array_values(array_unique($targetJadwalIds)) as $jid) {
                    if ($jid > 0 && in_array($jid, $syncedJadwalIds, true) && ! in_array($jid, $allowedJadwalIds, true)) {
                        return $this->abortForbidden('Anda tidak terdaftar pada jadwal ujian ini.', false);
                    }
                }
            }

            return true;
        }

        if ($class !== 'siswa') {
            return $this->abortForbidden('Akses halaman non-CBT dinonaktifkan untuk peserta SSO.', false);
        }

        $allowedMethods = [
            'index', 'cbt', 'konfirmasi', 'penilaian', 'validasisiswa',
            'loadnomorsoal', 'savejawaban', 'selesaiujian', 'leavecbt',
        ];
        if (! in_array($method, $allowedMethods, true)) {
            return $this->abortForbidden('Akses fitur ini dinonaktifkan untuk peserta ujian.', false);
        }

        $allowedJadwalIds = $studentScope['allowed_jadwal_ids'];
        $targetJadwalIds = $this->extractIdsFromRequest(['jadwal', 'id_jadwal'], null);
        if (in_array($method, ['konfirmasi', 'penilaian'], true) && is_numeric($segments[3] ?? null)) {
            $targetJadwalIds[] = (int) $segments[3];
        }

        foreach (array_values(array_unique($targetJadwalIds)) as $jid) {
            if ($jid > 0) {
                $mustCheckRoster = ($ssoEventSource !== 'portal_cbt') || in_array($jid, $syncedJadwalIds, true);
                if ($mustCheckRoster && ! in_array($jid, $allowedJadwalIds, true)) {
                    return $this->abortForbidden('Anda tidak terdaftar pada jadwal ujian ini.', false);
                }
            }
        }

        return true;
    }

    /**
     * @return array<int, array{id_jadwal:int, id_siswa:int}>
     */
    private function extractTargetPairsForPostController(string $class, string $method): array
    {
        $pairs = [];

        if ($class === 'siswa' && $method === 'selesaiujian') {
            $idJadwal = (int) ($_POST['jadwal'] ?? ($_POST['id_jadwal'] ?? 0));
            $idSiswa = (int) ($_POST['siswa'] ?? ($_POST['id_siswa'] ?? 0));
            if ($idJadwal > 0 && $idSiswa > 0) {
                $pairs[] = ['id_jadwal' => $idJadwal, 'id_siswa' => $idSiswa];
            }

            return $pairs;
        }

        if ($class === 'siswa' && $method === 'applyaction') {
            $idJadwal = (int) ($_POST['jadwal'] ?? ($_POST['id_jadwal'] ?? 0));
            $aksi = json_decode((string) ($_POST['aksi'] ?? ''), true);
            if ($idJadwal <= 0 || ! is_array($aksi)) {
                return [];
            }

            $forcedStudents = [];
            if (is_array($aksi['force'] ?? null)) {
                $suffix = '0' . $idJadwal;
                foreach ($aksi['force'] as $entry) {
                    $entryStr = (string) $entry;
                    if ($entryStr !== '' && str_ends_with($entryStr, $suffix)) {
                        $sid = (int) substr($entryStr, 0, -strlen($suffix));
                        if ($sid > 0) {
                            $forcedStudents[] = $sid;
                        }
                    }
                }
            }
            if ($forcedStudents === [] && is_array($aksi['log'] ?? null) && ! empty($aksi['force'])) {
                foreach ($aksi['log'] as $sid) {
                    $idSiswa = (int) $sid;
                    if ($idSiswa > 0) {
                        $forcedStudents[] = $idSiswa;
                    }
                }
            }

            foreach (array_values(array_unique($forcedStudents)) as $sid) {
                $pairs[] = ['id_jadwal' => $idJadwal, 'id_siswa' => $sid];
            }

            return $pairs;
        }

        if ($class === 'cbtnilai' && in_array($method, ['tandaikoreksi', 'simpankoreksi'], true)) {
            $idJadwal = (int) ($_POST['jadwal'] ?? ($_POST['id_jadwal'] ?? 0));
            $idSiswa = (int) ($_POST['siswa'] ?? ($_POST['id_siswa'] ?? 0));
            if ($idJadwal > 0 && $idSiswa > 0) {
                $pairs[] = ['id_jadwal' => $idJadwal, 'id_siswa' => $idSiswa];
            }

            return $pairs;
        }

        if ($class === 'cbtnilai' && $method === 'tandaisemua') {
            $idJadwal = (int) ($_POST['id_jadwal'] ?? ($_POST['jadwal'] ?? 0));
            $ids = $_POST['ids'] ?? [];
            if ($idJadwal > 0 && is_array($ids)) {
                foreach ($ids as $sid => $status) {
                    $idSiswa = (int) $sid;
                    if ($idSiswa > 0 && (string) $status !== '2') {
                        $pairs[] = ['id_jadwal' => $idJadwal, 'id_siswa' => $idSiswa];
                    }
                }
            }

            return $pairs;
        }

        if ($class === 'cbtnilai' && $method === 'simpankoreksiessai') {
            $idJadwal = (int) ($_POST['jadwal'] ?? ($_POST['id_jadwal'] ?? 0));
            $nilaiList = json_decode((string) ($_POST['nilai'] ?? ''), true);
            if (is_array($nilaiList)) {
                foreach ($nilaiList as $item) {
                    if (! is_array($item)) {
                        continue;
                    }
                    $sid = (int) ($item['id_siswa'] ?? 0);
                    $jid = (int) ($item['id_jadwal'] ?? $idJadwal);
                    if ($jid > 0 && $sid > 0) {
                        $pairs[] = ['id_jadwal' => $jid, 'id_siswa' => $sid];
                    }
                }
            }

            return $pairs;
        }

        return [];
    }

    /**
     * @param array<int, string> $attemptIds
     */
    private function bestEffortFlushOutbox(object $CI, Integration_model $model, array $attemptIds): void
    {
        try {
            if (! class_exists('Integration_client', false)) {
                $clientPath = (defined('APPPATH') ? APPPATH : dirname(__DIR__) . DIRECTORY_SEPARATOR) . 'libraries' . DIRECTORY_SEPARATOR . 'Integration_client.php';
                if (is_file($clientPath)) {
                    require_once $clientPath;
                }
            }

            if (! class_exists('Integration_client', false)) {
                return;
            }

            $client = isset($CI->integration_client) && $CI->integration_client instanceof Integration_client
                ? $CI->integration_client
                : new Integration_client();

            if (! method_exists($client, 'sendResult')) {
                return;
            }

            foreach ($attemptIds as $attemptId) {
                $dueRows = $model->getDueOutbox(10, $attemptId, false);
                foreach ($dueRows as $row) {
                    $payload = json_decode((string) ($row['payload_json'] ?? ''), true);
                    if (! is_array($payload)) {
                        continue;
                    }
                    $response = $client->sendResult($payload, 3);
                    if (! empty($response['ok'])) {
                        $model->markOutboxSent((int) $row['id']);
                    } else {
                        $httpStatus = (int) ($response['status'] ?? 0);
                        $errorParts = [];
                        $rawError = trim((string) ($response['error'] ?? ''));
                        if ($rawError !== '') {
                            $errorParts[] = $rawError;
                        }
                        if (is_array($response['json'] ?? null)) {
                            $jsonCode = trim((string) ($response['json']['code'] ?? ''));
                            $jsonMessage = trim((string) ($response['json']['message'] ?? ''));
                            if ($jsonCode !== '') {
                                $errorParts[] = $jsonCode;
                            }
                            if ($jsonMessage !== '') {
                                $errorParts[] = $jsonMessage;
                            }
                        }
                        $errorDetail = $errorParts !== []
                            ? implode(': ', array_values(array_unique($errorParts)))
                            : ('HTTP ' . $httpStatus);
                        $permanent = ($httpStatus === 422);

                        $model->markOutboxFailed(
                            (int) $row['id'],
                            $errorDetail,
                            (int) ($row['attempts'] ?? 0),
                            $permanent
                        );
                    }
                }
            }
        } catch (Throwable) {
            // Keep outbox row pending/failed for CLI retry cron
        }
    }

    /**
     * @param array<int, string> $keys
     * @return array<int, int>
     */
    private function extractIdsFromRequest(array $keys, $segmentFallback): array
    {
        $ids = [];
        if ($segmentFallback !== null && is_numeric($segmentFallback) && (int) $segmentFallback > 0) {
            $ids[] = (int) $segmentFallback;
        }

        foreach ($keys as $key) {
            foreach ([$_POST[$key] ?? null, $_GET[$key] ?? null] as $raw) {
                if ($raw === null || $raw === '') {
                    continue;
                }
                if (is_array($raw)) {
                    foreach ($raw as $k => $v) {
                        $candidate = is_numeric($v) ? (int) $v : (is_numeric($k) ? (int) $k : 0);
                        if ($candidate > 0) {
                            $ids[] = $candidate;
                        }
                    }
                } elseif (is_string($raw) && str_starts_with(trim($raw), '[')) {
                    $decoded = json_decode($raw, true);
                    if (is_array($decoded)) {
                        foreach ($decoded as $v) {
                            if (is_numeric($v) && (int) $v > 0) {
                                $ids[] = (int) $v;
                            }
                        }
                    }
                } elseif (is_numeric($raw) && (int) $raw > 0) {
                    $ids[] = (int) $raw;
                }
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * @return array{0:string, 1:string, 2:array<int, string>}
     */
    private function resolvePreControllerRoute(): array
    {
        if ($this->testContext !== null) {
            return [
                strtolower((string) ($this->testContext['class'] ?? '')),
                strtolower((string) ($this->testContext['method'] ?? 'index')),
                $this->testContext['segments'] ?? [],
            ];
        }

        $class = '';
        $method = 'index';
        $segments = [];

        if (function_exists('load_class')) {
            $RTR = &load_class('Router', 'core');
            $URI = &load_class('URI', 'core');
            $class = strtolower((string) ($RTR->class ?? ''));
            $method = strtolower((string) ($RTR->method ?? 'index'));
            if (is_object($URI) && method_exists($URI, 'segment_array')) {
                $segments = $URI->segment_array();
            }
        }

        return [$class, $method, $segments];
    }

    /**
     * @return array{0:string, 1:string, 2:array<int, string>}
     */
    private function resolvePostControllerRoute(object $CI): array
    {
        if ($this->testContext !== null) {
            return [
                strtolower((string) ($this->testContext['class'] ?? '')),
                strtolower((string) ($this->testContext['method'] ?? 'index')),
                $this->testContext['segments'] ?? [],
            ];
        }

        $class = isset($CI->router) ? strtolower((string) ($CI->router->class ?? '')) : '';
        $method = isset($CI->router) ? strtolower((string) ($CI->router->method ?? 'index')) : 'index';
        $segments = (isset($CI->uri) && method_exists($CI->uri, 'segment_array')) ? $CI->uri->segment_array() : [];

        return [$class, $method, $segments];
    }

    private function resolveCiInstance(): ?object
    {
        if (isset($this->testContext['ci']) && is_object($this->testContext['ci'])) {
            return $this->testContext['ci'];
        }

        if (function_exists('get_instance')) {
            $ci = &get_instance();

            return is_object($ci) ? $ci : null;
        }

        return null;
    }

    private function resolveCiIntegrationModel(object $CI): ?Integration_model
    {
        if ($this->testConnection !== null) {
            return $this->makeIntegrationModel($this->testConnection);
        }

        if (isset($CI->integration_model) && $CI->integration_model instanceof Integration_model) {
            return $CI->integration_model;
        }

        if (isset($CI->Integration_model) && $CI->Integration_model instanceof Integration_model) {
            return $CI->Integration_model;
        }

        if (isset($CI->load) && method_exists($CI->load, 'model')) {
            $CI->load->model('Integration_model');
            if (isset($CI->Integration_model) && $CI->Integration_model instanceof Integration_model) {
                return $CI->Integration_model;
            }
        }

        return null;
    }

    private function makeIntegrationModel($connection): Integration_model
    {
        if (! class_exists('Integration_model', false)) {
            $modelPath = (defined('APPPATH') ? APPPATH : dirname(__DIR__) . DIRECTORY_SEPARATOR) . 'models' . DIRECTORY_SEPARATOR . 'Integration_model.php';
            require_once $modelPath;
        }

        return new Integration_model($connection);
    }

    private function openLightweightMysqli(): ?mysqli
    {
        $configPath = (defined('APPPATH') ? APPPATH : dirname(__DIR__) . DIRECTORY_SEPARATOR) . 'config' . DIRECTORY_SEPARATOR . 'database.php';
        if (! is_file($configPath)) {
            return null;
        }

        $db = [];
        include $configPath;
        $cfg = $db['default'] ?? null;
        if (! is_array($cfg)) {
            return null;
        }

        $host = (string) ($cfg['hostname'] ?? 'localhost');
        $user = (string) ($cfg['username'] ?? '');
        $pass = (string) ($cfg['password'] ?? '');
        $name = (string) ($cfg['database'] ?? '');
        $port = isset($cfg['port']) ? (int) $cfg['port'] : 3306;

        mysqli_report(MYSQLI_REPORT_OFF);
        $conn = @new mysqli($host, $user, $pass, $name, $port);
        if ($conn->connect_errno !== 0) {
            return null;
        }

        $conn->set_charset('utf8mb4');

        return $conn;
    }

    private function isReadonlySyncedModulesEnabled(object $CI): bool
    {
        if (isset($this->testContext['readonly_synced_modules'])) {
            return (bool) $this->testContext['readonly_synced_modules'];
        }

        if (isset($CI->config) && is_object($CI->config) && method_exists($CI->config, 'item')) {
            $cfg = $CI->config->item('integration');
            if (is_array($cfg) && array_key_exists('readonly_synced_modules', $cfg)) {
                return (bool) $cfg['readonly_synced_modules'];
            }
        }

        $configFile = (defined('APPPATH') ? APPPATH : dirname(__DIR__) . DIRECTORY_SEPARATOR) . 'config' . DIRECTORY_SEPARATOR . 'integration.php';
        if (is_file($configFile)) {
            $loaded = require $configFile;
            if (is_array($loaded) && array_key_exists('readonly_synced_modules', $loaded)) {
                return (bool) $loaded['readonly_synced_modules'];
            }
        }

        return true;
    }

    private function enforceSyncedReadOnlyGuard(string $class, string $method): bool
    {
        $readonlyControllers = [
            'datatahun',
            'datamapel',
            'datasiswa',
            'datakelas',
            'dataguru',
            'cbtjenis',
            'cbtsesi',
            'cbtruang',
            'cbtsesisiswa',
            'cbtnomorpeserta',
            'cbtalokasi',
            'settings',
            'guruview',
            'walisiswa',
            'kelasjadwal',
        ];

        if (! in_array($class, $readonlyControllers, true)) {
            return true;
        }

        $m = strtolower(trim($method));
        $exactMutationMethods = [
            'create', 'add', 'edit', 'update', 'save', 'simpan', 'delete', 'hapus',
            'import', 'do_import', 'upload', 'aktifkan', 'nonaktifkan', 'ganti',
            'copy', 'reset', 'set', 'ubah', 'buat', 'proses', 'store', 'destroy',
            'toggle', 'remove', 'clear', 'truncate', 'restore', 'move', 'assign',
        ];
        $mutationPrefixes = [
            'hapus', 'simpan', 'save', 'update', 'delete', 'add', 'edit',
            'create', 'import', 'upload', 'aktifkan', 'ganti', 'reset',
            'ubah', 'set', 'copy', 'nonaktifkan', 'remove', 'do_import',
        ];

        $isMutation = in_array($m, $exactMutationMethods, true);
        if (! $isMutation) {
            foreach ($mutationPrefixes as $prefix) {
                if (str_starts_with($m, $prefix)) {
                    $isMutation = true;
                    break;
                }
            }
        }

        if (! $isMutation) {
            return true;
        }

        $isAjax = $this->isJsonExpectingRequest();
        $message = 'Data ini dikelola dari App Workspace (Hanya Baca). Ubah data di App lalu lakukan sinkronisasi.';

        return $this->abortForbidden(
            $isAjax ? (string) json_encode(['status' => false, 'message' => $message], JSON_UNESCAPED_SLASHES) : $message,
            $isAjax
        );
    }

    private function isJsonExpectingRequest(): bool
    {
        $xRequestedWith = strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? ''));
        $accept = strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? ''));
        $requestMethod = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));

        return $xRequestedWith === 'xmlhttprequest'
            || str_contains($accept, 'application/json')
            || $requestMethod === 'POST';
    }

    private function abortForbidden(string $body, bool $json): bool
    {
        $this->lastResponse = [
            'status' => 403,
            'body' => $body,
        ];

        if ($this->testMode) {
            return false;
        }

        if (! headers_sent()) {
            http_response_code(403);
            header('Cache-Control: private, no-store, max-age=0');
            header($json ? 'Content-Type: application/json; charset=utf-8' : 'Content-Type: text/plain; charset=utf-8');
        }

        echo $body;
        exit;
    }

    private function abortServiceUnavailable(string $body, bool $json): bool
    {
        $this->lastResponse = [
            'status' => 503,
            'body' => $body,
        ];

        if ($this->testMode) {
            return false;
        }

        if (! headers_sent()) {
            http_response_code(503);
            header('Cache-Control: private, no-store, max-age=0');
            header($json ? 'Content-Type: application/json; charset=utf-8' : 'Content-Type: text/plain; charset=utf-8');
        }

        echo $body;
        exit;
    }
}
