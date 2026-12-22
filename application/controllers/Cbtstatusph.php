<?php

defined('BASEPATH') or exit('No direct script access allowed');

class Cbtstatusph extends CI_Controller
{
    private $tp;
    private $smt;
    private $guru;
    private $phSchedules = [];

    public function __construct()
    {
        parent::__construct();

        if (!$this->ion_auth->logged_in()) {
            redirect('auth');
        }

        if (!$this->ion_auth->in_group('guru')) {
            show_error('Hanya guru mapel yang dapat mengakses reset PH.', 403);
        }

        $this->load->model('Cbt_model', 'cbt');
        $this->load->model('Master_model', 'master');
        $this->load->model('Dropdown_model', 'dropdown');
        $this->load->model('Dashboard_model', 'dashboard');

        $this->tp = $this->dashboard->getTahunActive();
        $this->smt = $this->dashboard->getSemesterActive();
        $user = $this->ion_auth->user()->row();

        if (!$this->tp || !$this->smt || !$user) {
            show_error('Data tahun pelajaran atau semester aktif tidak tersedia.', 404);
        }

        $this->guru = $this->dashboard->getDataGuruByUserId($user->id, $this->tp->id_tp, $this->smt->id_smt);
        if (!$this->guru) {
            show_error('Akun ini tidak terhubung dengan data guru aktif.', 403);
        }

        $this->phSchedules = $this->getTeacherPhSchedules();
    }

    public function index()
    {
        $jadwalId = $this->positiveId($this->input->get('jadwal', true));
        $selectedSchedule = null;

        foreach ($this->phSchedules as $schedule) {
            if ((int) $schedule->id_jadwal === $jadwalId) {
                $selectedSchedule = $schedule;
                break;
            }
        }

        if ($jadwalId > 0 && !$selectedSchedule) {
            show_error('Jadwal PH tidak ditemukan atau bukan tanggung jawab Anda.', 404);
        }

        $students = [];
        if ($selectedSchedule) {
            $classIds = $this->getScheduleClassIds($selectedSchedule);
            if ($classIds === false) {
                show_error('Data kelas pada jadwal PH tidak valid.', 500);
            }

            $studentsById = [];
            foreach ($classIds as $classId) {
                $className = $this->dropdown->getNamaKelasById(
                    $this->tp->id_tp,
                    $this->smt->id_smt,
                    $classId
                );
                foreach ($this->master->getSiswaByKelas($this->tp->id_tp, $this->smt->id_smt, $classId) as $student) {
                    $studentId = (string) $student->id_siswa;
                    if (isset($studentsById[$studentId])) {
                        continue;
                    }

                    $student->nama_kelas = $className;
                    $student->has_log = false;
                    $student->has_duration = false;
                    $student->has_reset_duration = false;
                    $student->permission_reset = null;
                    $student->is_finished = false;
                    $student->can_reset_izin = false;
                    $student->can_reset_time = false;
                    $studentsById[$studentId] = $student;
                }
            }

            foreach ($this->cbt->getLogUjianByJadwal($selectedSchedule->id_jadwal) as $log) {
                $studentId = (string) $log->id_siswa;
                if (isset($studentsById[$studentId])) {
                    $studentsById[$studentId]->has_log = true;
                    $resetLogId = $studentId . '0' . $selectedSchedule->id_jadwal . '1';
                    if ((string) $log->id_log === $resetLogId && (string) $log->log_type === '1') {
                        $studentsById[$studentId]->permission_reset = (string) $log->reset;
                    }
                }
            }

            foreach ($this->cbt->getDurasiSiswaByJadwal($selectedSchedule->id_jadwal) as $duration) {
                $studentId = (string) $duration->id_siswa;
                if (isset($studentsById[$studentId])) {
                    $studentsById[$studentId]->has_duration = true;
                    $durationId = $studentId . '0' . $selectedSchedule->id_jadwal;
                    if ((string) $duration->id_durasi === $durationId) {
                        $studentsById[$studentId]->has_reset_duration = true;
                        $studentsById[$studentId]->is_finished = $duration->selesai != null;
                    }
                }
            }

            foreach ($studentsById as $student) {
                $canReset = $student->permission_reset === '0' && !$student->is_finished;
                $student->can_reset_izin = $canReset;
                $student->can_reset_time = $canReset && $student->has_reset_duration;
            }

            $students = array_values($studentsById);
        }

        $user = $this->ion_auth->user()->row();
        $data = [
            'user' => $user,
            'judul' => 'Reset PH',
            'subjudul' => 'Reset izin dan waktu Penilaian Harian',
            'setting' => $this->dashboard->getSetting(),
            'tp' => $this->dashboard->getTahun(),
            'tp_active' => $this->tp,
            'smt' => $this->dashboard->getSemester(),
            'smt_active' => $this->smt,
            'guru' => $this->guru,
            'schedules' => $this->phSchedules,
            'selectedSchedule' => $selectedSchedule,
            'students' => $students,
        ];

        $this->load->view('members/guru/templates/header', $data);
        $this->load->view('members/guru/cbt/status/ph_reset', $data);
        $this->load->view('members/guru/templates/footer');
    }

    public function reset_izin()
    {
        $target = $this->getResetTarget();
        if (!$target) {
            return;
        }

        $logId = $target['siswa_id'] . '0' . $target['jadwal_id'] . '1';
        if (!$this->canResetAction($target, false)) {
            $this->respond(false, 'Reset izin tidak tersedia untuk status ujian siswa ini.', 409);
            return;
        }

        $this->db->trans_start();
        $updated = $this->db
            ->set('status', 1)
            ->where('id_log', $logId)
            ->where('id_jadwal', $target['jadwal_id'])
            ->where('id_siswa', $target['siswa_id'])
            ->update('log_ujian');
        $this->db->trans_complete();

        if (!$updated || !$this->db->trans_status()) {
            log_message('error', 'Gagal mereset izin PH untuk jadwal ' . $target['jadwal_id']);
            $this->respond(false, 'Reset izin gagal disimpan.', 500);
            return;
        }

        $this->respond(true, 'Izin siswa berhasil direset.');
    }

