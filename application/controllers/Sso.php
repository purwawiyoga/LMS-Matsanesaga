<?php

if (PHP_SAPI !== 'cli' && ! defined('BASEPATH')) {
    exit('No direct script access allowed');
}

if (! class_exists('CI_Controller', false)) {
    if (defined('BASEPATH') && is_file(BASEPATH . 'core/Controller.php')) {
        require_once BASEPATH . 'core/Controller.php';
    } else {
        class CI_Controller
        {
            public function __construct()
            {
            }
        }
    }
}

class Sso extends CI_Controller
{
    private bool $testMode = false;

    /** @var Integration_model|null */
    private ?Integration_model $integrationModel = null;

    /** @var Integration_client|null */
    private ?Integration_client $integrationClient = null;

    /** @var object|null */
    private ?object $ssoSession = null;

    /** @var object|null */
    private ?object $ssoIonAuthModel = null;

    /** @var array<string, mixed> */
    private array $integrationConfig = [];

    private ?int $nowTimestampOverride = null;

    /** @var array{status:int, redirect:?string, body:?string}|null */
    private ?array $lastResult = null;

    /**
     * @param array<string, mixed> $deps
     */
    public function __construct(array $deps = [])
    {
        if ($deps !== []) {
            $this->testMode = (bool) ($deps['test_mode'] ?? true);
            $this->integrationModel = $deps['integration_model'] ?? null;
            $this->integrationClient = $deps['integration_client'] ?? null;
            $this->ssoSession = $deps['session'] ?? null;
            $this->ssoIonAuthModel = $deps['ion_auth_model'] ?? null;
            $this->integrationConfig = is_array($deps['config'] ?? null) ? $deps['config'] : $this->loadDefaultIntegrationConfig();
            if (isset($deps['now']) && is_int($deps['now'])) {
                $this->nowTimestampOverride = $deps['now'];
            }

            return;
        }

        parent::__construct();

        $this->load->model('Integration_model');
        $this->load->library('Integration_client');
        $this->load->library('ion_auth');
        $this->load->model('ion_auth_model');
        $this->load->helper('url');
        $this->config->load('integration', TRUE, TRUE);

        $loadedConfig = $this->config->item('integration');
        $this->integrationConfig = is_array($loadedConfig) ? $loadedConfig : $this->loadDefaultIntegrationConfig();
        $this->integrationModel = $this->Integration_model ?? null;
        $this->integrationClient = $this->integration_client ?? null;
        $this->ssoSession = $this->session ?? null;
        $this->ssoIonAuthModel = $this->ion_auth_model ?? null;
    }

    public function setTestMode(bool $enabled): self
    {
        $this->testMode = $enabled;

        return $this;
    }

    public function setNowTimestamp(?int $timestamp): self
    {
        $this->nowTimestampOverride = $timestamp;

        return $this;
    }

    /**
     * @return array{status:int, redirect:?string, body:?string}|null
     */
    public function getLastResult(): ?array
    {
        return $this->lastResult;
    }

