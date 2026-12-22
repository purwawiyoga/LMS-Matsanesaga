<?php

if (! function_exists('base_url')) {
    function base_url($path = '')
    {
        return '/' . $path;
    }
}

if (! function_exists('buat_tanggal')) {
    function buat_tanggal($date)
    {
        return $date;
    }
}

class StudentCbtScheduleTestLoader
{
    public function view($name): void
    {
    }
}

class StudentCbtScheduleTestRenderer
{
    public $load;

    public function __construct()
    {
        $this->load = new StudentCbtScheduleTestLoader();
    }

    public function render(array $data): string
    {
        extract($data, EXTR_SKIP);
        ob_start();
        include dirname(__DIR__) . '/application/views/members/siswa/cbt/data.php';

        return ob_get_clean();
    }
}

function assertStudentCbtSchedule(bool $condition, string $message): void
{
    if (! $condition) {
        throw new RuntimeException($message);
    }
}

$today = date('Y-m-d');
$schedule = (object) [
    'id_jadwal' => 101,
    'kode_jenis' => 'PH',
    'nama_jenis' => 'Penilaian Harian',
    'nama_mapel' => 'Matematika',
    'tgl_mulai' => date('Y-m-d', strtotime('-1 day')),
    'tgl_selesai' => $today,
    'durasi_ujian' => 45,
    'jam_ke' => 0,
    'bank_kelas' => serialize([['kelas_id' => 7]]),
];
$data = [
    'guru' => [],
    'cbt_jadwal' => [$today => [$schedule]],
    'cbt_info' => (object) ['id_kelas' => 7, 'sesi_id' => null, 'no_peserta' => null],
    'siswa' => (object) ['foto' => '', 'nama' => 'Test', 'nis' => '1', 'nama_kelas' => 'VII'],
    'sesi' => [],
    'elapsed' => [101 => null],
];

$renderer = new StudentCbtScheduleTestRenderer();
$html = $renderer->render($data);
assertStudentCbtSchedule(
    strpos($html, 'KERJAKAN') !== false && strpos($html, 'Matematika') !== false,
    'PH must be available without room/session assignment'
);

$schedule->kode_jenis = 'PTS';
$data['cbt_jadwal'] = [$today => [$schedule]];
$html = $renderer->render($data);
assertStudentCbtSchedule(
    strpos($html, 'KERJAKAN') === false && strpos($html, 'data ruang/sesi belum lengkap') !== false,
    'Official exams must still require room/session allocation'
);

echo "[PASS] Student CBT schedule allocation rules\n";
