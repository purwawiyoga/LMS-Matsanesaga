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
                $today = date("Y-m-d");
                $tugas = $tugass[$today];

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
                    <div class="card card-red my-shadow">
                        <div class="card-header d-flex flex-wrap align-items-center justify-content-between" style="gap: 0.5rem;">
                            <div class="card-title mb-0 d-flex align-items-center" style="gap: 0.5rem;">
                                <i class="fas fa-tasks" style="color: var(--ui-accent);"></i>
                                <span>TUGAS HARI INI</span>
                            </div>
                            <span class="badge" style="background: var(--ui-accent-soft); color: var(--ui-accent); font-weight: 700; padding: 0.35rem 0.65rem; border-radius: 999px;">
                                <?= buat_tanggal(date('D, d M Y')) ?>
                            </span>
                        </div>
                        <div class="card-body">
                            <div class="siswa-filter-bar">
                                <div class="siswa-filter-search">
                                    <i class="fas fa-search"></i>
                                    <input type="search" id="tugas-search" class="form-control" placeholder="Cari mapel, kode tugas, atau guru...">
                                </div>
                                <div class="siswa-filter-chips">
                                    <button type="button" class="ui-chip is-active js-tugas-chip" data-filter="all">Semua</button>
                                    <button type="button" class="ui-chip js-tugas-chip" data-filter="ada">Ada Tugas</button>
                                    <button type="button" class="ui-chip js-tugas-chip" data-filter="kosong">Kosong</button>
                                </div>
                            </div>
                            <div class="row">
                                <?php
                                $jamMulai = new DateTime($kbm->kbm_jam_mulai);
                                $jamSampai = new DateTime($kbm->kbm_jam_mulai);

                                if (count($tugas) > 0) :
                                    for ($i = 0; $i < $kbm->kbm_jml_mapel_hari; $i++) :
                                        $jamke = $i + 1;
                                        if (in_array($jamke, $arrIst)) :
                                            $jamSampai->add(new DateInterval('PT' . $arrDur[$jamke] . 'M'));
                                            $timeRange = $jamMulai->format('H:i') . ' - ' . $jamSampai->format('H:i');
                                            ?>
                                            <div class="col-md-6 col-lg-4 mb-3 js-tugas-item" data-status="all" data-search="istirahat jam <?= $jamke ?>">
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
                                            if (isset($tugas[$jamke]->id_materi)) :
                                                $tkelas = '';
                                                $arrkelas = unserialize($tugas[$jamke]->materi_kelas ?? '');
                                                foreach ($arrkelas as $k => $kls) {
                                                    if ($k > 0) $tkelas .= ', ';
                                                    $tkelas .= $kelas[$kls];
                                                }
                                                $searchBlob = strtolower($tugas[$jamke]->kode_materi . ' ' . $tugas[$jamke]->nama_mapel . ' ' . $tugas[$jamke]->nama_guru);
                                                ?>
                                                <div class="col-md-6 col-lg-4 mb-3 js-tugas-item" data-status="ada" data-search="<?= html_escape($searchBlob) ?>">
                                                    <div class="lms-slot-card jam" data-time-range="<?= $timeRange ?>">
                                                        <div class="lms-slot-head">
                                                            <span class="js-live-slot-target">Jam ke <?= $jamke ?></span>
                                                            <span class="lms-slot-time"><i class="far fa-clock mr-1"></i><?= $timeRange ?></span>
                                                        </div>
                                                        <div class="lms-slot-body is-tugas">
                                                            <div class="lms-slot-code"><?= $tugas[$jamke]->kode_materi ?></div>
                                                            <div class="lms-slot-subject" title="<?= html_escape($tugas[$jamke]->nama_mapel) ?>"><?= $tugas[$jamke]->nama_mapel ?></div>
                                                            <div class="lms-slot-meta"><i class="fas fa-chalkboard-teacher mr-1"></i><?= $tugas[$jamke]->nama_guru ?></div>
                                                            <div class="lms-slot-meta"><i class="fas fa-users mr-1"></i>Kelas: <?= $tkelas ?></div>
                                                        </div>
                                                        <div class="lms-slot-footer">
                                                            <a href="<?= base_url('siswa/bukatugas/' . $tugas[$jamke]->id_kjm . '/' . $jamke) ?>" class="btn btn-accent">
                                                                BUKA TUGAS <i class="fas fa-arrow-right ml-1"></i>
                                                            </a>
                                                        </div>
                                                    </div>
                                                </div>
                                            <?php else: ?>
                                                <div class="col-md-6 col-lg-4 mb-3 js-tugas-item" data-status="kosong" data-search="<?= html_escape(strtolower($tugas[$jamke]->nama_mapel ?? '')) ?>">
                                                    <div class="lms-slot-card jam" data-time-range="<?= $timeRange ?>">
                                                        <div class="lms-slot-head">
                                                            <span class="js-live-slot-target">Jam ke <?= $jamke ?></span>
                                                            <span class="lms-slot-time"><i class="far fa-clock mr-1"></i><?= $timeRange ?></span>
                                                        </div>
                                                        <div class="lms-slot-empty">
                                                            <div class="font-weight-bold text-secondary"><?= $tugas[$jamke]->nama_mapel ?? '' ?></div>
                                                            <div>Tidak ada tugas</div>
                                                        </div>
                                                    </div>
                                                </div>
                                            <?php endif;
                                            $jamMulai->add(new DateInterval('PT' . $kbm->kbm_jam_pel . 'M'));
                                        endif;
                                    endfor; ?>
                                    <div id="tugas-filter-empty" class="col-12 d-none">
                                        <div class="alert alert-default-secondary text-center mb-0">Tidak ada tugas yang cocok dengan filter pencarian.</div>
                                    </div>
                                <?php else: ?>
                                    <div class="col-12">
                                        <div class="alert alert-default-warning text-center mb-0">Belum ada jadwal pelajaran</div>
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
                                TUGAS SEMINGGU
                            </h5>
                        </div>
                        <div class="card-body">
                            <ul class="nav nav-pills siswa-week-pills mb-3" id="pills-tab" role="tablist">
                                <?php foreach ($week as $index => $tgl) :
                                    $active = $index == 0 ? 'active' : '';
                                    $selected = $index == 0 ? 'true' : 'false';
                                    ?>
                                    <li class="nav-item" role="presentation">
                                        <a type="button" class="btn nav-link seminggu <?= $active ?>" id="<?= $tgl ?>"
                                           data-toggle="pill" data-target="#tab-<?= $tgl ?>" type="button" role="tab"
                                           aria-controls="<?= $tgl ?>" aria-selected="<?= $selected ?>">
                                            <?= str_replace(',', '<br>', singkat_tanggal(date('D, d M', strtotime($tgl)))) ?>
                                        </a>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                            <div class="tab-content" id="pills-tabContent">
                                <?php
                                $jamMulai = new DateTime($kbm->kbm_jam_mulai);
                                $jamSampai = new DateTime($kbm->kbm_jam_mulai);

                                foreach ($tugass as $tg => $mat) :
                                    $show = $tg == $today ? 'show active' : '';
                                    ?>
                                    <div class="tab-pane fade <?= $show ?>" id="tab-<?= $tg ?>" role="tabpanel"
                                         aria-labelledby="tab-<?= $tg ?>-tab">
                                        <?php
                                        //echo '<pre>';
                                        //var_dump($logs[$tg]);
                                        //echo '</pre>';
                                        //$log = $logs[$tg];
                                        ?>
                                        <table class="table table-sm">
                                            <tr class="alert alert-default-secondary">
                                                <th class="text-center">Jam Ke</th>
                                                <th>Mata Pelajaran</th>
                                                <th>Tugas</th>
                                                <th class="text-center">Status</th>
                                            </tr>
                                            <?php
                                            foreach ($mat as $jam => $mtr) :
                                                ?>
                                                <?php if (in_array($jam, $arrIst)) :
                                                $jamSampai->add(new DateInterval('PT' . $arrDur[$jam] . 'M'));
                                                ?>
                                                <tr>
                                                    <td class="text-center align-middle">
                                                        <?= $jam ?><br>
                                                        <small>
                                                            <?= $jamMulai->format('H:i') ?>
                                                            s/d <?= $jamSampai->format('H:i') ?>
                                                        </small>
                                                    </td>
                                                    <td colspan="3" class="align-middle">ISTIRAHAT</td>
                                                </tr>
                                                <?php
                                                $jamMulai->add(new DateInterval('PT' . $arrDur[$jam] . 'M'));
                                            else :
                                                $jamSampai->add(new DateInterval('PT' . $kbm->kbm_jam_pel . 'M'));
                                                if (isset($tugas[$jamke]->id_materi)) : ?>
                                                    <tr>
                                                        <td class="text-center align-middle">
                                                            <?= $jam ?><br>
                                                            <small>
                                                                <?= $jamMulai->format('H:i') ?>
                                                                s/d <?= $jamSampai->format('H:i') ?>
                                                            </small>
                                                        </td>
                                                        <?php
                                                        if (isset($mtr->id_kjm)) :
                                                            $status = '';
                                                            //var_dump($log[$mtr->id_kjm]);
                                                            if (count($log) > 0) {
                                                                if (isset($log[$mtr->id_kjm]) && $log[$mtr->id_kjm]->finish_time != null) {
                                                                    $status = '<a href="' . base_url() . 'siswa/bukatugas/' . $mtr->id_kjm . '/' . $tg . '" class="btn btn-success">Selesai</a>';
                                                                } else {
                                                                    $status = '<a href="' . base_url() . 'siswa/bukatugas/' . $mtr->id_kjm . '/' . $tg . '" class="btn btn-warning">Belum Selesai</a>';
                                                                }
                                                            } else {
                                                                $status = '<a href="' . base_url() . 'siswa/bukatugas/' . $mtr->id_kjm . '/' . $tg . '" class="btn btn-danger">Belum Dikerjakan</a>';
                                                            }
                                                            ?>
                                                            <td class="align-middle"><?= $mtr->nama_mapel ?></td>
                                                            <td class="align-middle"
                                                                style="line-height: 1"><?= $mtr->kode_materi ?>
                                                                <br><small><?= $mtr->judul_materi ?></small>
                                                            </td>
                                                            <td class="text-center align-middle"><?= $status ?></td>
                                                        <?php else: ?>
                                                            <td class="align-middle"><?= $mtr->nama_mapel ?></td>
                                                            <td class="align-middle">-</td>
                                                            <td class="text-center align-middle">-</td>
                                                        <?php endif; ?>
                                                    </tr>
                                                <?php else: ?>
                                                    <!--
                                                <div class="card-header">
                                                    <div class="card-title">
                                                        <b>JAM KE <?= $jamke ?></b>
                                                    </div>
                                                    <div class="card-tools">
                                                        <i class="fa fa-clock-o text-gray mr-1"></i>
                                                        <?= $jamMulai->format('H:i') ?> s/d <?= $jamSampai->format('H:i') ?>
                                                    </div>
                                                </div>
                                                <div class="card-body p-0">
                                                    <div class="text-center" style="min-height: 185px;">
                                                        <br>
                                                        <br>
                                                        <?= $tugas[$jamke]->nama_mapel ?>
                                                        <p><b>Tidak ada tugas</b></p>
                                                    </div>
                                                </div>
                                                -->
                                                <?php endif; ?>
                                                <?php
                                                $jamMulai->add(new DateInterval('PT' . $kbm->kbm_jam_pel . 'M'));
                                            endif; ?>
                                            <?php endforeach; ?>
                                        </table>
                                    </div>
                                <?php endforeach; ?>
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
                searchInput: '#tugas-search',
                chipSelector: '.js-tugas-chip',
                itemSelector: '.js-tugas-item',
                emptySelector: '#tugas-filter-empty'
            });
            window.GarudaUI.highlightActiveSchedule(document);
        }
    });
</script>