    public function launch(): bool
    {
        $this->lastResult = null;
        $this->sendNoStoreHeaders();

        $ticket = trim($this->readTicketParam());
        if ($ticket === '' || strlen($ticket) < 16 || preg_match('/^[A-Za-z0-9._-]+$/', $ticket) !== 1) {
            return $this->abortError(401, 'Tiket SSO tidak ditemukan atau formatnya tidak valid.');
        }

        $client = $this->resolveClient();
        $model = $this->resolveModel();
        $session = $this->resolveSession();
        $ionAuthModel = $this->resolveIonAuthModel();

        if ($client === null || $model === null || $session === null || $ionAuthModel === null) {
            return $this->abortError(500, 'Komponen integrasi SSO GarudaCBT belum siap.');
        }

        $consumeResponse = $client->consumeSsoTicket($ticket);
        $decoded = $consumeResponse['json'] ?? null;

        if (empty($consumeResponse['ok']) || ! is_array($decoded)) {
            $status = (int) ($consumeResponse['status'] ?? 502);
            if ($status < 400 || $status > 599) {
                $status = 502;
            }
            $message = is_array($decoded) && isset($decoded['message'])
                ? (string) $decoded['message']
                : (string) ($consumeResponse['error'] ?? 'Tiket SSO gagal diverifikasi oleh Workspace.');

            return $this->abortError($status, $message);
        }

        $enabledSources = $this->getConfigList('enabled_event_sources', ['exam_schedule', 'competition_event', 'ppdb_selection']);
        $enabledAudiences = $this->getConfigList('enabled_audience_types', ['internal_student', 'external_participant']);
        $enabledParticipants = $this->getConfigList('enabled_participant_types', ['student', 'competition_participant', 'ppdb_applicant']);

        $eventSource = trim((string) ($decoded['event_source'] ?? ''));
        $audienceType = trim((string) ($decoded['audience_type'] ?? ''));
        $role = trim((string) ($decoded['role'] ?? ''));
        $workspaceEventId = trim((string) ($decoded['workspace_event_id'] ?? ''));

        $isPortalLaunch = in_array($eventSource, ['portal_lms', 'portal_cbt'], true);
        if ($isPortalLaunch) {
            return $this->launchPortal($model, $session, $ionAuthModel, $decoded, $eventSource, $workspaceEventId, $role, $enabledParticipants);
        }

        if (
            ! in_array($eventSource, $enabledSources, true)
            || ! in_array($audienceType, $enabledAudiences, true)
            || $workspaceEventId === ''
            || ! in_array($role, ['student', 'teacher'], true)
        ) {
            return $this->abortError(422, 'Tipe event, audiens, atau peran SSO tidak didukung.');
        }

        if ($role === 'student') {
            $participantType = trim((string) ($decoded['participant_type'] ?? ''));
            $workspaceParticipantId = trim((string) ($decoded['workspace_participant_id'] ?? ''));
            if (! in_array($participantType, $enabledParticipants, true) || $workspaceParticipantId === '') {
                return $this->abortError(422, 'Tipe peserta SSO tidak didukung.');
            }
        }

        $event = $model->getExamEventByWorkspace($eventSource, $workspaceEventId);
        if ($event === null) {
            return $this->abortError(403, 'Jadwal ujian belum tersinkronisasi di GarudaCBT.');
        }

        if ((string) ($event['audience_type'] ?? '') !== $audienceType) {
            return $this->abortError(403, 'Tipe audiens event SSO tidak cocok dengan konfigurasi jadwal ujian.');
        }

        if ($role === 'student') {
            return $this->launchStudent($model, $session, $ionAuthModel, $event, $decoded);
        }

        return $this->launchTeacher($model, $session, $ionAuthModel, $event, $decoded);
    }

