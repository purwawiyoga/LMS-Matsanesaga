<?php

if (!function_exists('base_url')) {
    function base_url($path = '')
    {
        return '/' . $path;
    }
}

function renderTeacherPhResetView(array $data): string
{
    extract($data, EXTR_SKIP);
    ob_start();
    include dirname(__DIR__) . '/application/views/members/guru/cbt/status/ph_reset.php';

    return ob_get_clean();
}

function assertTeacherPhReset(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$schedule = (object) [
    'id_jadwal' => 101,
    'bank_kode' => 'PH-MTK',
    'nama_mapel' => 'Matematika',
    'tgl_mulai' => '2026-12-22',
];
$student = (object) [
    'id_siswa' => 7,
    'nama' => 'Siswa Contoh',
    'nis' => '12345',
    'nama_kelas' => 'VII-A',
    'has_log' => true,
    'has_duration' => true,
    'has_reset_log' => true,
    'has_reset_duration' => true,
    'can_reset_izin' => true,
    'can_reset_time' => false,
];
$data = [
    'judul' => 'Reset PH',
    'subjudul' => 'Reset izin dan waktu Penilaian Harian',
    'schedules' => [$schedule],
    'selectedSchedule' => $schedule,
    'students' => [$student],
];

$html = renderTeacherPhResetView($data);
assertTeacherPhReset(
    strpos($html, 'Siswa Contoh') !== false && strpos($html, 'Reset Izin') !== false,
    'PH students with a matching permission log and duration must have a reset-izin action'
);
assertTeacherPhReset(
    strpos($html, 'Reset waktu dari awal') !== false && strpos($html, 'Lanjutkan sisa waktu') !== false,
    'Reset waktu must offer both existing reset choices'
);
assertTeacherPhReset(
    preg_match('/data-reset-kind="waktu"[^>]*disabled/', $html) === 1,
    'Reset waktu must be unavailable without its matching duration record'
);

$student->can_reset_izin = false;
$html = renderTeacherPhResetView($data);
assertTeacherPhReset(
    preg_match('/data-reset-kind="izin"[^>]*disabled/', $html) === 1,
    'Reset izin must be unavailable without its matching permission log'
);

$student->can_reset_izin = true;
$student->can_reset_time = true;
$html = renderTeacherPhResetView($data);
assertTeacherPhReset(
    preg_match('/data-reset-kind="waktu"[^>]*disabled/', $html) === 0,
    'Reset waktu must be available when its matching duration record exists'
);

echo "[PASS] Teacher PH reset controls\n";
