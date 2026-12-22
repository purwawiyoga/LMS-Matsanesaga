<?php
/**
 * Created by IntelliJ IDEA.
 * User: multazam
 * Date: 07/08/20
 * Time: 22:29
 */
?>
<div class="content-wrapper" style="margin-top: -1px;">
    <div class="sticky">
    </div>
    <section class="content overlap p-4">
        <div class="container">
            <div class="row">
                <div class="col-12">
                    <?php $this->load->view('members/siswa/templates/top'); ?>
                </div>
            </div>

            <div class="row">
                <?php
                if (isset($kbm->istirahat)) {
                    $ist = json_decode(json_encode($kbm->istirahat));
                    $jmlIst = json_decode(json_encode(unserialize($ist ?? '')));
                    $arrIst = [];
                    foreach ($jmlIst as $istirahat) {
                        array_push($arrIst, $istirahat->ist);
                        $arrDur[$istirahat->ist] = $istirahat->dur;
                    }
                }
                ?>
                <div class="col-12">
                    <div class="card card-primary my-shadow">
                        <div class="card-header d-flex flex-wrap align-items-center justify-content-between" style="gap: 0.5rem;">
                            <div class="card-title mb-0 d-flex align-items-center" style="gap: 0.5rem;">
                                <i class="fas fa-book-open" style="color: var(--ui-primary);"></i>
                                <span><?= strtoupper($judul ?? '') ?> HARI INI</span>
                            </div>
                            <span class="badge" style="background: var(--ui-primary-soft); color: var(--ui-primary); font-weight: 700; padding: 0.35rem 0.65rem; border-radius: 999px;">
                                <?= buat_tanggal(date('D, d M Y')) ?>
                            </span>
                        </div>
                        <div class="card-body">
                            <div class="siswa-filter-bar">
                                <div class="siswa-filter-search">
                                    <i class="fas fa-search"></i>
                                    <input type="search" id="materi-search" class="form-control" placeholder="Cari mapel, kode, atau guru...">
                                </div>
                                <div class="siswa-filter-chips">
                                    <button type="button" class="ui-chip is-active js-materi-chip" data-filter="all">Semua</button>
                                    <button type="button" class="ui-chip js-materi-chip" data-filter="ada">Ada Konten</button>
                                    <button type="button" class="ui-chip js-materi-chip" data-filter="selesai">Selesai</button>
                                    <button type="button" class="ui-chip js-materi-chip" data-filter="belum">Belum Selesai</button>
                                </div>
                            </div>
                            <div class="row">
                                <?php
                                $today = date("Y-m-d");
                                if ($kbm != null) :
                                $log = isset($logs[$today]) ? $logs[$today] : [];
                                $materi = isset($materis[$today]) ? $materis[$today] : [];
                                $jamMulai = new DateTime($kbm->kbm_jam_mulai);
                                $jamSampai = new DateTime($kbm->kbm_jam_mulai);

                                if (count($materi) > 0) :
                                    for ($i = 0; $i < $kbm->kbm_jml_mapel_hari; $i++) :
                                        $jamke = $i + 1;
                                        if (in_array($jamke, $arrIst)) :
                                            $jamSampai->add(new DateInterval('PT' . $arrDur[$jamke] . 'M'));
                                            $timeRange = $jamMulai->format('H:i') . ' - ' . $jamSampai->format('H:i');
                                            ?>
                                            <div class="col-md-6 col-lg-4 mb-3 js-materi-item" data-status="all" data-search="istirahat jam <?= $jamke ?>">
                                                <div class="lms-slot-card jam" data-time-range="<?= $timeRange ?>">
                                                    <div class="lms-slot-head">
                                                        <span class="js-live-slot-target">Jam ke <?= $jamke ?></span>
                                                        <span class="lms-slot-time"><i class="far fa-clock mr-1"></i><?= $timeRange ?></span>
                                                    </div>
                                                    <div class="lms-slot-empty">
                                                        <span class="badge" style="background: var(--ui-accent-soft); color: var(--ui-accent); font-weight: 700; padding: 0.35rem 0.8rem;">ISTIRAHAT</span>
                                                    </div>
                                                </div>
                                            </div>
                                            <?php
                                            $jamMulai->add(new DateInterval('PT' . $arrDur[$jamke] . 'M'));
                                        else :
                                            $jamSampai->add(new DateInterval('PT' . $kbm->kbm_jam_pel . 'M'));
                                            $timeRange = $jamMulai->format('H:i') . ' - ' . $jamSampai->format('H:i');
                                            if (isset($materi[$jamke]->id_materi)) :
                                                $tkelas = '';
                                                $arrkelas = unserialize($materi[$jamke]->materi_kelas ?? '');
                                                foreach ($arrkelas as $k => $kls) {
                                                    if ($k > 0) $tkelas .= ', ';
                                                    if (isset($kelas[$kls])) $tkelas .= $kelas[$kls];
                                                }
                                                $isDone = isset($log[$materi[$jamke]->id_kjm]) && $log[$materi[$jamke]->id_kjm]->finish_time != null && $log[$materi[$jamke]->id_kjm]->nilai != '0';
                                                $filterStatus = $isDone ? 'ada selesai' : 'ada belum';
                                                $searchBlob = strtolower($materi[$jamke]->kode_materi . ' ' . $materi[$jamke]->nama_mapel . ' ' . $materi[$jamke]->nama_guru);
                                                $disabled = new DateTime('NOW') < $jamMulai;
                                                $href = $disabled == '' ? base_url('siswa/buka' . $subjudul . '/' . $materi[$jamke]->id_kjm . '/' . $jamke) : 'javascript:void(0)';
                                                ?>
                                                <div class="col-md-6 col-lg-4 mb-3 js-materi-item" data-status="<?= $filterStatus ?>" data-search="<?= html_escape($searchBlob) ?>">
                                                    <div class="lms-slot-card jam" data-time-range="<?= $timeRange ?>">
                                                        <div class="lms-slot-head">
                                                            <span class="js-live-slot-target">Jam ke <?= $jamke ?></span>
                                                            <span class="lms-slot-time"><i class="far fa-clock mr-1"></i><?= $timeRange ?></span>
                                                        </div>
                                                        <div class="lms-slot-body is-materi">
                                                            <div class="lms-slot-code"><?= $materi[$jamke]->kode_materi ?></div>
                                                            <div class="lms-slot-subject" title="<?= html_escape($materi[$jamke]->nama_mapel) ?>"><?= $materi[$jamke]->nama_mapel ?></div>
                                                            <div class="lms-slot-meta"><i class="fas fa-chalkboard-teacher mr-1"></i><?= $materi[$jamke]->nama_guru ?></div>
                                                            <div class="lms-slot-meta"><i class="fas fa-users mr-1"></i>Kelas: <?= $tkelas ?></div>
                                                        </div>
                                                        <div class="lms-slot-footer">
                                                            <?php if (count($log) > 0 && isset($log[$materi[$jamke]->id_kjm]) && $log[$materi[$jamke]->id_kjm]->finish_time != null) :
                                                                if ($log[$materi[$jamke]->id_kjm]->nilai != '0') : ?>
                                                                    <button type="button" class="btn btn-success"
                                                                            data-nilai="<?= $log[$materi[$jamke]->id_kjm]->nilai ?>"
                                                                            data-text="<?= $log[$materi[$jamke]->id_kjm]->catatan ?>"
                                                                            onclick="showDialog(this)">
                                                                        <i class="fas fa-check-circle"></i> SELESAI (Nilai: <?= $log[$materi[$jamke]->id_kjm]->nilai ?>)
                                                                    </button>
                                                                <?php else : ?>
                                                                    <a href="<?= $href ?>" class="btn btn-warning text-dark <?= $disabled ? 'disabled' : '' ?>">
                                                                        ULANGI <?= strtoupper($judul ?? '') ?> <i class="fas fa-redo ml-1"></i>
                                                                    </a>
                                                                <?php endif; ?>
                                                            <?php elseif (count($log) > 0 && isset($log[$materi[$jamke]->id_kjm])) : ?>
                                                                <a href="<?= $href ?>" class="btn btn-accent <?= $disabled ? 'disabled' : '' ?>">
                                                                    LANJUTKAN <i class="fas fa-arrow-right ml-1"></i>
                                                                </a>
                                                            <?php else : ?>
                                                                <a href="<?= $href ?>" class="btn btn-primary <?= $disabled ? 'disabled' : '' ?>">
                                                                    BUKA <?= strtoupper($judul ?? '') ?> <i class="fas fa-arrow-right ml-1"></i>
                                                                </a>
                                                            <?php endif; ?>
                                                        </div>
                                                    </div>
                                                </div>
                                            <?php else: ?>
                                                <div class="col-md-6 col-lg-4 mb-3 js-materi-item" data-status="kosong" data-search="<?= html_escape(strtolower($materi[$jamke]->nama_mapel ?? '')) ?>">
                                                    <div class="lms-slot-card jam" data-time-range="<?= $timeRange ?>">
                                                        <div class="lms-slot-head">
                                                            <span class="js-live-slot-target">Jam ke <?= $jamke ?></span>
                                                            <span class="lms-slot-time"><i class="far fa-clock mr-1"></i><?= $timeRange ?></span>
                                                        </div>
                                                        <div class="lms-slot-empty">
                                                            <div class="font-weight-bold text-secondary"><?= $materi[$jamke]->nama_mapel ?? '' ?></div>
                                                            <div>Tidak ada <?= $subjudul ?></div>
                                                        </div>
                                                    </div>
                                                </div>
                                            <?php endif;
                                            $jamMulai->add(new DateInterval('PT' . $kbm->kbm_jam_pel . 'M'));
                                        endif;
                                    endfor; ?>
                                    <div id="materi-filter-empty" class="col-12 d-none">
                                        <div class="alert alert-default-secondary text-center mb-0">Tidak ada <?= $subjudul ?> yang cocok dengan filter pencarian.</div>
                                    </div>
                                <?php else: ?>
                                    <div class="col-12">
                                        <div class="alert alert-default-warning text-center mb-0">
                                            <?= date('N') == 7 ? 'Hari Minggu' : 'Belum ada jadwal pelajaran'; ?>
                                        </div>
                                    </div>
                                <?php endif; ?>
                                <?php else: ?>
                                    <div class="col-12">
                                        <div class="alert alert-default-secondary text-center mb-0" role="alert">
                                            Jadwal belum dibuat.
                                        </div>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-12">
                    <div class="card my-shadow">
                        <div class="card-header">
                            <h5 class="text-center">
                                <?= strtoupper($judul ?? '') ?> TERDAHULU
                            </h5>
                        </div>
                        <div class="card-body">
                            <ul class="nav nav-pills siswa-week-pills mb-3" id="pills-tab" role="tablist">
                                <?php foreach ($week as $index => $tgl) :
                                    $idhari = date('N', strtotime($tgl));
                                    $hari = date('Y-m-d');
                                    if ($tgl != $hari && $idhari != '7') :
                                        $active = $tgl == $today ? 'active' : '';
                                        $selected = $tgl == $today ? 'true' : 'false';
                                        ?>
                                        <li class="nav-item" role="presentation">
                                            <a type="button" class="btn nav-link seminggu <?= $active ?>"
                                               id="<?= $tgl ?>"
                                               data-toggle="pill" data-target="#tab-<?= $tgl ?>" type="button"
                                               role="tab" aria-controls="<?= $tgl ?>" aria-selected="<?= $selected ?>">
                                                <?= str_replace(',', '<br>', singkat_tanggal(date('D, d M', strtotime($tgl)))) ?>
                                            </a>
                                        </li>
                                    <?php endif; endforeach; ?>
                            </ul>
                            <div class="tab-content" id="pills-tabContent">
                                <?php
                                $hari = date('Y-m-d');
                                if ($kbm != null) :
                                $jamMulai = new DateTime($kbm->kbm_jam_mulai);
                                $jamSampai = new DateTime($kbm->kbm_jam_mulai);

                                foreach ($materis as $tg => $mat) :
                                    if ($tg != $hari) :
                                        $show = $tg == $today ? 'show active' : '';
                                        $stg = explode('-', $tg ?? '');
                                        $y = $stg[0];
                                        $m = $stg[1];
                                        $d = $stg[2];
                                        $jamMulai->setDate($y, $m, $d);
                                        $jamSampai->setDate($y, $m, $d);
                                        ?>
                                        <div class="tab-pane fade <?= $show ?>" id="tab-<?= $tg ?>" role="tabpanel"
                                             aria-labelledby="tab-<?= $tg ?>-tab">
                                            <?php
                                            $log = isset($logs[$tg]) ? $logs[$tg] : [];
                                            ?>
                                            <table class="table table-sm">
                                                <tr class="alert alert-default-secondary">
                                                    <th class="text-center">Jam Ke</th>
                                                    <th>Mata Pelajaran</th>
                                                    <th><?= $judul ?></th>
                                                    <th class="text-center">Status</th>
                                                </tr>
                                                <?php
                                                $jamke = 0;
                                                for ($i = 0; $i < $kbm->kbm_jml_mapel_hari; $i++) :
                                                    $jamke = $i + 1;
                                                    ?>
                                                    <?php if (in_array($jamke, $arrIst)) :
                                                    $jamSampai->add(new DateInterval('PT' . $arrDur[$jamke] . 'M'));
                                                    ?>
                                                    <tr>
                                                        <td class="text-center align-middle">
                                                            <?= $jamke ?><br>
                                                            <small>
                                                                <?= $jamMulai->format('H:i') ?>
                                                                s/d <?= $jamSampai->format('H:i') ?>
                                                            </small>
                                                        </td>
                                                        <td colspan="3" class="align-middle">ISTIRAHAT</td>
                                                    </tr>
                                                    <?php
                                                    $jamMulai->add(new DateInterval('PT' . $arrDur[$jamke] . 'M'));
                                                else :
                                                    $jamSampai->add(new DateInterval('PT' . $kbm->kbm_jam_pel . 'M'));
                                                    $disabled = new DateTime('NOW') < $jamMulai ? 'btn-disabled' : '';
                                                    if (isset($mat[$jamke]->id_kjm)) :
                                                        $href = $disabled == '' ? base_url() . 'siswa/buka' . $subjudul . '/' . $mat[$jamke]->id_kjm . '/' . $jamke : 'javascript:void(0)';
                                                        $status = '';
                                                        if (count($log) > 0) {
                                                            if (isset($log[$mat[$jamke]->id_kjm]) && $log[$mat[$jamke]->id_kjm]->finish_time != null) {
                                                                // $status = '<a href="' . $href . '" class="btn btn-success ' . $disabled . '">Selesai</a>';
                                                                //========
                                                                if ($log[$mat[$jamke]->id_kjm]->nilai == '0') {
                                                                    $status = '<a href="' . $href . '" class="btn btn-danger ' . $disabled . '">Ulangi</a>';
                                                                } else {
                                                                    $status = '<span class="btn btn-success"  data-nilai="' . $log[$mat[$jamke]->id_kjm]->nilai . '"
                                                                              data-text="' . $log[$mat[$jamke]->id_kjm]->catatan . '"
                                                                              onclick="showDialog(this)"><b>Selesai</b></span>';
                                                                }
                                                                //=========
                                                            } else {
                                                                $status = '<a href="' . $href . '" class="btn btn-warning ' . $disabled . '">Belum Selesai</a>';
                                                            }
                                                        } else {
                                                            $status = '<a href="' . $href . '" class="btn btn-danger ' . $disabled . '">Belum Dikerjakan</a>';
                                                        }
                                                        ?>
                                                        <tr>
                                                            <td class="text-center align-middle">
                                                                <?= $jamke ?><br>
                                                                <small>
                                                                    <?= $jamMulai->format('H:i') ?>
                                                                    s/d <?= $jamSampai->format('H:i') ?>
                                                                </small>
                                                            </td>
                                                            <td class="align-middle"><?= $mat[$jamke]->nama_mapel ?></td>
                                                            <td class="align-middle"
                                                                style="line-height: 1"><?= $mat[$jamke]->kode_materi ?>
                                                                <br>
                                                                <small><?= $mat[$jamke]->judul_materi ?></small>
                                                            </td>
                                                            <td class="text-center align-middle"><?= $status ?></td>
                                                        </tr>
                                                    <?php else: ?>
                                                        <tr>
                                                            <td class="text-center align-middle">
                                                                <?= $jamke ?><br>
                                                                <small>
                                                                    <?= $jamMulai->format('H:i') ?>
                                                                    s/d <?= $jamSampai->format('H:i') ?>
                                                                </small>
                                                            </td>
                                                            <td class="align-middle"><?= isset($mat[$jamke]) ? $mat[$jamke]->nama_mapel : '' ?></td>
                                                            <td class="align-middle">-</td>
                                                            <td class="text-center align-middle">-</td>
                                                        </tr>
                                                    <?php endif; ?>
                                                    <?php
                                                    $jamMulai->add(new DateInterval('PT' . $kbm->kbm_jam_pel . 'M'));
                                                endif; ?>
                                                <?php endfor; ?>
                                            </table>
                                        </div>
                                    <?php endif; endforeach;
                                    else: ?>
                                        <div class="col-12 p-0">
                                            <div class="alert align-content-center" role="alert">
                                                Jadwal belum dibuat.
                                            </div>
                                        </div>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="overlay d-none" id="loading">
                            <div class="spinner-grow"></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>
</div>

<script>
    $(document).ready(function () {
        if (window.GarudaUI) {
            window.GarudaUI.initCardFilter({
                searchInput: '#materi-search',
                chipSelector: '.js-materi-chip',
                itemSelector: '.js-materi-item',
                emptySelector: '#materi-filter-empty'
            });
            window.GarudaUI.highlightActiveSchedule(document);
        }
    });

    function showDialog(sel) {
        swal.fire({
            title: "HASIL <?= strtoupper($judul ?? '') ?>",
            html: '<table class="table table-striped table-bordered w-100">' +
                '    <tr>' +
                '        <th>NILAI</th>' +
                '        <th>Catatan Guru</th>' +
                '    </tr>' +
                '    <tr>' +
                '        <td class="text-lg text-bold">' + $(sel).data('nilai') + '</td>' +
                '        <td>' + $(sel).data('text') + '</td>' +
                '    </tr>' +
                '</table>',
            confirmButtonText: "TUTUP"
        })
    }
</script>