    /**
     * @param array<string, mixed> $event
     * @param array<string, mixed> $payload
     */
    private function launchStudent(
        Integration_model $model,
        object $session,
        object $ionAuthModel,
        array $event,
        array $payload
    ): bool {
        if ((int) ($event['grading_closed'] ?? 0) === 1) {
            return $this->abortError(403, 'Penilaian jadwal ujian ini telah ditutup. Akses ujian CBT tidak lagi tersedia.');
        }

        $participantType = trim((string) ($payload['participant_type'] ?? ''));
        $workspaceParticipantId = trim((string) ($payload['workspace_participant_id'] ?? ''));
        $participantCode = trim((string) ($payload['participant_code'] ?? ''));

        $studentLink = $model->findStudentLinkByParticipant($participantType, $workspaceParticipantId);
        if ($studentLink === null && $participantType === 'student' && preg_match('/^GARUDA-(\d+)$/', $participantCode, $garudaMatch) === 1) {
            $manualSiswaId = (int) $garudaMatch[1];
            if ($manualSiswaId > 0) {
                $candidateLink = $model->findStudentLinkBySiswaId($manualSiswaId);
                if (
                    $candidateLink !== null
                    && (string) ($candidateLink['participant_type'] ?? '') === 'student'
                    && (string) ($candidateLink['workspace_participant_id'] ?? '') === $workspaceParticipantId
                ) {
                    $studentLink = $candidateLink;
                }
            }
        }
        if ($studentLink === null || (int) ($studentLink['is_active'] ?? 0) !== 1) {
            return $this->abortError(403, 'Tautan peserta CBT tidak ditemukan atau tidak aktif.');
        }

        if ((int) ($studentLink['is_temporary'] ?? 0) === 1 && ! empty($studentLink['expires_at'])) {
            $expiresTs = $this->parseDateTimeTimestamp((string) $studentLink['expires_at']);
            if ($expiresTs === null || $this->currentTimestamp() > $expiresTs) {
                return $this->abortError(403, 'Akses sementara peserta CBT sudah berakhir.');
            }
        }

        $idSiswa = (int) $studentLink['id_siswa'];
        $siswa = $model->fetchOne(
            'SELECT id_siswa, nisn, username, nama FROM master_siswa WHERE id_siswa = ? LIMIT 1',
            [$idSiswa]
        );
        if ($siswa === null) {
            return $this->abortError(403, 'Data siswa CBT tidak ditemukan.');
        }

        $userRow = $model->fetchOne(
            'SELECT * FROM users WHERE username = ? LIMIT 1',
            [(string) $siswa['username']]
        );
        if ($userRow === null || (int) ($userRow['active'] ?? 0) !== 1) {
            return $this->abortError(403, 'Akun pengguna siswa di GarudaCBT sedang dinonaktifkan.');
        }

        $allowedStudentIds = $model->decodeIdArray($event['allowed_student_ids'] ?? null);
        if (! in_array($idSiswa, $allowedStudentIds, true)) {
            return $this->abortError(403, 'Peserta tidak terdaftar dalam roster jadwal ujian ini.');
        }

        if (! $this->isWithinExamWindow($event, $payload)) {
            return $this->abortError(422, 'Saat ini berada di luar jadwal pelaksanaan ujian.');
        }

        $userObj = (object) $userRow;
        $ionAuthModel->set_session($userObj);
        $ionAuthModel->update_last_login($userObj->id);

        $idJadwal = (int) $event['id_jadwal'];
        $idBank = (int) $event['id_bank'];

        $session->set_userdata([
            'cbt_sso_active' => true,
            'cbt_sso_mode' => 'cbt',
            'cbt_sso_role' => 'student',
            'cbt_sso_event_source' => (string) $event['event_source'],
            'cbt_sso_workspace_event_id' => (string) $event['workspace_event_id'],
            'cbt_sso_is_temporary' => (int) ($studentLink['is_temporary'] ?? 0) === 1,
            'cbt_sso_participant_type' => $participantType,
            'cbt_sso_allowed_jadwal_ids' => [$idJadwal],
            'cbt_sso_allowed_bank_ids' => [$idBank],
        ]);

        if (method_exists($model, 'ensureActiveAttempt')) {
            $model->ensureActiveAttempt(
                $idJadwal,
                $idSiswa,
                (string) $event['event_source'],
                (string) $event['workspace_event_id'],
                $participantType,
                $workspaceParticipantId
            );
        } else {
            $model->getOrCreateActiveAttempt(
                $idJadwal,
                $idSiswa,
                (string) $event['event_source'],
                (string) $event['workspace_event_id'],
                $participantType,
                $workspaceParticipantId
            );
        }

        return $this->redirectTarget('siswa/konfirmasi/' . $idJadwal);
    }

