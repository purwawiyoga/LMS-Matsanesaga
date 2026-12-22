<!-- Content Wrapper. Contains page content -->
<div class="content-wrapper">
    <section class="content p-0">
        <div class="ui-dash-wrap">
            <?php
            $glassTones = ['p-sky', 'p-orange', 'p-mint', 'p-violet', 'p-pink'];
            $tlTones = ['tl-blue', 'tl-orange', 'tl-emerald', 'tl-violet', 'tl-sky'];

            $chartLabels = [];
            $chartValues = [];
            foreach ($info_box as $info) {
                $chartLabels[] = (string) $info->title;
                $chartValues[] = (int) $info->total;
            }
            $cbtReadyCount = 0;
            $cbtTotalCount = count($ujian_box);
            foreach ($ujian_box as $ub) {
                if ((int) $ub->total > 0) $cbtReadyCount++;
                $chartLabels[] = (string) $ub->title;
                $chartValues[] = (int) $ub->total;
            }
            $cbtReadyPct = $cbtTotalCount > 0 ? (int) round(($cbtReadyCount / $cbtTotalCount) * 100) : 0;
            $ringDash = round(($cbtReadyPct / 100) * 125.66, 1);

            $gradeSet = [];
            foreach ($kelases as $kLabel) {
                $parts = preg_split('/\s+/', trim((string) $kLabel));
                $g = isset($parts[0]) && $parts[0] !== '' ? strtoupper($parts[0]) : 'Lain';
                $gradeSet[$g] = true;
            }
            $gradeKeys = array_keys($gradeSet);
            $guruDisplayName = isset($guru->nama_guru) && $guru->nama_guru ? $guru->nama_guru : 'Guru';
            ?>

            <div class="ed-bento-shell">
                <aside class="ed-royal-panel" aria-label="Ringkasan Guru">
                    <div class="ed-royal-inner">
                        <div class="ed-royal-kicker">
                            <span class="ed-live-dot"></span>
                            <span><?= buat_tanggal(date('D, d M Y')) ?></span>
                        </div>
                        <h1 class="ed-royal-title">Halo, <?= html_escape($guruDisplayName) ?></h1>
                        <p class="ed-royal-sub">Kelola materi, jadwal mengajar, dan pantau pelaksanaan ujian dengan cepat.</p>

                        <div class="ed-royal-stat-grid">
                            <?php foreach ($info_box as $vIdx => $info) :
                                $gTone = $glassTones[$vIdx % count($glassTones)];
                                ?>
                                <div class="ed-glass-stat" <?= (count($info_box) % 2 === 1 && $vIdx === count($info_box) - 1) ? 'style="grid-column: span 2;"' : '' ?>>
                                    <span class="ed-glass-icon <?= $gTone ?>">
                                        <i class="fa fa-<?= $info->icon ?>"></i>
                                    </span>
                                    <div>
                                        <div class="ed-glass-val"><?= $info->total; ?></div>
                                        <div class="ed-glass-lbl"><?= $info->title; ?></div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>

                        <div class="ed-royal-divider"></div>
                        <div class="ed-royal-actions-title">Aksi Cepat</div>
                        <div class="ed-royal-actions">
                            <a href="<?= base_url('cbtbanksoal') ?>" class="ed-royal-action-btn is-accent">
                                <span><i class="far fa-folder-open mr-2"></i>Bank Soal CBT</span>
                                <i class="fas fa-arrow-right"></i>
                            </a>
                            <a href="<?= base_url('kelasmateri/materi') ?>" class="ed-royal-action-btn">
                                <span><i class="fas fa-book-open mr-2"></i>Materi Kelas</span>
                                <i class="fas fa-arrow-right"></i>
                            </a>
                            <a href="<?= base_url('cbtjadwal') ?>" class="ed-royal-action-btn">
                                <span><i class="far fa-calendar-alt mr-2"></i>Jadwal Ujian</span>
                                <i class="fas fa-arrow-right"></i>
                            </a>
                        </div>
                    </div>
                </aside>

                <div class="ed-main-col">
                    <div class="ed-top-row">
                        <div class="ed-surface-card">
                            <div class="ed-card-head">
                                <div class="ed-card-title-wrap">
                                    <span class="ui-card-icon"><i class="fas fa-chart-bar"></i></span>
                                    <div>
                                        <h2 class="ed-card-title">Statistik Mengajar &amp; CBT</h2>
                                        <p class="ed-card-sub">Ringkasan kelas, materi, dan perangkat ujian</p>
                                    </div>
                                </div>
                                <span class="ed-legend-pill">
                                    <span class="ed-legend-dot" style="background: #2563eb;"></span>
                                    <span>Aktif</span>
                                </span>
                            </div>
                            <div class="ed-chart-box">
                                <canvas id="edOverviewChart"
                                        data-chart-labels='<?= html_escape(json_encode($chartLabels)) ?>'
                                        data-chart-values='<?= html_escape(json_encode($chartValues)) ?>'></canvas>
                            </div>
                        </div>

                        <div class="ed-token-spotlight">
                            <div class="ed-token-head">
                                <span class="ed-token-badge">
                                    <i class="fas fa-key"></i> Token Ujian
                                </span>
                                <div class="ed-ring">
                                    <svg viewBox="0 0 48 48">
                                        <circle cx="24" cy="24" r="20" fill="none" stroke="rgba(249,115,22,0.22)" stroke-width="5"></circle>
                                        <circle cx="24" cy="24" r="20" fill="none" stroke="#ea580c" stroke-width="5" stroke-linecap="round"
                                                stroke-dasharray="<?= $ringDash ?> 125.66"></circle>
                                    </svg>
                                    <span class="ed-ring-val"><?= $cbtReadyPct ?>%</span>
                                </div>
                            </div>

                            <div class="d-flex flex-wrap align-items-center justify-content-between" style="gap: 0.65rem;">
                                <div class="ed-token-big" id="token-view"><?= $token->token != null ? $token->token : '------' ?></div>
                                <div class="d-flex align-items-center" style="gap: 0.4rem;">
                                    <button type="button" class="ui-token-copy js-copy-token">
                                        <i class="far fa-copy"></i><span>Salin</span>
                                    </button>
                                    <button type="button" class="ui-token-copy d-none" id="refresh-token">
                                        <i class="fa fa-refresh"></i><span>Segarkan</span>
                                    </button>
                                </div>
                            </div>

                            <div class="ed-mini-cbt-grid">
                                <?php foreach ($ujian_box as $info) : ?>
                                    <div class="ed-mini-cbt-pill">
                                        <span class="ed-mini-cbt-lbl"><?= $info->title; ?></span>
                                        <span class="ed-mini-cbt-num"><?= $info->total; ?></span>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>

                    <div class="ed-bottom-row">
                        <div class="d-flex flex-column" style="gap: 1.25rem; min-width: 0;">
                            <div class="ed-surface-card p-0 overflow-hidden">
                                <div class="ed-card-head px-4 pt-3 pb-2 mb-0">
                                    <div class="ed-card-title-wrap">
                                        <span class="ui-card-icon tone-info"><i class="far fa-clock"></i></span>
                                        <div>
                                            <h2 class="ed-card-title">Jadwal Hari Ini</h2>
                                            <p class="ed-card-sub">Timeline jam pelajaran hari ini</p>
                                        </div>
                                    </div>
                                    <a href="<?= base_url('kelasjadwal') ?>" class="btn btn-sm btn-outline-secondary" title="Lihat semua jadwal">
                                        <i class="fas fa-external-link-alt"></i>
                                    </a>
                                </div>

                                <?php if (count($kelases) > 0): ?>
                                    <div class="ui-class-switcher">
                                        <?php if (count($gradeKeys) > 1): ?>
                                            <div class="ui-grade-pills" role="group" aria-label="Filter Tingkat">
                                                <button type="button" class="ui-grade-pill is-active js-grade-pill" data-grade="all">Semua</button>
                                                <?php foreach ($gradeKeys as $gk): ?>
                                                    <button type="button" class="ui-grade-pill js-grade-pill" data-grade="<?= html_escape($gk) ?>">Kelas <?= html_escape($gk) ?></button>
                                                <?php endforeach; ?>
                                            </div>
                                        <?php endif; ?>
                                        <select class="custom-select ui-class-select js-class-select" aria-label="Pilih Kelas">
                                            <?php foreach ($kelases as $ky => $kelas) :
                                                $parts = preg_split('/\s+/', trim((string) $kelas));
                                                $g = isset($parts[0]) && $parts[0] !== '' ? strtoupper($parts[0]) : 'Lain';
                                                ?>
                                                <option value="tab_<?= $ky ?>" data-grade="<?= html_escape($g) ?>"><?= html_escape($kelas) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                <?php endif; ?>

                                <?php if (count($jadwals) > 0 && count($kbms) > 0): ?>
                                    <div class="tab-content">
                                        <?php
                                        $no = 1;
                                        foreach ($kelases as $ky => $kelas) :
                                            $arrIst = [];
                                            if (isset($kbms[$ky]->istirahat)) {
                                                foreach ($kbms[$ky]->istirahat as $istirahat) {
                                                    array_push($arrIst, $istirahat['ist']);
                                                    $arrDur[$istirahat['ist']] = $istirahat['dur'];
                                                }
                                            }
                                            $active = $no == 1 ? 'active' : '';
                                            ?>
                                            <div class="tab-pane js-schedule-pane <?= $active ?>" id="tab_<?= $ky ?>">
                                                <?php if (isset($kbms[$ky])) : ?>
                                                    <div class="ed-timeline-list">
                                                        <?php
                                                        $jamMulai = new DateTime($kbms[$ky]->kbm_jam_mulai);
                                                        $jamSampai = new DateTime($kbms[$ky]->kbm_jam_mulai);
                                                        for ($i = 0; $i < $kbms[$ky]->kbm_jml_mapel_hari; $i++) :
                                                            $jamke = $i + 1;
                                                            if (in_array($jamke, $arrIst)) :
                                                                $jamSampai->add(new DateInterval('PT' . $arrDur[$jamke] . 'M'));
                                                                $tr = $jamMulai->format('H:i') . ' - ' . $jamSampai->format('H:i');
                                                                ?>
                                                                <div class="ed-timeline-item tl-break jam" data-jamke="<?= $jamke ?>" data-time-range="<?= $tr ?>">
                                                                    <span class="ed-timeline-time"><?= $tr ?></span>
                                                                    <div class="ed-timeline-body js-live-slot-target">
                                                                        <span class="ed-timeline-subject" style="color: #b45309;">ISTIRAHAT</span>
                                                                    </div>
                                                                </div>
                                                                <?php
                                                                $jamMulai->add(new DateInterval('PT' . $arrDur[$jamke] . 'M'));
                                                            else :
                                                                $jamSampai->add(new DateInterval('PT' . $kbms[$ky]->kbm_jam_pel . 'M'));
                                                                $tr = $jamMulai->format('H:i') . ' - ' . $jamSampai->format('H:i');
                                                                $tlColor = $tlTones[$i % count($tlTones)];
                                                                ?>
                                                                <div class="ed-timeline-item <?= $tlColor ?> jam" data-jamke="<?= $jamke ?>" data-time-range="<?= $tr ?>">
                                                                    <span class="ed-timeline-time"><?= $tr ?></span>
                                                                    <div class="ed-timeline-body js-live-slot-target">
                                                                        <span class="ed-timeline-subject">
                                                                            <?= isset($jadwals[$ky][$jamke]) && $jadwals[$ky][$jamke]->kode != null ? $jadwals[$ky][$jamke]->kode : '--' ?>
                                                                        </span>
                                                                    </div>
                                                                </div>
                                                                <?php
                                                                $jamMulai->add(new DateInterval('PT' . $kbms[$ky]->kbm_jam_pel . 'M'));
                                                            endif;
                                                        endfor; ?>
                                                    </div>
                                                <?php else: ?>
                                                    <div class="p-3">
                                                        <div class="ui-empty-state">
                                                            <span class="ui-empty-icon"><i class="far fa-calendar"></i></span>
                                                            <div class="ui-empty-title">Belum Ada Jadwal</div>
                                                            <p class="ui-empty-desc">Jadwal untuk kelas <?= html_escape($kelas) ?> belum dibuat.</p>
                                                        </div>
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                            <?php $no++; endforeach; ?>
                                    </div>
                                <?php else: ?>
                                    <div class="p-3">
                                        <div class="ui-empty-state">
                                            <span class="ui-empty-icon"><i class="far fa-calendar-times"></i></span>
                                            <div class="ui-empty-title">Tidak Ada Jadwal Hari Ini</div>
                                            <p class="ui-empty-desc">Belum ada jam pelajaran aktif untuk hari ini.</p>
                                        </div>
                                    </div>
                                <?php endif; ?>
                            </div>

                            <div class="ed-surface-card">
                                <div class="ed-card-head">
                                    <div class="ed-card-title-wrap">
                                        <span class="ui-card-icon tone-accent"><i class="fas fa-graduation-cap"></i></span>
                                        <div>
                                            <h2 class="ed-card-title">Penilaian Hari Ini</h2>
                                            <p class="ed-card-sub">Daftar ruang, sesi, dan pengawas aktif</p>
                                        </div>
                                    </div>
                                </div>
                                <div class="table-responsive">
                                    <?php
                                    $no = 1;
                                    $jadwal_ujian = $jadwals_ujian[date('Y-m-d')] ?? [];
                                    if (count($jadwal_ujian) > 0) : ?>
                                        <table id="tbl-penilaian" class="table table-bordered">
                                            <tr>
                                                <th class="text-center align-middle">NO</th>
                                                <th class="text-center align-middle">RUANG</th>
                                                <th class="text-center align-middle">SESI</th>
                                                <!--
                                                <th class="text-center align-middle">JAM KE</th>
                                                -->
                                                <th class="text-center align-middle">MATA PELAJARAN</th>
                                                <th class="text-center align-middle">PENGAWAS</th>
                                            </tr>
                                            <?php
                                            foreach ($ruangs as $ruang => $sesis) :
                                                foreach ($sesis as $sesi) :
                                                    foreach ($jadwal_ujian as $jadwal) :
                                                        $id_guru = isset($pengawas[$jadwal[0]->id_jadwal])
                                                        && isset($pengawas[$jadwal[0]->id_jadwal][$ruang]) &&
                                                        isset($pengawas[$jadwal[0]->id_jadwal][$ruang][$sesi->sesi_id])
                                                            ? explode(',', $pengawas[$jadwal[0]->id_jadwal][$ruang][$sesi->sesi_id]->id_guru ?? '')
                                                            : [];

                                                        $badge_kelas = '';
                                                        $total_peserta = 0;
                                                        foreach ($jadwal as $jdw) {
                                                            $bank_kelass = $jdw->bank_kelas;
                                                            foreach ($bank_kelass as $bank_kelas) {
                                                                foreach ($jdw->peserta as $peserta) {
                                                                    $cnt = isset($peserta[$ruang]) && isset($peserta[$ruang][$sesi->sesi_id]) ?
                                                                        count($peserta[$ruang][$sesi->sesi_id]) : 0;
                                                                    if ($bank_kelas['kelas_id'] != null && $cnt > 0) {
                                                                        $total_peserta += $cnt;
                                                                        $badge_kelas .= ' <span class="badge badge-info">' . $kelases[$bank_kelas['kelas_id']] . ' ' . $cnt . ' siswa</span>';
                                                                    }
                                                                }
                                                            }
                                                        }

                                                        if ($total_peserta > 0) :
                                                            ?>
                                                            <tr>
                                                                <td class="text-center align-middle"><?= $no ?></td>
                                                                <td class="text-center align-middle"><?= $sesi->nama_ruang ?></td>
                                                                <td class="text-center align-middle"><?= $sesi->nama_sesi ?></td>
                                                                <!--
                                                                <td class="text-center align-middle"><?= $jadwal[0]->jam_ke ?></td>
                                                                -->
                                                                <td class="text-center align-middle"><?= $jadwal[0]->kode ?>
                                                                    <!--
                                                                    <br>
                                                                    <?= $badge_kelas ?>
                                                                    -->
                                                                </td>
                                                                <td class="align-middle crop-text-table">
                                                                    <?php foreach ($id_guru as $ig) {
                                                                        echo isset($gurus[$ig]) ? '<p class="p-0 m-0">' . $gurus[$ig] . '</p>' : '';
                                                                    } ?>
                                                                </td>
                                                            </tr>
                                                        <?php endif; endforeach; endforeach;
                                                $no++; endforeach;?>
                                        </table>
                                    <?php else: ?>
                                        <div class="ui-empty-state">
                                            <span class="ui-empty-icon"><i class="far fa-clipboard"></i></span>
                                            <div class="ui-empty-title">Tidak Ada Jadwal Penilaian Hari Ini</div>
                                            <p class="ui-empty-desc">Belum ada jadwal ujian aktif untuk hari ini.</p>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>

                        <div class="d-flex flex-column" style="gap: 1.25rem; min-width: 0;">
                            <div class="ed-surface-card" data-mini-calendar></div>

                            <div class="ed-surface-card">
                                <div class="ed-card-head mb-2">
                                    <div class="ed-card-title-wrap">
                                        <span class="ui-card-icon tone-success"><i class="fas fa-history"></i></span>
                                        <div>
                                            <h2 class="ed-card-title">Aktivitas Terbaru</h2>
                                            <p class="ed-card-sub">Log tindakan &amp; pembaruan</p>
                                        </div>
                                    </div>
                                </div>
                                <div id="log-list"></div>
                            </div>
                        </div>
                    </div>

                    <div class="ed-surface-card">
                        <div class="ed-card-head mb-2">
                            <div class="ed-card-title-wrap">
                                <span class="ui-card-icon tone-purple"><i class="fas fa-bullhorn"></i></span>
                                <div>
                                    <h2 class="ed-card-title">Info &amp; Pengumuman</h2>
                                </div>
                            </div>
                        </div>
                        <div class="konten-pengumuman">
                            <div id="pengumuman"></div>
                            <p id="loading-post" class="text-center d-none">
                                <br/><i class="fa fa-spin fa-circle-o-notch"></i> Loading....
                            </p>
                            <div id="loadmore-post"
                                 onclick="getPosts()"
                                 class="text-center mt-4 loadmore d-none">
                                <div class="btn btn-default">Muat Pengumuman lainnya ...</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>
