<?php
/**
 * Created by IntelliJ IDEA.
 * User: multazam
 * Date: 07/08/20
 * Time: 22:29
 */

$arrGuru = [];
foreach ($guru as $g) {
    $arrGuru[$g->id_guru] = $g->nama_guru;
}

$jam_pertama = null;
$jadwal_selesai = [];
$has_ph_jadwal = false;
foreach ($cbt_jadwal as $jadwals) {
    foreach ($jadwals as $jadwal) {
        if (($jadwal->kode_jenis ?? '') === 'PH') {
            $has_ph_jadwal = true;
            break 2;
        }
    }
}
?>
<div class="content-wrapper" style="margin-top: -1px;">
    <div class="sticky">
    </div>
    <section class="content overlap p-4">
        <div class="container">
            <div class="row">
                <div class="col-12">
                    <?php
                    $cbt_setting = [];
                    $this->load->view('members/siswa/templates/top'); ?>
                </div>
            </div>
            <div class="row">
                <div class="col-12">
                    <div class="card card-primary my-shadow">
                        <div class="card-header d-flex align-items-center justify-content-between">
                            <div class="card-title mb-0 d-flex align-items-center" style="gap: 0.5rem;">
                                <i class="fas fa-id-card" style="color: var(--ui-primary);"></i>
                                <span>Info Peserta Ujian</span>
                            </div>
                        </div>
                        <div class="card-body">
                            <div class="row">
                                <div class="col-lg-5 mb-3 mb-lg-0">
                                    <?php if ($cbt_info == null) : ?>
                                        <div class="alert alert-default-warning mb-0">
                                            <div class="text-center font-weight-bold">
                                                <?= $has_ph_jadwal ? 'Alokasi ruang/sesi belum diatur untuk ujian resmi.' : 'Tidak ada jadwal penilaian' ?>
                                            </div>
                                        </div>
                                    <?php else: ?>
                                        <?php
                                        $arrTitle = ['No. Peserta', 'Ruang', 'Sesi', 'Waktu'];
                                        $noPeserta = $cbt_info->no_peserta->nomor_peserta ?? '';
                                        $namaRuang = $cbt_info->nama_ruang ?? '';
                                        $namaSesi = $cbt_info->nama_sesi ?? '';
                                        $waktuMulai = isset($cbt_info->waktu_mulai) ? substr($cbt_info->waktu_mulai, 0, -3) : '';
                                        $waktuAkhir = isset($cbt_info->waktu_akhir) ? substr($cbt_info->waktu_akhir, 0, -3) : '';
                                        $rawChecks = [$noPeserta, $namaRuang, $namaSesi, $waktuMulai, $waktuAkhir];
                                        $rawLabels = ['No. Peserta', 'Ruang', 'Sesi', 'Dari', 'Sampai'];
                                        foreach ($rawLabels as $key => $title) {
                                            if ($rawChecks[$key] == null) array_push($cbt_setting, $title);
                                        }
                                        ?>
                                        <div class="cbt-info-grid">
                                            <div class="cbt-info-item" style="grid-column: span 2;">
                                                <div class="cbt-info-item-label">No. Peserta</div>
                                                <div class="cbt-info-item-value"><?= $noPeserta ?: '-' ?></div>
                                            </div>
                                            <div class="cbt-info-item">
                                                <div class="cbt-info-item-label">Ruang</div>
                                                <div class="cbt-info-item-value"><?= $namaRuang ?: '-' ?></div>
                                            </div>
                                            <div class="cbt-info-item">
                                                <div class="cbt-info-item-label">Sesi</div>
                                                <div class="cbt-info-item-value"><?= $namaSesi ?: '-' ?></div>
                                            </div>
                                            <div class="cbt-info-item" style="grid-column: span 2;">
                                                <div class="cbt-info-item-label">Jam Sesi</div>
                                                <div class="cbt-info-item-value"><?= $waktuMulai ?: '--:--' ?> – <?= $waktuAkhir ?: '--:--' ?></div>
                                            </div>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                <div class="col-lg-7">
                                    <button class="cbt-rules-toggle" type="button" data-toggle="collapse" data-target="#cbtRulesCollapse" aria-expanded="false" aria-controls="cbtRulesCollapse">
                                        <span><i class="fas fa-shield-alt text-danger mr-2"></i>Tata Tertib &amp; Larangan Ujian</span>
                                        <i class="fas fa-chevron-down"></i>
                                    </button>
                                    <div class="collapse d-lg-block mt-2" id="cbtRulesCollapse">
                                        <div class="alert alert-default-danger mb-0" style="font-size: 0.85rem;">
                                            <p class="mb-2 font-weight-bold">Selama melaksanakan Ulangan/Ujian, siswa DILARANG:</p>
                                            <ul class="pl-3 mb-0">
                                                <li>Meninggalkan ruang ujian tanpa izin pengawas</li>
                                                <li>Logout/keluar dari aplikasi tanpa izin pengawas</li>
                                                <li>Saling memberitahukan jawaban sesama peserta</li>
                                                <li>Membawa makanan dan minuman</li>
                                                <li>Membawa handphone ke ruangan ujian (jika ujian lab/tatap muka)</li>
                                            </ul>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-12">
                    <div class="card card-red my-shadow">
                        <div class="card-header d-flex flex-wrap align-items-center justify-content-between" style="gap: 0.5rem;">
                            <div class="card-title mb-0 d-flex align-items-center" style="gap: 0.5rem;">
                                <i class="fas fa-graduation-cap" style="color: var(--ui-accent);"></i>
                                <span>Jadwal Penilaian Hari Ini</span>
                            </div>
                            <span class="badge" style="background: var(--ui-primary-soft); color: var(--ui-primary); font-weight: 700; padding: 0.35rem 0.65rem; border-radius: 999px;">
                                <?= buat_tanggal(date('D, d M Y')) ?>
                            </span>
                        </div>
                        <div class="card-body">
                            <div class="row" id="jadwal-content">
                                <?php
                                $needs_official_allocation = $cbt_info == null || count($cbt_setting) > 0;
                                if ($needs_official_allocation && !$has_ph_jadwal) : ?>
                                    <div class="col-12">
                                        <div class="alert alert-default-warning text-center mb-0">
                                            Tidak ada jadwal penilaian atau data ruang/sesi belum lengkap.<br><b>Hubungi Proktor/Admin.</b>
                                        </div>
                                    </div>
                                <?php else:
                                    $jamSesi = $cbt_info == null ? '0' : ($cbt_info->sesi_id ?? $cbt_info->id_sesi ?? '0');
                                    if (isset($cbt_jadwal[date('Y-m-d')]) && count($cbt_jadwal[date('Y-m-d')]) > 0) :
                                        foreach ($cbt_jadwal[date('Y-m-d')] as $key => $jadwal)  :
                                            if ($needs_official_allocation && ($jadwal->kode_jenis ?? '') !== 'PH') {
                                                continue;
                                            }
                                            $is_penilaian_harian = ($jadwal->kode_jenis ?? '') === 'PH';
                                            $kk = unserialize($jadwal->bank_kelas ?? '');
                                            $arrKelasCbt = [];
                                            foreach ($kk as $k) {
                                                array_push($arrKelasCbt, $k['kelas_id']);
                                            }

                                            $startDay = strtotime($jadwal->tgl_mulai);
                                            $endDay = strtotime($jadwal->tgl_selesai);
                                            $today = strtotime(date('Y-m-d'));

                                            $hariMulai = new DateTime($jadwal->tgl_mulai);
                                            $hariSampai = new DateTime($jadwal->tgl_selesai);

                                            $sesiMulai = $is_penilaian_harian ? null : new DateTime($sesi[$jamSesi]['mulai']);
                                            $sesiSampai = $is_penilaian_harian ? null : new DateTime($sesi[$jamSesi]['akhir']);
                                            $now = strtotime(date('H:i'));

                                            $durasi = $elapsed[$jadwal->id_jadwal];
                                            $jadwal_selesai[$jadwal->tgl_mulai][$jadwal->jam_ke] = $durasi != null
                                                ? $durasi->status == '2'
                                                : false;

                                            if ($durasi != null) {
                                                $selesai = $durasi->selesai != null;
                                                $lanjutkan = $durasi->lama_ujian != null;
                                                $reset = $durasi->reset;
                                                if ($lanjutkan != null && !$selesai) {
                                                    $stateClass = 'state-ongoing';
                                                    $badgeStyle = 'background: var(--ui-warning-soft); color: #b45309;';
                                                    $badgeLabel = 'Berlangsung';
                                                } elseif ($selesai) {
                                                    $stateClass = 'state-done';
                                                    $badgeStyle = 'background: var(--ui-success-soft); color: var(--ui-success);';
                                                    $badgeLabel = 'Selesai';
                                                } else {
                                                    $stateClass = 'state-ready';
                                                    $badgeStyle = 'background: var(--ui-accent-soft); color: var(--ui-accent);';
                                                    $badgeLabel = 'Siap';
                                                }
                                            } else {
                                                $selesai = false;
                                                $lanjutkan = false;
                                                $reset = 0;
                                                $stateClass = 'state-ready';
                                                $badgeStyle = 'background: var(--ui-accent-soft); color: var(--ui-accent);';
                                                $badgeLabel = 'Siap';
                                            }
                                            $jam_ke = $jadwal->jam_ke == '0' ? '1' : $jadwal->jam_ke;
                                            ?>
                                            <div class="jadwal-cbt col-md-6 col-lg-4 mb-3">
                                                <div class="cbt-exam-card <?= $stateClass ?>">
                                                    <div class="cbt-exam-head">
                                                        <span>Jam ke <?= $jam_ke ?></span>
                                                        <span class="lms-slot-time">
                                                            <i class="far fa-clock mr-1"></i><?= $jadwal->durasi_ujian ?> mnt
                                                        </span>
                                                    </div>
                                                    <div class="cbt-exam-body">
                                                        <div class="d-flex align-items-center justify-content-between" style="gap: 0.5rem;">
                                                            <span class="badge" style="<?= $badgeStyle ?> font-weight: 700; border-radius: 999px; padding: 0.22rem 0.6rem; font-size: 0.7rem;">
                                                                <?= $badgeLabel ?>
                                                            </span>
                                                        </div>
                                                        <div class="font-weight-bold mt-1" style="font-size: 1rem; color: var(--ui-text);">
                                                            <?= $jadwal->nama_mapel ?>
                                                        </div>
                                                        <div class="lms-slot-meta"><?= $jadwal->nama_jenis ?></div>
                                                    </div>
                                                    <div class="cbt-exam-footer">
                                                        <?php if (!$lanjutkan && $reset == 0 && !$selesai) : ?>
                                                            <?php if ($today < $startDay) : ?>
                                                                <div id="<?= $jadwal->id_jadwal ?>"
                                                                     class="status btn btn-outline-secondary disabled"
                                                                     data-tgl="<?= $jadwal->tgl_mulai ?>"
                                                                     data-jamke="<?= $jadwal->jam_ke ?>">
                                                                    BELUM DIMULAI
                                                                </div>
                                                            <?php elseif ($today > $endDay) : ?>
                                                                <div id="<?= $jadwal->id_jadwal ?>"
                                                                     class="status btn btn-outline-secondary disabled"
                                                                     data-tgl="<?= $jadwal->tgl_mulai ?>"
                                                                     data-jamke="<?= $jadwal->jam_ke ?>">
                                                                    SUDAH BERAKHIR
                                                                </div>
                                                            <?php else: ?>
                                                                <?php if (!$is_penilaian_harian && $now < strtotime($sesiMulai->format('H:i'))) : ?>
                                                                    <div id="<?= $jadwal->id_jadwal ?>"
                                                                         class="status btn btn-outline-secondary disabled"
                                                                         data-tgl="<?= $jadwal->tgl_mulai ?>"
                                                                         data-jamke="<?= $jadwal->jam_ke ?>">
                                                                        <?= strtoupper($cbt_info->nama_sesi ?? '') ?> BELUM DIMULAI
                                                                    </div>
                                                                <?php elseif (!$is_penilaian_harian && $now > strtotime($sesiSampai->format('H:i'))) : ?>
                                                                    <div id="<?= $jadwal->id_jadwal ?>"
                                                                         class="status btn btn-outline-secondary disabled"
                                                                         data-tgl="<?= $jadwal->tgl_mulai ?>"
                                                                         data-jamke="<?= $jadwal->jam_ke ?>">
                                                                        <?= strtoupper($cbt_info->nama_sesi ?? '') ?> SUDAH BERAKHIR
                                                                    </div>
                                                                <?php else : ?>
                                                                    <?php if (!$is_penilaian_harian && isset($jadwal_selesai[$jadwal->tgl_mulai][$jadwal->jam_ke - 1]) && $jadwal_selesai[$jadwal->tgl_mulai][$jadwal->jam_ke - 1] == false) : ?>
                                                                        <button id="<?= $jadwal->id_jadwal ?>"
                                                                                class="btn btn-secondary status btn-disabled"
                                                                                disabled>
                                                                            MENUNGGU
                                                                        </button>
                                                                    <?php else : ?>
                                                                        <button id="<?= $jadwal->id_jadwal ?>"
                                                                                onclick="location.href='<?= base_url('siswa/konfirmasi/' . $jadwal->id_jadwal) ?>'"
                                                                                class="btn btn-accent status"
                                                                                data-tgl="<?= $jadwal->tgl_mulai ?>"
                                                                                data-jamke="<?= $jadwal->jam_ke ?>">
                                                                            KERJAKAN <i class="fas fa-arrow-right ml-1"></i>
                                                                        </button>
                                                                    <?php endif; endif; endif; ?>
                                                        <?php elseif ($lanjutkan && !$selesai) : ?>
                                                            <button id="<?= $jadwal->id_jadwal ?>"
                                                                    class="btn btn-warning status text-dark"
                                                                    onclick="location.href='<?= base_url('siswa/konfirmasi/' . $jadwal->id_jadwal) ?>'"
                                                                    data-tgl="<?= $jadwal->tgl_mulai ?>"
                                                                    data-jamke="<?= $jadwal->jam_ke ?>">
                                                                LANJUTKAN <i class="fas fa-arrow-right ml-1"></i>
                                                            </button>
                                                        <?php else : ?>
                                                            <div id="<?= $jadwal->id_jadwal ?>"
                                                                 class="btn btn-success status disabled"
                                                                 data-tgl="<?= $jadwal->tgl_mulai ?>"
                                                                 data-jamke="<?= $jadwal->jam_ke ?>">
                                                                <i class="fas fa-check-circle"></i> SUDAH SELESAI
                                                            </div>
                                                        <?php endif; ?>
                                                    </div>
                                                </div>
                                            </div>
                                        <?php
                                        endforeach;
                                    else: ?>
                                        <div class="col-12">
                                            <div class="alert alert-default-warning text-center mb-0">
                                                Tidak ada jadwal penilaian hari ini.
                                            </div>
                                        </div>
                                    <?php
                                    endif;
                                endif;
                                ?>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-12">
                    <div class="card my-shadow">
                        <div class="card-header">
                            <h5 class="text-center">
                                JADWAL PENILAIAN SEBELUMNYA
                            </h5>
                        </div>
                        <div class="card-body">
                            <div class="row table-responsive">
                                <table class="table">
                                    <?php
                                    foreach ($cbt_jadwal as $tgl => $jadwals)  :
                                        if ($tgl != date('Y-m-d')) :?>
                                            <tr>
                                                <td colspan="4" class="tgl-ujian text-center bg-secondary"
                                                    data-tgl="<?= $tgl ?>">
                                                    <?= buat_tanggal(date('D, d M Y', strtotime($tgl))) ?>
                                                </td>
                                            </tr>
                                            <tr>
                                                <th class="text-center">Jam ke</th>
                                                <th class="text-center align-middle">Mapel</th>
                                                <th class="align-middle d-none d-md-block">Jenis Penilaian</th>
                                                <th class="align-middle">Status</th>
                                            </tr>
                                            <?php
                                            foreach ($jadwals as $key => $jadwal)  :
                                                $jam_ke = $jadwal->jam_ke == '0' ? '1' : $jadwal->jam_ke;
                                                $kk = unserialize($jadwal->bank_kelas ?? '');
                                                $arrKelasCbt = [];
                                                foreach ($kk as $k) {
                                                    array_push($arrKelasCbt, $k['kelas_id']);
                                                }

                                                $startDay = strtotime($jadwal->tgl_mulai);
                                                $endDay = strtotime($jadwal->tgl_selesai);
                                                $today = strtotime(date('Y-m-d'));

                                                $hariMulai = new DateTime($jadwal->tgl_mulai);
                                                $hariSampai = new DateTime($jadwal->tgl_selesai);

                                                $sesiMulai = new DateTime($sesi[$jamSesi]['mulai']);
                                                $sesiSampai = new DateTime($sesi[$jamSesi]['akhir']);
                                                $now = strtotime(date('H:i'));

                                                $durasi = $elapsed[$jadwal->id_jadwal];
                                                $jadwal_selesai[$jadwal->tgl_mulai][$jadwal->jam_ke] = $durasi != null
                                                    ? $durasi->status == '2'
                                                    : false;

                                                if ($durasi != null) {
                                                    $selesai = $durasi->selesai != null;
                                                    $lanjutkan = $durasi->lama_ujian != null;
                                                    $reset = $durasi->reset;
                                                    if ($lanjutkan != null && !$selesai) $bg = 'btn-warning';
                                                    elseif ($selesai) $bg = 'btn-success';
                                                    else {
                                                        $bg = 'btn-danger';
                                                    }
                                                } else {
                                                    $selesai = false;
                                                    $lanjutkan = false;
                                                    $reset = 0;
                                                    $bg = 'btn-danger';
                                                }

                                                $status = '';
                                                if (!$lanjutkan && $reset == 0 && !$selesai) {
                                                    if ($today < $startDay) {
                                                        $status = '<button id="' . $jadwal->id_jadwal . '" class="status-table btn btn-disabled ' . $bg . '"'
                                                            . ' data-tgl="' . $jadwal->tgl_mulai . '" data-jamke="' . $jadwal->jam_ke . '">'
                                                            . ' <b>BELUM DIMULAI</b></button>';
                                                    } elseif ($today > $endDay) {
                                                        $status = '<button id="' . $jadwal->id_jadwal . '" class="status-table btn btn-disabled ' . $bg . '"'
                                                            . ' data-tgl="' . $jadwal->tgl_mulai . '" data-jamke="' . $jadwal->jam_ke . '">'
                                                            . ' <b>SUDAH BERAKHIR</b></button>';
                                                    } else {
                                                        if ($now < strtotime($sesiMulai->format('H:i'))) {
                                                            $status = '<button id="' . $jadwal->id_jadwal . '" class="status-table btn btn-disabled ' . $bg . '"'
                                                                . ' data-tgl="' . $jadwal->tgl_mulai . '" data-jamke="' . $jadwal->jam_ke . '">'
                                                                . ' <b>' . strtoupper($cbt_info->nama_sesi ?? '') . ' BELUM DIMULAI</b></button>';
                                                        } elseif ($now > strtotime($sesiSampai->format('H:i'))) {
                                                            $status = '<button id="' . $jadwal->id_jadwal . '" class="status-table btn btn-disabled ' . $bg . '"'
                                                                . ' data-tgl="' . $jadwal->tgl_mulai . '" data-jamke="' . $jadwal->jam_ke . '">'
                                                                . '<b>' . strtoupper($cbt_info->nama_sesi ?? '') . ' SUDAH BERAKHIR</b></button>';
                                                        } else {
                                                            if (isset($jadwal_selesai[$jadwal->tgl_mulai][$jadwal->jam_ke - 1]) && $jadwal_selesai[$jadwal->tgl_mulai][$jadwal->jam_ke - 1] == false) {
                                                                $status = '<button id="' . $jadwal->id_jadwal . '"'
                                                                    . ' class="status-table btn btn-disabled ' . $bg . '" disabled>'
                                                                    . ' <b>MENUNGGU</b></button>';
                                                            } else {
                                                                $status = '<button id="' . $jadwal->id_jadwal . '"'
                                                                    . ' onclick="location.href=\'' . base_url() . 'siswa/konfirmasi/' . $jadwal->id_jadwal . '\'"'
                                                                    . ' class="status-table btn ' . $bg . '"'
                                                                    . ' data-tgl="' . $jadwal->tgl_mulai . '" data-jamke="' . $jadwal->jam_ke . '">'
                                                                    . ' <b>KERJAKAN</b></button>';
                                                            }
                                                        }
                                                    }
                                                } elseif ($lanjutkan && !$selesai) {
                                                    $status = '<button id="' . $jadwal->id_jadwal . '" class="status-table btn ' . $bg . '"'
                                                        . ' onclick="location.href=\'' . base_url() . 'siswa/konfirmasi/' . $jadwal->id_jadwal . '\'"'
                                                        . ' data-tgl="' . $jadwal->tgl_mulai . '" data-jamke="' . $jadwal->jam_ke . '">'
                                                        . ' <b>LANJUTKAN</b></button>';
                                                } else {
                                                    $status = '<button id="' . $jadwal->id_jadwal . '" class="status-table btn btn-disabled ' . $bg . '"'
                                                        . ' data-tgl="' . $jadwal->tgl_mulai . '" data-jamke="' . $jadwal->jam_ke . '">'
                                                        . ' <b>SUDAH SELESAI</b></button>';
                                                } ?>
                                                <tr>
                                                    <td class="text-center"><?= $jam_ke ?>
                                                        <br><?= $jadwal->durasi_ujian ?> mnt
                                                    </td>
                                                    <td class="text-center"><?= $jadwal->nama_mapel ?><br>
                                                        <small class="d-block d-md-none"><?= $jadwal->nama_jenis ?></small>
                                                    </td>
                                                    <td class="d-none d-md-block"><?= $jadwal->nama_jenis ?></td>
                                                    <td><?= $status ?></td>
                                                </tr>
                                            <?php
                                            endforeach;
                                        endif;
                                    endforeach; ?>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>
</div>