    /**
     * @param array<string, mixed> $event
     * @param array<string, mixed> $payload
     */
    private function launchTeacher(
        Integration_model $model,
        object $session,
        object $ionAuthModel,
        array $event,
        array $payload
    ): bool {
        $teacherIdentifier = trim((string) ($payload['teacher_identifier'] ?? ''));
        if ($teacherIdentifier === '') {
            return $this->abortError(403, 'Identitas guru SSO tidak ditemukan.');
        }

        $teacherLink = $model->fetchOne(
            'SELECT * FROM integration_teacher_links WHERE nip_nik = ? AND is_active = 1 LIMIT 1',
            [$teacherIdentifier]
        );
        if ($teacherLink === null) {
            return $this->abortError(403, 'Tautan guru CBT tidak ditemukan atau tidak aktif.');
        }

        $idGuru = (int) $teacherLink['id_guru'];
        $idUser = (int) $teacherLink['id_user'];

        $userRow = $model->fetchOne('SELECT * FROM users WHERE id = ? LIMIT 1', [$idUser]);
        if ($userRow === null || (int) ($userRow['active'] ?? 0) !== 1) {
            return $this->abortError(403, 'Akun pengguna guru di GarudaCBT sedang dinonaktifkan.');
        }

        $allowedTeacherIds = $model->decodeIdArray($event['allowed_teacher_ids'] ?? null);
        if (! in_array($idGuru, $allowedTeacherIds, true)) {
            return $this->abortError(403, 'Anda tidak ditugaskan pada jadwal ujian ini.');
        }

        $scope = $model->getAllowedEventsForTeacherUser($idUser);

        $userObj = (object) $userRow;
        $ionAuthModel->set_session($userObj);
        $ionAuthModel->update_last_login($userObj->id);

        $session->set_userdata([
            'cbt_sso_active' => true,
            'cbt_sso_mode' => 'cbt',
            'cbt_sso_role' => 'teacher',
            'cbt_sso_event_source' => (string) $event['event_source'],
            'cbt_sso_workspace_event_id' => (string) $event['workspace_event_id'],
            'cbt_sso_allowed_jadwal_ids' => $scope['allowed_jadwal_ids'],
            'cbt_sso_allowed_bank_ids' => $scope['allowed_bank_ids'],
        ]);

        return $this->redirectTarget('cbtbanksoal');
    }