</div>

<div class="modal fade" id="komentarModal" tabindex="-1" role="dialog" aria-labelledby="komentarLabel">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="komentarLabel">Tulis Komentar</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <img class="img-fluid img-circle img-sm" src="<?= base_url('assets/img/siswa.png') ?>" alt="Alt Text">
                <div class="img-push">
                    <?= form_open('create', array('id' => 'komentar')) ?>
                    <input type="hidden" id="id-post" name="id_post" value="">
                    <div class="input-group">
                        <input type="text" name="text" placeholder="Tulis komentar ..."
                               class="form-control form-control-sm" required>
                        <span class="input-group-append">
                                <button type="submit" class="btn btn-success btn-sm">Komentari</button>
                            </span>
                    </div>
                    <?= form_close() ?>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Batal</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="balasanModal" tabindex="-1" role="dialog" aria-labelledby="balasanLabel">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="balasanLabel">Tulis Balasan</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <img class="img-fluid img-circle img-sm" src="<?= base_url('assets/img/siswa.png') ?>" alt="Alt Text">
                <div class="img-push">
                    <?= form_open('create', array('id' => 'balasan')) ?>
                    <input type="hidden" id="id-comment" name="id_comment" value="">
                    <div class="input-group">
                        <input type="text" name="text" placeholder="Tulis balasan ...."
                               class="form-control form-control-sm" required>
                        <span class="input-group-append">
                                <button type="submit" class="btn btn-success btn-sm">Balas</button>
                            </span>
                    </div>
                    <?= form_close() ?>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Batal</button>
            </div>
        </div>
    </div>