    public function reset_waktu()
    {
        $target = $this->getResetTarget();
        if (!$target) {
            return;
        }

        $reset = (string) $this->input->post('reset', true);
        if (!in_array($reset, ['1', '2'], true)) {
            $this->respond(false, 'Pilih cara reset waktu terlebih dahulu.', 400);
            return;
        }

        $durationId = $target['siswa_id'] . '0' . $target['jadwal_id'];
        if (!$this->canResetAction($target, true)) {
            $this->respond(false, 'Reset waktu tidak tersedia untuk status ujian siswa ini.', 409);
            return;
        }

        $this->db->trans_start();
        if ($reset === '1') {
            $this->db->set('lama_ujian', '00:00:00');
        }
        $updated = $this->db
            ->set('reset', (int) $reset)
            ->where('id_durasi', $durationId)
            ->where('id_jadwal', $target['jadwal_id'])
            ->where('id_siswa', $target['siswa_id'])
            ->update('cbt_durasi_siswa');
        $this->db->trans_complete();

        if (!$updated || !$this->db->trans_status()) {
            log_message('error', 'Gagal mereset waktu PH untuk jadwal ' . $target['jadwal_id']);
            $this->respond(false, 'Reset waktu gagal disimpan.', 500);
            return;
        }

        $this->respond(true, 'Waktu siswa berhasil direset.');
    }

    private function getTeacherPhSchedules()
    {
        $schedules = [];
        foreach ($this->cbt->getJadwalGuru($this->tp->id_tp, $this->smt->id_smt, $this->guru->id_guru) as $schedule) {
            $info = $this->cbt->getJadwalById($schedule->id_jadwal);
            if ($info && $info->kode_jenis === 'PH') {
                $schedules[] = $info;
            }
        }

        return $schedules;
    }

    private function getOwnedPhSchedule($jadwalId)
    {
        foreach ($this->phSchedules as $schedule) {
            if ((int) $schedule->id_jadwal === $jadwalId) {
                return $schedule;
            }
        }

        return null;
    }

    private function getResetTarget()
    {
        if ($this->input->method(true) !== 'POST') {
            $this->respond(false, 'Metode permintaan tidak diizinkan.', 405);
            return false;
        }

        $jadwalId = $this->positiveId($this->input->post('id_jadwal', true));
        $siswaId = $this->positiveId($this->input->post('id_siswa', true));
        $schedule = $jadwalId > 0 ? $this->getOwnedPhSchedule($jadwalId) : null;

        if (!$schedule) {
            $this->respond(false, 'Jadwal PH tidak ditemukan atau bukan tanggung jawab Anda.', 404);
            return false;
        }

        if (!$siswaId || !$this->isStudentInSchedule($schedule, $siswaId)) {
            $this->respond(false, 'Siswa tidak terdaftar pada kelas jadwal PH ini.', 404);
            return false;
        }

        return ['jadwal_id' => $jadwalId, 'siswa_id' => $siswaId];
    }

    private function isStudentInSchedule($schedule, $siswaId)
    {
        $classIds = $this->getScheduleClassIds($schedule);
        if ($classIds === false || !$classIds) {
            return false;
        }

        return $this->db
                ->where('id_tp', $this->tp->id_tp)
                ->where('id_smt', $this->smt->id_smt)
                ->where('id_siswa', $siswaId)
                ->where_in('id_kelas', $classIds)
                ->count_all_results('kelas_siswa') > 0;
    }

    private function getScheduleClassIds($schedule)
    {
        $classes = @unserialize($schedule->bank_kelas ?? '', ['allowed_classes' => false]);
        if (!is_array($classes)) {
            log_message('error', 'Data kelas jadwal PH tidak valid untuk jadwal ' . $schedule->id_jadwal);
            return false;
        }

        $classIds = [];
        foreach ($classes as $class) {
            $classId = $class['kelas_id'] ?? null;
            if (is_scalar($classId) && ctype_digit((string) $classId) && (int) $classId > 0) {
                $classIds[] = (int) $classId;
            }
        }

        return array_values(array_unique($classIds));
    }

    private function canResetAction($target, $requireDuration)
    {
        $logId = $target['siswa_id'] . '0' . $target['jadwal_id'] . '1';
        $log = $this->db
            ->select('reset')
            ->where('id_log', $logId)
            ->where('id_jadwal', $target['jadwal_id'])
            ->where('id_siswa', $target['siswa_id'])
            ->get('log_ujian')
            ->row();

        if (!$log || (string) $log->reset !== '0') {
            return false;
        }

        $durationId = $target['siswa_id'] . '0' . $target['jadwal_id'];
        $duration = $this->db
            ->select('selesai')
            ->where('id_durasi', $durationId)
            ->where('id_jadwal', $target['jadwal_id'])
            ->where('id_siswa', $target['siswa_id'])
            ->get('cbt_durasi_siswa')
            ->row();

        if ($duration && $duration->selesai != null) {
            return false;
        }

        return !$requireDuration || (bool) $duration;
    }

    private function positiveId($value)
    {
        return is_scalar($value) && preg_match('/^[1-9][0-9]*$/', (string) $value)
            ? (int) $value
            : 0;
    }

    private function respond($status, $message, $httpCode = 200)
    {
        $this->output
            ->set_status_header($httpCode)
            ->set_content_type('application/json')
            ->set_output(json_encode(['status' => $status, 'message' => $message]));
    }
}