    /**
     * @param array<string, mixed> $payload
     * @param array<int, string> $enabledParticipants
     */
    private function launchPortal(
        Integration_model $model,
        object $session,
        object $ionAuthModel,
        array $payload,
        string $eventSource,
        string $workspaceEventId,
        string $role,
        array $enabledParticipants
    ): bool {
        $mode = $eventSource === 'portal_lms' ? 'lms' : 'cbt';

        if (! in_array($role, ['student', 'teacher', 'admin'], true)) {
            return $this->abortError(422, 'Peran SSO portal tidak didukung.');
        }

        if ($role === 'student') {
            $participantType = trim((string) ($payload['participant_type'] ?? ''));
            $workspaceParticipantId = trim((string) ($payload['workspace_participant_id'] ?? ''));
            $participantCode = trim((string) ($payload['participant_code'] ?? ''));

            if ($participantType !== 'student') {
                return $this->abortError(403, 'Peserta kompetisi/eksternal tidak memiliki akses ke portal LMS/CBT umum.');
            }

            if (! in_array($participantType, $enabledParticipants, true) || $workspaceParticipantId === '') {
                return $this->abortError(422, 'Tipe peserta SSO portal tidak didukung.');
            }

            $studentLink = $model->findStudentLinkByParticipant($participantType, $workspaceParticipantId);
            if ($studentLink === null && preg_match('/^\d{10}$/', $participantCode) === 1) {
                $siswaByNisn = $model->fetchOne(
                    'SELECT id_siswa FROM master_siswa WHERE nisn = ? LIMIT 1',
                    [$participantCode]
                );
                if ($siswaByNisn !== null) {
                    $studentLink = $model->findStudentLinkBySiswaId((int) $siswaByNisn['id_siswa']);
                }
            }
            if ($studentLink === null && preg_match('/^GARUDA-(\d+)$/', $participantCode, $garudaMatch) === 1) {
                $manualSiswaId = (int) $garudaMatch[1];
                if ($manualSiswaId > 0) {
                    $candidateLink = $model->findStudentLinkBySiswaId($manualSiswaId);
                    if (
                        $candidateLink !== null
                        && (string) ($candidateLink['participant_type'] ?? '') === 'student'
                        && (string) ($candidateLink['workspace_participant_id'] ?? '') === $workspaceParticipantId
                    ) {
                        $studentLink = $candidateLink;
                    }
                }
            }

            if ($studentLink !== null && (int) ($studentLink['is_temporary'] ?? 0) === 1) {
                return $this->abortError(403, 'Peserta kompetisi/eksternal tidak memiliki akses ke portal LMS/CBT umum.');
            }

            if ($studentLink === null || (int) ($studentLink['is_active'] ?? 0) !== 1) {
                return $this->abortError(403, 'Tautan peserta LMS/CBT tidak ditemukan atau tidak aktif. Hubungi admin sekolah.');
            }

            if ((int) ($studentLink['is_temporary'] ?? 0) === 1 && ! empty($studentLink['expires_at'])) {
                $expiresTs = $this->parseDateTimeTimestamp((string) $studentLink['expires_at']);
                if ($expiresTs === null || $this->currentTimestamp() > $expiresTs) {
                    return $this->abortError(403, 'Akses sementara peserta sudah berakhir.');
                }
            }

            $idSiswa = (int) $studentLink['id_siswa'];
            $siswa = $model->fetchOne(
                'SELECT id_siswa, nisn, username, nama FROM master_siswa WHERE id_siswa = ? LIMIT 1',
                [$idSiswa]
            );
            if ($siswa === null) {
                return $this->abortError(403, 'Data siswa di GarudaCBT tidak ditemukan.');
            }

            $userRow = $model->fetchOne(
                'SELECT * FROM users WHERE username = ? LIMIT 1',
                [(string) $siswa['username']]
            );
            if ($userRow === null || (int) ($userRow['active'] ?? 0) !== 1) {
                return $this->abortError(403, 'Akun pengguna siswa di GarudaCBT sedang dinonaktifkan.');
            }

            $userObj = (object) $userRow;
            $studentScope = $model->getAllowedScheduleIdsForStudentUser((int) $userObj->id);
            $ionAuthModel->set_session($userObj);
            $ionAuthModel->update_last_login($userObj->id);

            $session->set_userdata([
                'cbt_sso_active' => true,
                'cbt_sso_mode' => $mode,
                'cbt_sso_role' => 'student',
                'cbt_sso_event_source' => $eventSource,
                'cbt_sso_workspace_event_id' => $workspaceEventId !== '' ? $workspaceEventId : $eventSource,
                'cbt_sso_allowed_jadwal_ids' => $studentScope['allowed_jadwal_ids'],
                'cbt_sso_allowed_bank_ids' => [],
            ]);

            return $this->redirectTarget($mode === 'lms' ? 'dashboard' : 'siswa/cbt');
        }

        if ($role === 'teacher') {
            $teacherIdentifier = trim((string) ($payload['teacher_identifier'] ?? ''));
            if ($teacherIdentifier === '') {
                return $this->abortError(403, 'Identitas guru SSO tidak ditemukan.');
            }

            $teacherLink = $model->fetchOne(
                'SELECT * FROM integration_teacher_links WHERE nip_nik = ? AND is_active = 1 LIMIT 1',
                [$teacherIdentifier]
            );
            if ($teacherLink === null) {
                return $this->abortError(403, 'Tautan guru LMS/CBT tidak ditemukan atau belum disinkronkan.');
            }

            $idUser = (int) $teacherLink['id_user'];
            $userRow = $model->fetchOne('SELECT * FROM users WHERE id = ? LIMIT 1', [$idUser]);
            if ($userRow === null || (int) ($userRow['active'] ?? 0) !== 1) {
                return $this->abortError(403, 'Akun pengguna guru di GarudaCBT sedang dinonaktifkan.');
            }

            $scope = $model->getAllowedEventsForTeacherUser($idUser);
            $userObj = (object) $userRow;
            $ionAuthModel->set_session($userObj);
            $ionAuthModel->update_last_login($userObj->id);

            $session->set_userdata([
                'cbt_sso_active' => true,
                'cbt_sso_mode' => $mode,
                'cbt_sso_role' => 'teacher',
                'cbt_sso_event_source' => $eventSource,
                'cbt_sso_workspace_event_id' => $workspaceEventId !== '' ? $workspaceEventId : $eventSource,
                'cbt_sso_allowed_jadwal_ids' => $scope['allowed_jadwal_ids'],
                'cbt_sso_allowed_bank_ids' => $scope['allowed_bank_ids'],
            ]);

            return $this->redirectTarget($mode === 'lms' ? 'dashboard' : 'cbtbanksoal');
        }

        // role === 'admin' (Super Admin / Pengelola Ujian verified by Workspace HMAC)
        $adminIdentifier = trim((string) ($payload['admin_identifier'] ?? ''));
        $adminEmail = trim((string) ($payload['admin_email'] ?? ''));
        $userRow = null;

        if ($adminIdentifier !== '') {
            $userRow = $model->fetchOne(
                "SELECT u.* FROM users u
                 INNER JOIN users_groups ug ON ug.user_id = u.id
                 INNER JOIN groups g ON g.id = ug.group_id
                 WHERE g.name = 'admin' AND u.active = 1 AND u.username = ?
                 LIMIT 1",
                [$adminIdentifier]
            );
        }
        if ($userRow === null && $adminEmail !== '') {
            $userRow = $model->fetchOne(
                "SELECT u.* FROM users u
                 INNER JOIN users_groups ug ON ug.user_id = u.id
                 INNER JOIN groups g ON g.id = ug.group_id
                 WHERE g.name = 'admin' AND u.active = 1 AND u.email = ?
                 LIMIT 1",
                [$adminEmail]
            );
        }
        if ($userRow === null) {
            $userRow = $model->fetchOne(
                "SELECT u.* FROM users u
                 INNER JOIN users_groups ug ON ug.user_id = u.id
                 INNER JOIN groups g ON g.id = ug.group_id
                 WHERE g.name = 'admin' AND u.active = 1
                 ORDER BY u.id ASC
                 LIMIT 1"
            );
        }

        if ($userRow === null) {
            return $this->abortError(403, 'Akun administrator aktif di GarudaCBT tidak ditemukan.');
        }

        $userObj = (object) $userRow;
        $ionAuthModel->set_session($userObj);
        $ionAuthModel->update_last_login($userObj->id);

        $session->set_userdata([
            'cbt_sso_active' => true,
            'cbt_sso_mode' => $mode,
            'cbt_sso_role' => 'admin',
            'cbt_sso_event_source' => $eventSource,
            'cbt_sso_workspace_event_id' => $workspaceEventId !== '' ? $workspaceEventId : $eventSource,
            'cbt_sso_allowed_jadwal_ids' => [],
            'cbt_sso_allowed_bank_ids' => [],
        ]);

        return $this->redirectTarget('dashboard');
    }