</div>

<script src="<?= base_url() ?>/assets/app/js/jquery.rowspanizer.js"></script>
<script>
    let timerTokenView;
    let timerTokenRemaining, timerTokenOnGoing;
    var halaman = 0;
    var idGuru = "<?=$guru->id_guru?>";

    function createTime(d) {
        var date = new Date(d);

        var jam = date.getHours();
        var menit = date.getMinutes();
        var sJam;
        var sMenit;

        if (jam < 10) sJam = '0' + jam;
        else sJam = '' + jam;

        if (menit < 10) sMenit = '0' + menit;
        else sMenit = '' + menit;

        var hari = daysdifference(d);
        var time;

        if (hari === 0) {
            time = sJam + ':' + sMenit;
        } else if (hari === 1) {
            time = 'kemarin ' + sJam + ':' + sMenit;
        } else {
            time = jQuery.timeago(d) + ', ' + sJam + ':' + sMenit;
        }
        return time;
    }

    function daysdifference(last) {
        var startDay = new Date(last);
        var endDay = new Date();

        var millisBetween = startDay.getTime() - endDay.getTime();
        var days = millisBetween / (1000 * 3600 * 24);

        return Math.round(Math.abs(days));
    }

    function addComments(id, comments, append) {
        var comm = '';
        $.each(comments, function (i, v) {
            var dari, foto, avatar;
            if (v.dari == '0') {
                dari = 'Admin';
                avatar = v.foto != null ? '<img class="img-circle border" src="' + v.foto + '" alt="Img" width="40px" height="40px">' :
                    '<div class="btn-circle-sm btn-success media-left pt-1" style="width: 43px; height: 40px">A</div>'
            } else {
                if (v.dari_group == '2') {
                    dari = v.nama_guru;
                    foto = v.foto != null ? base_url + v.foto : base_url + 'assets/img/siswa.png';
                    avatar = '<img class="img-circle border" src="' + foto + '" alt="Img" width="40px" height="40px">';
                } else {
                    dari = v.nama_siswa;
                    foto = v.foto_siswa != null ? base_url + v.foto_siswa : base_url + 'assets/img/siswa.png';
                    avatar = '<img class="img-circle border" src="' + foto + '" alt="Img" width="40px" height="40px">';
                }
            }

            comm += '<div class="media mt-1" id="parent-reply' + v.id_comment + '">'
                + avatar +
                '    <div class="w-100 ml-2">' +
                '        <div class="media-body border pl-3 bg-light" style="border-radius: 20px">' +
                '            <span class="text-xs text-muted"><b>' + dari + '</b></span>' +
                '            <div class="comment-text pb-1">' + v.text + '</div>' +
                '        </div>' +
                '        <div class="ml-2">' +
                '            <span class="btn-sm mr-2 text-muted">' + createTime(v.tanggal) + '</span>' +
                '            <span id="trigger-reply' + v.id_comment + '" class="btn btn-sm mr-2 text-muted action-collapse" data-toggle="collapse" aria-expanded="true"' +
                '                              aria-controls="collapse-reply' + v.id_comment + '"' +
                '                              href="#collapse-reply' + v.id_comment + '"><b>' + v.jml + ' balasan</b></span>' +
                '            <span class="btn btn-sm mr-2 text-muted btn-toggle-reply"' +
                '                  data-id="' + v.id_comment + '" data-toggle="modal" data-target="#balasanModal">' +
                '                <i class="fas fa-reply"></i> <b>Balas</b></span>';
            if (v.dari_group === '2' && v.dari === idGuru) {
                comm += '            <span class="btn btn-sm text-muted" data-id="' + v.id_comment + '">' +
                    '                <i class="fa fa-trash mr-1"></i> Hapus' +
                    '            </span>';
            }
            comm += '        </div>' +
                '<div id="collapse-reply' + v.id_comment + '" class="p-2 collapse toggle-reply" data-id="' + v.id_comment + '" data-parent="#parent-reply' + v.id_comment + '">';
            if (v.jml != '0') {
                comm += '<div id="konten-reply' + v.id_comment + '"></div>' +
                    '<div id="loadmore-reply' + v.id_comment + '" onclick="getReplies(' + v.id_comment + ')" class="text-center mb-3 loadmore-reply">' +
                    '       <div class="btn btn-default">Muat balasan lainnya ...</div>' +
                    '</div>';
            }
            comm += '    <div id="loading-reply' + v.id_comment + '" class="text-center d-none">' +
                '        <div class="spinner-grow"></div>' +
                '    </div>' +
                '</div>' +
                '    </div>' +
                '</div>';
        });

        if (append) {
            $(`#konten${id}`).append(comm);
        } else {
            $(`#konten${id}`).prepend(comm);
        }

        $('.toggle-reply').on('shown.bs.collapse', function (e) {
            var konten = $(this);
            var id = konten.data('id');
            var list = $(this).find('.media').length;
            if (list === 0) $(`#loadmore-reply${id}`).click();
        });
    }

    function addReplies(id, replies, append) {
        console.log('replies', replies);
        var repl = '';
        $.each(replies, function (i, v) {
            var sudahAda = $(`.media${v.id_reply}`).length;
            if (!sudahAda) {
                var dari, foto, avatar;
                if (v.dari == '0') {
                    dari = 'Admin';
                    avatar = v.foto != null ? '<img class="img-circle border" src="' + v.foto + '" alt="Img" width="35px" height="35px">' :
                        '<div class="btn-circle-sm btn-success media-left pt-1 mr-2" style="width: 37px">A</div>';
                } else {
                    if (v.dari_group == '2') {
                        dari = v.nama_guru;
                        foto = v.foto != null ? base_url + v.foto : base_url + 'assets/img/siswa.png';
                        avatar = '<img class="img-circle border" src="' + foto + '" alt="Img" width="35px" height="35px">';
                    } else {
                        dari = v.nama_siswa;
                        foto = v.foto_siswa != null ? base_url + v.foto_siswa : base_url + 'assets/img/siswa.png';
                        avatar = '<img class="img-circle border" src="' + foto + '" alt="Img" width="35px" height="35px">';
                    }
                }

                repl +=
                    '<div class="media mt-1 media' + v.id_reply + '">'
                    + avatar +
                    '    <div class="w-100">' +
                    '        <div class="media-body border pl-3" style="border-radius: 17px; background-color: #dee2e6">' +
                    '            <span class="text-xs text-muted"><b>' + dari + '</b></span>' +
                    '            <div class="comment-text">' + v.text +
                    '            </div>' +
                    '        </div>' +
                    '        <div class="ml-2">' +
                    '            <small class="btn-sm mr-2 text-muted">' + createTime(v.tanggal) + '</small>';
                if (v.dari_group === '2' && v.dari === idGuru) {
                    repl += '            <span class="btn btn-sm text-muted" data-id="' + v.id_reply + '">' +
                        '                <i class="fa fa-trash mr-1"></i> Hapus' +
                        '            </span>';
                }
                repl += '        </div>' +
                    '    </div>' +
                    '</div>';
            }
        });

        if (append) {
            $(`#konten-reply${id}`).append(repl);
        } else {
            $(`#konten-reply${id}`).prepend(repl);
        }
        console.log('added', 'reply' + id);
    }

    function getComments(id) {
        $(`#loading${id}`).removeClass('d-none');
        $(`#loadmore${id}`).addClass('d-none');
        var $count = $(`#loadmore${id}`), page = $count.data('count');
        if (!page) page = 0;

        setTimeout(function () {
            $.ajax({
                url: base_url + "pengumuman/getcomment/" + id + "/" + page,
                type: "GET",
                success: function (response) {
                    //console.log('page', page);
                    console.log("result", response);
                    page += 1;
                    currentPage = page;
                    $count.data('count', page);

                    if (response.length === 5) {
                        $(`#loadmore${id}`).removeClass('d-none');
                    }
                    $(`#loading${id}`).addClass('d-none');
                    addComments(id, response, true)
                }, error: function (xhr, status, error) {
                    console.log("error", xhr.responseText);
                }
            });
        }, 500);
    }

    function getReplies(id) {
        $(`#loading-reply${id}`).removeClass('d-none');
        $(`#loadmore-reply${id}`).addClass('d-none');
        var $count = $(`#loadmore-reply${id}`), page = $count.data('count');
        if (!page) page = 0;

        setTimeout(function () {
            $.ajax({
                url: base_url + "pengumuman/getreplies/" + id + "/" + page,
                type: "GET",
                success: function (response) {
                    //console.log('page', page);
                    console.log("result", response);
                    page += 1;
                    currentPage = page;
                    $count.data('count', page);

                    //n >= start && n <= end
                    if (response.length === 5) {
                        $(`#loadmore-reply${id}`).removeClass('d-none');
                    }
                    $(`#loading-reply${id}`).addClass('d-none');
                    addReplies(id, response, true)
                }, error: function (xhr, status, error) {
                    console.log("error", xhr.responseText);
                }
            });
        }, 500);
    }

    function addPosts(response) {
        var card = '';

        if (response.length > 0) {
            $.each(response, function (i, v) {
                var dari, foto, avatar;
                if (v.dari == '0') {
                    dari = 'Admin';
                    avatar = v.foto != null ? '<img class="img-circle border" src="' + v.foto + '" alt="Img" width="50px" height="50px">' :
                        '<div class="btn-circle btn-success media-left pt-1">A</div>';
                } else {
                    if (v.dari_group == '2') {
                        dari = v.nama_guru;
                        foto = v.foto != null ? base_url + v.foto : base_url + 'assets/img/siswa.png';
                        avatar = '<img class="img-circle border" src="' + foto + '" alt="Img" width="50px" height="50px">';
                    } else {
                        dari = v.nama_siswa;
                        foto = v.foto_siswa != null ? base_url + v.foto_siswa : base_url + 'assets/img/siswa.png';
                        avatar = '<img class="img-circle border" src="' + foto + '" alt="Img" width="50px" height="50px">';
                    }
                }

                card += '<div class="card">' +
                    '    <div class="card-body" id="parent' + v.id_post + '">' +
                    '        <div class="media">' +
                    avatar +
                    '                <div class="media-body ml-3">' +
                    '                    <span class="font-weight-bold"><b>' + dari + '</b></span>' +
                    '                    <br/>' +
                    '                    <span class="text-gray">' + createTime(v.tanggal) + '</span>' +
                    '                </div>' +
                    '        </div>' +
                    '        <div class="mt-2">' + v.text + '</div>' +
                    '        <div class="text-muted">' +
                    '            <button type="button" class="btn btn-default btn-sm mr-2 btn-toggle"' +
                    '                    data-id="' + v.id_post + '" data-toggle="modal"' +
                    '                    data-target="#komentarModal"><i class="fas fa-reply mr-1"></i> Tulis komentar' +
                    '            </button>' +
                    '            <button type="button" id="trigger' + v.id_post + '" class="btn btn-default btn-sm mr-2 action-collapse"' +
                    '                    data-toggle="collapse" aria-expanded="true"' +
                    '                    aria-controls="collapse-' + v.id_post + '"' +
                    '                    href="#collapse-' + v.id_post + '">' +
                    '                <i class="fa fa-commenting-o mr-1"></i>' + v.jml + ' komentar' +
                    '            </button>';
                if (v.dari_group === '2' && v.dari === idGuru) {
                    card += '            <button type="button" class="btn btn-default btn-sm" data-id="' + v.id_post + '">' +
                        '                <i class="fa fa-trash mr-1"></i> Hapus' +
                        '            </button>';
                }
                card += '        </div>' +
                    '    </div>' +
                    '    <div id="collapse-' + v.id_post + '" class="p-2 collapse toggle-comment"' +
                    '         data-id="' + v.id_post + '" data-parent="#parent' + v.id_post + '">' +
                    '        <hr class="m-0">' +
                    '        <div id="konten' + v.id_post + '" class="p-4">' +
                    '        </div>' +
                    '        <div id="loading' + v.id_post + '" class="text-center d-none">' +
                    '            <div class="spinner-grow"></div>' +
                    '        </div>';
                if (v.jml == '0') {
                    card += '<div class="text-center">Tidak ada komentar</div>';
                } else {
                    card += '<div id="loadmore' + v.id_post + '"' +
                        '     onclick="getComments(' + v.id_post + ')"' +
                        '     class="text-center mt-4 loadmore">' +
                        '    <div class="btn btn-default">Muat komentar lainnya ...</div>' +
                        '</div>';
                }
                card += '</div>' +
                    '</div>';
            })
        } else {
            card = '<div class="card card-default">' +
                '<div class="card-body">' +
                ' <p>Tidak ada pengumuman</p>' +
                '</div></div>';
        }

        $('#pengumuman').html(card);

        $('.toggle-comment').on('shown.bs.collapse', function (e) {
            var konten = $(this);
            var id = konten.data('id');
            var list = $(this).find('.media').length;
            if (list === 0) $(`#loadmore${id}`).click();
        });

        $('#komentarModal').on('show.bs.modal', function (e) {
            var id = $(e.relatedTarget).data('id');
            $("#id-post").val(id);

            var isVisible = $(`#collapse-${id}`).hasClass('show');
            if (!isVisible) {
                $(`#trigger${id}`).click();
            }
        });

        $('#balasanModal').on('show.bs.modal', function (e) {
            var id = $(e.relatedTarget).data('id');
            $("#id-comment").val(id);

            var isVisible = $(`#collapse-reply${id}`).hasClass('show');
            if (!isVisible) {
                $(`#trigger-reply${id}`).click();
            }
        });

        $('#komentar').on('submit', function (e) {
            e.preventDefault();
            e.stopImmediatePropagation();

            console.log("data", $(this).serialize());
            var id = $(this).find('input[name=id_post]').val();

            $.ajax({
                url: base_url + "pengumuman/savekomentar",
                data: $(this).serialize(),
                method: 'POST',
                dataType: "JSON",
                success: function (response) {
                    console.log("result", response);
                    $('#komentarModal').modal('hide').data('bs.modal', null);
                    $('#komentarModal').on('hidden', function () {
                        $(this).data('modal', null);
                    });
                    addComments(id, response, false)
                    //window.location.href = base_url + 'pengumuman';
                },
                error: function (xhr, status, error) {
                    $('#komentarModal').modal('hide').data('bs.modal', null);
                    $('#komentarModal').on('hidden', function () {
                        $(this).data('modal', null);
                    });
                    showDangerToast('Error, komentar tidak terkirim');
                }
            });
        });

        $('#balasan').on('submit', function (e) {
            e.preventDefault();
            e.stopImmediatePropagation();

            console.log("data", $(this).serialize());
            var id = $(this).find('input[name=id_comment]').val();

            $.ajax({
                url: base_url + "pengumuman/savebalasan",
                data: $(this).serialize(),
                method: 'POST',
                dataType: "JSON",
                success: function (response) {
                    console.log("result", response);
                    $('#balasanModal').modal('hide').data('bs.modal', null);
                    $('#balasanModal').on('hidden', function () {
                        $(this).data('modal', null);
                    });
                    //window.location.href = base_url + 'pengumuman';
                    addReplies(id, response, false)
                },
                error: function (xhr, status, error) {
                    $('#balasanModal').modal('hide').data('bs.modal', null);
                    $('#balasanModal').on('hidden', function () {
                        $(this).data('modal', null);
                    });
                    showDangerToast('Error, balasan tidak terkirim');
                }
            });
        });

    }

    function getPosts() {
        $(`#loading-post`).removeClass('d-none');
        $(`#loadmore-post`).addClass('d-none');

        setTimeout(function () {
            $.ajax({
                url: base_url + "pengumuman/getpost/" + halaman,
                type: "GET",
                success: function (response) {
                    console.log("result", response);
                    halaman += 1;

                    if (response.length === 5) {
                        $(`#loadmore-post`).removeClass('d-none');
                    }
                    $(`#loading-post`).addClass('d-none');
                    addPosts(response)
                }, error: function (xhr, status, error) {
                    console.log("error", xhr.responseText);
                }
            });
        }, 500);
    }

    $(document).ready(function () {
        $("#tbl-penilaian").rowspanizer({
            columns: [0, 1, 2],
            vertical_align: "middle"
        });

        var colorBg = ['success', 'success', 'secondary', 'primary', 'warning', 'danger',
            'primary', "warning", "primary", "success", "primary", "success", "warning"
        ];

        function load_log() {
            $.ajax({
                url: base_url + "dashboard/getlogsiswa/10",
                method: "GET",
                success: function (data) {
                    //console.log(data);
                    var ul = '<ul class="products-list product-list-in-card pl-2 pr-2">';
                    $.each(data, function (key, value) {
                        var nama = value.id_group === '1' ? value.first_name : value.first_name + ' ' + value.last_name; //value.id_group === '1' ? value.name : (value.id_group === '2' ? value.nama_guru : value.nama);
                        var clr = colorBg[value.log_type];
                        var tgl = formatTanggal(value.log_time);//new Date('02/12/2018');
                        ul += '  <li class="item">' +
                            '    <div class="media" style="line-height: 1">' +
                            '      <button class="btn btn-circle-sm btn-' + clr + ' media-left">' +
                            nama.charAt(0).toUpperCase() +
                            '      </button>' +
                            '      <div class="media-body ml-2">' +
                            '        <span class="float-right text-xs text-muted">' + tgl + '</span>' +
                            '        <span>' + nama + '</span>' +
                            '        <br />' +
                            '        <span class="text-' + clr + ' text-sm">' + value.log_desc + '</span class="product-description">' +
                            '      </div>' +
                            '    </div>' +
                            '  </li>';

                    });
                    ul += '</ul>';
                    $('#log-list').html(ul);
                }
            });
        }

        load_log();

        getPosts();

        getToken(function (result) {
            getGlobalToken();
        });

        $('#refresh-token').click(function () {
            getToken(function (result) {
                getGlobalToken();
            });
        });
    });

    function getGlobalToken() {
        if (globalToken != null) {
            const viewToken = $('#token-view');
            if (viewToken.length) viewToken.text(globalToken.token);
            if (globalToken.auto == '1' && adaJadwalUjian != '0') {
                $('#refresh-token').removeClass('d-none')
            }
        }
    }
</script>
