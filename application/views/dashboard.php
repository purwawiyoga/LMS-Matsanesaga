<!-- Content Wrapper. Contains page content -->
<div class="content-wrapper">
    <section class="content p-0">
        <div class="ui-dash-wrap">
            <?php
            $hiddenInfoUrls = ['dataekstra', 'datajurusan', 'dataalumni', 'rapor', 'bukurapor', 'pengumuman'];
            $glassTones = ['p-sky', 'p-orange', 'p-mint', 'p-violet', 'p-pink'];
            $tlTones = ['tl-blue', 'tl-orange', 'tl-emerald', 'tl-violet', 'tl-sky'];

            $visibleInfo = [];
            $chartLabels = [];
            $chartValues = [];
            foreach ($info_box as $info) {
                $infoUrlKey = strtolower(trim((string) ($info->url ?? ''), '/'));
                if (in_array($infoUrlKey, $hiddenInfoUrls, true)) {
                    continue;
                }
                $visibleInfo[] = $info;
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
            $adminDisplayName = isset($profile->nama_lengkap) && $profile->nama_lengkap ? $profile->nama_lengkap : 'Administrator';
            ?>

            <div class="ed-bento-shell">
                <!-- Left Column: Iconic Deep Royal Spotlight Panel -->
                <aside class="ed-royal-panel" aria-label="Ringkasan Utama">
                    <div class="ed-royal-inner">
                        <div class="ed-royal-kicker">
                            <span class="ed-live-dot"></span>
                            <span><?= buat_tanggal(date('D, d M Y')) ?></span>
                        </div>
                        <h1 class="ed-royal-title">Halo, <?= html_escape($adminDisplayName) ?></h1>
                        <p class="ed-royal-sub">Ringkasan cepat akademik, peserta didik, dan kontrol pelaksanaan ujian CBT.</p>

                        <div class="ed-royal-stat-grid">
                            <?php foreach ($visibleInfo as $vIdx => $info) :
                                $gTone = $glassTones[$vIdx % count($glassTones)];
                                ?>
                                <a href="<?= base_url() . $info->url ?>" class="ed-glass-stat" <?= (count($visibleInfo) % 2 === 1 && $vIdx === count($visibleInfo) - 1) ? 'style="grid-column: span 2;"' : '' ?>>
                                    <span class="ed-glass-icon <?= $gTone ?>">
                                        <i class="fa fa-<?= $info->icon ?>"></i>
                                    </span>
                                    <div>
                                        <div class="ed-glass-val"><?= $info->total; ?></div>
                                        <div class="ed-glass-lbl"><?= $info->title; ?></div>
                                    </div>
                                </a>
                            <?php endforeach; ?>
                        </div>

                        <div class="ed-royal-divider"></div>
                        <div class="ed-royal-actions-title">Aksi Cepat</div>
                        <div class="ed-royal-actions">
                            <a href="<?= base_url('cbtstatus') ?>" class="ed-royal-action-btn is-accent">
                                <span><i class="fas fa-signal mr-2"></i>Status Ujian Siswa</span>
                                <i class="fas fa-arrow-right"></i>
                            </a>
                            <a href="<?= base_url('cbtbanksoal') ?>" class="ed-royal-action-btn">
                                <span><i class="far fa-folder-open mr-2"></i>Kelola Bank Soal</span>
                                <i class="fas fa-arrow-right"></i>
                            </a>
                            <a href="<?= base_url('cbtjadwal') ?>" class="ed-royal-action-btn">
                                <span><i class="far fa-calendar-alt mr-2"></i>Jadwal Ujian</span>
                                <i class="fas fa-arrow-right"></i>
                            </a>
                        </div>
                    </div>
                </aside>

                <!-- Right Column: Airy Bento Workspace -->
                <div class="ed-main-col">
                    <!-- Top Row: Analytics Chart + Warm Peach CBT Token Spotlight -->
                    <div class="ed-top-row">
                        <div class="ed-surface-card">
                            <div class="ed-card-head">
                                <div class="ed-card-title-wrap">
                                    <span class="ui-card-icon"><i class="fas fa-chart-bar"></i></span>
                                    <div>
                                        <h2 class="ed-card-title">Statistik Akademik &amp; CBT</h2>
                                        <p class="ed-card-sub">Perbandingan ringkas data master dan kesiapan ujian</p>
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
                                <div>
                                    <span class="ed-token-badge">
                                        <i class="fas fa-key"></i> Token Ujian Aktif
                                    </span>
                                    <div class="small mt-1 d-none ui-mono font-weight-bold" id="interval" style="color: #9a3412;">-- : -- : --</div>
                                </div>
                                <div class="ed-ring" title="Kesiapan modul CBT: <?= $cbtReadyCount ?>/<?= $cbtTotalCount ?>">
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
                                    <a href="<?= base_url('cbttoken') ?>" class="ui-token-copy">
                                        <i class="fas fa-sliders-h"></i><span>Atur</span>
                                    </a>
                                </div>
                            </div>

                            <div class="ed-mini-cbt-grid">
                                <?php foreach ($ujian_box as $info) : ?>
                                    <a href="<?= base_url() . $info->url ?>" class="ed-mini-cbt-pill">
                                        <span class="ed-mini-cbt-lbl"><?= $info->title; ?></span>
                                        <span class="ed-mini-cbt-num"><?= $info->total; ?></span>
                                    </a>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>

                    <!-- Bottom Row: Visual Timeline & Penilaian | Mini Calendar & Activity -->
                    <div class="ed-bottom-row">
                        <div class="d-flex flex-column" style="gap: 1.25rem; min-width: 0;">
                            <!-- Visual Color-Coded Timeline Schedule -->
                            <div class="ed-surface-card p-0 overflow-hidden">
                                <div class="ed-card-head px-4 pt-3 pb-2 mb-0">
                                    <div class="ed-card-title-wrap">
                                        <span class="ui-card-icon tone-info"><i class="far fa-clock"></i></span>
                                        <div>
                                            <h2 class="ed-card-title">Jadwal Hari Ini</h2>
                                            <p class="ed-card-sub">Pilih tingkat atau kelas untuk melihat sesi pelajaran</p>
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

                            <!-- Penilaian Hari Ini -->
                            <div class="ed-surface-card">
                                <div class="ed-card-head">
                                    <div class="ed-card-title-wrap">
                                        <span class="ui-card-icon tone-accent"><i class="fas fa-graduation-cap"></i></span>
                                        <div>
                                            <h2 class="ed-card-title">Penilaian Hari Ini</h2>
                                            <p class="ed-card-sub">Daftar ruang, sesi, dan pengawas aktif</p>
                                        </div>
                                    </div>
                                    <a href="<?= base_url('cbtjadwal') ?>" class="btn btn-sm btn-outline-secondary">Lihat Jadwal</a>
                                </div>

                                <div class="table-responsive">
                                    <?php
                                    $no = 1;
                                    $jadwal_ujian = $jadwals_ujian[date('Y-m-d')] ?? [];
                                    if (count($jadwal_ujian) > 0) : ?>
                                        <table id="tbl-penilaian" class="table table-hover mb-0">
                                            <thead>
                                            <tr>
                                                <th class="text-center">No</th>
                                                <th class="text-center">Ruang</th>
                                                <th class="text-center">Sesi</th>
                                                <th class="text-center">Mata Pelajaran</th>
                                                <th>Pengawas</th>
                                            </tr>
                                            </thead>
                                            <tbody>
                                            <?php
                                            foreach ($ruangs as $ruang => $sesis) :
                                                foreach ($sesis as $sesi) :
                                                    foreach ($jadwal_ujian as $jadwal) :
                                                        $id_guru = isset($pengawas[$jadwal[0]->id_jadwal])
                                                        && isset($pengawas[$jadwal[0]->id_jadwal][$ruang]) &&
                                                        isset($pengawas[$jadwal[0]->id_jadwal][$ruang][$sesi->sesi_id])
                                                            ? explode(',', $pengawas[$jadwal[0]->id_jadwal][$ruang][$sesi->sesi_id]->id_guru ?? '')
                                                            : [];

                                                        $total_peserta = 0;
                                                        foreach ($jadwal as $jdw) {
                                                            $bank_kelass = $jdw->bank_kelas;
                                                            foreach ($bank_kelass as $bank_kelas) {
                                                                foreach ($jdw->peserta as $peserta) {
                                                                    $cnt = isset($peserta[$ruang]) && isset($peserta[$ruang][$sesi->sesi_id]) ?
                                                                        count($peserta[$ruang][$sesi->sesi_id]) : 0;
                                                                    if ($bank_kelas['kelas_id'] != null && $cnt > 0) {
                                                                        $total_peserta += $cnt;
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
                                                                <td class="text-center align-middle font-weight-bold"><?= $jadwal[0]->kode ?></td>
                                                                <td class="align-middle crop-text-table">
                                                                    <?php foreach ($id_guru as $ig) {
                                                                        echo isset($gurus[$ig]) ? '<p class="p-0 m-0">' . $gurus[$ig] . '</p>' : '';
                                                                    } ?>
                                                                </td>
                                                            </tr>
                                                        <?php endif; endforeach; endforeach;
                                                $no++; endforeach; ?>
                                            </tbody>
                                        </table>
                                    <?php else: ?>
                                        <div class="ui-empty-state">
                                            <span class="ui-empty-icon"><i class="far fa-clipboard"></i></span>
                                            <div class="ui-empty-title">Tidak Ada Jadwal Penilaian Hari Ini</div>
                                            <p class="ui-empty-desc mb-3">Jadwal ujian aktif untuk tanggal hari ini belum tersedia atau disinkronkan.</p>
                                            <a href="<?= base_url('cbtjadwal') ?>" class="btn btn-sm btn-primary">
                                                <i class="far fa-calendar-alt"></i><span>Buka Jadwal Ujian</span>
                                            </a>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>

                        <div class="d-flex flex-column" style="gap: 1.25rem; min-width: 0;">
                            <!-- Interactive Mini Calendar Widget -->
                            <div class="ed-surface-card" data-mini-calendar></div>

                            <!-- Recent Activity Feed -->
                            <div class="ed-surface-card">
                                <div class="ed-card-head mb-2">
                                    <div class="ed-card-title-wrap">
                                        <span class="ui-card-icon tone-success"><i class="fas fa-history"></i></span>
                                        <div>
                                            <h2 class="ed-card-title">Aktivitas Terbaru</h2>
                                            <p class="ed-card-sub">Log sistem &amp; tindakan terbaru</p>
                                        </div>
                                    </div>
                                    <button type="button" onclick="hapusLogAktivitas()" class="btn btn-sm btn-outline-danger" title="Bersihkan log aktivitas">
                                        <i class="far fa-trash-alt"></i>
                                    </button>
                                </div>
                                <div id="log-list"></div>
                            </div>
                        </div>
                    </div>

                    <div class="card card-light mb-3 d-none">
                        <div class="card-header"><b>INFO/PENGUMUMAN</b></div>
                        <div class="card-body">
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

<script>
    adaJadwalUjian = '<?=count($ada_ujian)?>';
    localStorage.setItem('ada_jadwal_ujian', adaJadwalUjian);
</script>
<script src="<?= base_url() ?>/assets/app/js/jquery.rowspanizer.js"></script>
<script src="<?= base_url() ?>/assets/app/js/dashboard.js"></script>