    /**
     * @param array<string, mixed> $event
     * @param array<string, mixed> $payload
     */
    private function isWithinExamWindow(array $event, array $payload): bool
    {
        $window = is_array($payload['exam_window'] ?? null) ? $payload['exam_window'] : [];
        $startsRaw = (string) ($window['starts_at'] ?? ($event['starts_at'] ?? ''));
        $endsRaw = (string) ($window['ends_at'] ?? ($event['ends_at'] ?? ''));

        if (trim($startsRaw) === '' || trim($endsRaw) === '') {
            return true;
        }

        $startsTs = $this->parseDateTimeTimestamp($startsRaw);
        $endsTs = $this->parseDateTimeTimestamp($endsRaw);

        if ($startsTs === null || $endsTs === null) {
            return false;
        }

        $now = $this->currentTimestamp();

        return $now >= $startsTs && $now <= $endsTs;
    }

    private function parseDateTimeTimestamp(string $value): ?int
    {
        $trimmed = trim($value);
        if ($trimmed === '') {
            return null;
        }

        try {
            $tz = new DateTimeZone('Asia/Jakarta');
            $dt = new DateTimeImmutable($trimmed, $tz);

            return $dt->getTimestamp();
        } catch (Throwable) {
            return null;
        }
    }

    private function currentTimestamp(): int
    {
        return $this->nowTimestampOverride ?? time();
    }

    private function readTicketParam(): string
    {
        if (isset($this->input) && is_object($this->input) && method_exists($this->input, 'get')) {
            $val = $this->input->get('ticket', TRUE);
            if (is_string($val)) {
                return $val;
            }
        }

        return isset($_GET['ticket']) && is_string($_GET['ticket']) ? $_GET['ticket'] : '';
    }

    private function resolveModel(): ?Integration_model
    {
        if ($this->integrationModel !== null) {
            return $this->integrationModel;
        }
        if (isset($this->Integration_model) && $this->Integration_model instanceof Integration_model) {
            return $this->Integration_model;
        }

        return null;
    }

    private function resolveClient(): ?Integration_client
    {
        if ($this->integrationClient !== null) {
            return $this->integrationClient;
        }
        if (isset($this->integration_client) && $this->integration_client instanceof Integration_client) {
            return $this->integration_client;
        }

        return null;
    }

    private function resolveSession(): ?object
    {
        return $this->ssoSession ?? ($this->session ?? null);
    }

    private function resolveIonAuthModel(): ?object
    {
        return $this->ssoIonAuthModel ?? ($this->ion_auth_model ?? null);
    }

    /**
     * @param array<int, string> $default
     * @return array<int, string>
     */
    private function getConfigList(string $key, array $default): array
    {
        $val = $this->integrationConfig[$key] ?? null;

        return is_array($val) ? array_values(array_map('strval', $val)) : $default;
    }

    /**
     * @return array<string, mixed>
     */
    private function loadDefaultIntegrationConfig(): array
    {
        $configFile = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'integration.php';
        if (is_file($configFile)) {
            $loaded = require $configFile;
            if (is_array($loaded)) {
                return $loaded;
            }
        }

        return [
            'enabled_event_sources' => ['exam_schedule', 'competition_event', 'ppdb_selection'],
            'enabled_audience_types' => ['internal_student', 'external_participant'],
            'enabled_participant_types' => ['student', 'competition_participant', 'ppdb_applicant'],
        ];
    }

    private function sendNoStoreHeaders(): void
    {
        if (! $this->testMode && ! headers_sent()) {
            header('Cache-Control: private, no-store, max-age=0');
            header('Pragma: no-cache');
        }
    }

    private function redirectTarget(string $relativePath): bool
    {
        $cleanPath = ltrim($relativePath, '/');
        $this->lastResult = [
            'status' => 302,
            'redirect' => $cleanPath,
            'body' => null,
        ];

        if ($this->testMode) {
            return true;
        }

        if (function_exists('redirect')) {
            redirect($cleanPath);
        }

        header('Location: /' . $cleanPath, true, 302);
        exit;
    }

    private function abortError(int $status, string $message): bool
    {
        $this->lastResult = [
            'status' => $status,
            'redirect' => null,
            'body' => $message,
        ];

        if ($this->testMode) {
            return false;
        }

        if (! headers_sent()) {
            http_response_code($status);
            header('Cache-Control: private, no-store, max-age=0');
            header('Content-Type: text/html; charset=utf-8');
        }

        $safeMessage = htmlspecialchars($message, ENT_QUOTES, 'UTF-8');
        echo '<!DOCTYPE html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Akses SSO CBT Ditolak</title></head>'
            . '<body style="font-family:system-ui,-apple-system,sans-serif;background:#f8fafc;color:#0f172a;display:flex;min-height:100vh;align-items:center;justify-content:center;padding:24px;">'
            . '<main style="max-width:460px;width:100%;background:#fff;border:1px solid #e2e8f0;border-radius:16px;padding:28px;box-shadow:0 4px 20px rgba(15,23,42,.06);">'
            . '<h1 style="margin:0 0 10px;font-size:20px;">Akses SSO CBT Tidak Dapat Diproses</h1>'
            . '<p style="margin:0;line-height:1.6;color:#475569;">' . $safeMessage . '</p>'
            . '</main></body></html>';
        exit;
    }
}
