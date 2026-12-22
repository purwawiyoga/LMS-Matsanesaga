<!-- Content Wrapper. Contains page content -->
<div class="content-wrapper">
    <section class="content p-0">
        <div class="ui-dash-wrap">
            <?php
            $hiddenInfoUrls = ['dataekstra', 'datajurusan', 'dataalumni', 'rapor', 'bukurapor', 'pengumuman'];
            $toneMap = [
                'bg-blue' => '', 'blue' => '',
                'bg-green' => 'tone-success', 'green' => 'tone-success', 'success' => 'tone-success',
                'bg-yellow' => 'tone-warning', 'yellow' => 'tone-warning', 'warning' => 'tone-warning',
                'bg-red' => 'tone-danger', 'red' => 'tone-danger', 'danger' => 'tone-danger',
                'bg-orange' => 'tone-accent', 'orange' => 'tone-accent',
                'bg-cyan' => 'tone-info', 'cyan' => 'tone-info', 'info' => 'tone-info', 'teal' => 'tone-info',
                'bg-purple' => 'tone-purple', 'purple' => 'tone-purple', 'indigo' => 'tone-purple'
            ];
            $gradeSet = [];
            foreach ($kelases as $kLabel) {
                $parts = preg_split('/\s+/', trim((string) $kLabel));
                $g = isset($parts[0]) && $parts[0] !== '' ? strtoupper($parts[0]) : 'Lain';
                $gradeSet[$g] = true;
            }
            $gradeKeys = array_keys($gradeSet);
            ?>

            <header class="ui-page-header">
                <div>
                    <div class="ui-page-eyebrow">
                        <span class="ui-dot"></span>
                        <span><?= buat_tanggal(date('D, d M Y')) ?></span>
                    </div>
                    <h1 class="ui-page-title">Dashboard Administrator</h1>
                    <p class="ui-page-sub">Ringkasan akademik, jadwal harian, dan kontrol pelaksanaan ujian CBT.</p>
                </div>
                <div class="ui-quick-actions">
                    <a href="<?= base_url('cbtbanksoal') ?>" class="ui-quick-btn">
                        <i class="far fa-folder-open"></i><span>Bank Soal</span>
                    </a>
                    <a href="<?= base_url('cbtjadwal') ?>" class="ui-quick-btn">
                        <i class="far fa-calendar-alt"></i><span>Jadwal Ujian</span>
                    </a>
                    <a href="<?= base_url('cbtstatus') ?>" class="ui-quick-btn is-primary">
                        <i class="fas fa-signal"></i><span>Status Siswa</span>
                    </a>
                </div>
            </header>

            <div class="ui-kpi-bento">
                <?php foreach ($info_box as $info) :
                    $infoUrlKey = strtolower(trim((string) ($info->url ?? ''), '/'));
                    if (in_array($infoUrlKey, $hiddenInfoUrls, true)) {
                        continue;
                    }
                    $tone = $toneMap[$info->box ?? ''] ?? '';
                    ?>
                    <a href="<?= base_url() . $info->url ?>" class="ui-kpi-card <?= $tone ?>">
                        <div class="ui-kpi-top">
                            <span class="ui-kpi-label"><?= $info->title; ?></span>
                            <span class="ui-kpi-icon">
                                <i class="fa fa-<?= $info->icon ?>"></i>
                            </span>
                        </div>
                        <div class="ui-kpi-value"><?= $info->total; ?></div>
                        <span class="ui-kpi-link">Lihat detail <i class="fas fa-arrow-right"></i></span>
                    </a>
                <?php endforeach; ?>
            </div>

            <div class="row">
                <div class="col-lg-5 col-xl-4">
                    <div class="card">
                        <div class="card-header d-flex align-items-center justify-content-between">
                            <div class="card-title mb-0 d-flex align-items-center" style="gap: 0.6rem;">
                                <span class="ui-card-icon"><i class="far fa-clock"></i></span>
                                <span>Jadwal Hari Ini</span>
                            </div>
                            <a href="<?= base_url('kelasjadwal') ?>" class="btn btn-sm btn-outline-secondary" title="Lihat semua jadwal">
                                <i class="fas fa-external-link-alt"></i>
                            </a>
                        </div>
                        <div class="card-body p-0">
                            <?php if (count($kelases) > 0): ?>
                                <div class="ui-class-switcher">
                                    <?php if (count($gradeKeys) > 1): ?>
                                        <div class="ui-grade-pills" role="group" aria-label="Filter Tingkat">
                                            <button type="button" class="ui-grade-pill is-active js-grade-pill" data-grade="all">Semua</button>
                                            <?php foreach ($gradeKeys as $gk): ?>
                                                <button type="button" class="ui-grade-pill js-grade-pill" data-grade="<?= html_escape($gk) ?>">Tingkat <?= html_escape($gk) ?></button>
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
                                                <div class="table-responsive">
                                                    <table class="w-100 table mb-0">
                                                        <tbody>
                                                        <?php
                                                        $jamMulai = new DateTime($kbms[$ky]->kbm_jam_mulai);
                                                        $jamSampai = new DateTime($kbms[$ky]->kbm_jam_mulai);
                                                        for ($i = 0; $i < $kbms[$ky]->kbm_jml_mapel_hari; $i++) :
                                                            $jamke = $i + 1;
                                                            if (in_array($jamke, $arrIst)) :
                                                                $jamSampai->add(new DateInterval('PT' . $arrDur[$jamke] . 'M'));
                                                                $tr = $jamMulai->format('H:i') . ' - ' . $jamSampai->format('H:i');
                                                                ?>
                                                                <tr class="jam" data-jamke="<?= $jamke ?>" data-time-range="<?= $tr ?>">
                                                                    <td class="align-middle ui-mono text-muted" width="130" style="font-size: 0.8rem;"><?= $tr ?></td>
                                                                    <td class="align-middle js-live-slot-target">
                                                                        <span class="badge" style="background: var(--ui-accent-soft); color: var(--ui-accent); font-weight: 700;">ISTIRAHAT</span>
                                                                    </td>
                                                                </tr>
                                                                <?php
                                                                $jamMulai->add(new DateInterval('PT' . $arrDur[$jamke] . 'M'));
                                                            else :
                                                                $jamSampai->add(new DateInterval('PT' . $kbms[$ky]->kbm_jam_pel . 'M'));
                                                                $tr = $jamMulai->format('H:i') . ' - ' . $jamSampai->format('H:i');
                                                                ?>
                                                                <tr class="jam" data-jamke="<?= $jamke ?>" data-time-range="<?= $tr ?>">
                                                                    <td class="align-middle ui-mono text-muted" width="130" style="font-size: 0.8rem;"><?= $tr ?></td>
                                                                    <td class="align-middle font-weight-bold js-live-slot-target">
                                                                        <?= isset($jadwals[$ky][$jamke]) && $jadwals[$ky][$jamke]->kode != null ? $jadwals[$ky][$jamke]->kode : '--' ?>
                                                                    </td>
                                                                </tr>
                                                                <?php
                                                                $jamMulai->add(new DateInterval('PT' . $kbms[$ky]->kbm_jam_pel . 'M'));
                                                            endif;
                                                        endfor; ?>
                                                        </tbody>
                                                    </table>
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
                    </div>

                    <div class="card">
                        <div class="card-header d-flex align-items-center justify-content-between">
                            <div class="card-title mb-0 d-flex align-items-center" style="gap: 0.6rem;">
                                <span class="ui-card-icon tone-success"><i class="fas fa-history"></i></span>
                                <span>Aktivitas Terbaru</span>
                            </div>
                            <button type="button" onclick="hapusLogAktivitas()" class="btn btn-sm btn-outline-danger" title="Bersihkan log aktivitas">
                                <i class="far fa-trash-alt"></i>
                            </button>
                        </div>
                        <div class="card-body">
                            <div id="log-list"></div>
                        </div>
                    </div>
                </div>

                <div class="col-lg-7 col-xl-8">
                    <div class="card">
                        <div class="card-header d-flex flex-wrap align-items-center justify-content-between" style="gap: 0.5rem;">
                            <div class="card-title mb-0 d-flex align-items-center" style="gap: 0.6rem;">
                                <span class="ui-card-icon tone-accent"><i class="fas fa-graduation-cap"></i></span>
                                <span>Hub Penilaian &amp; CBT</span>
                            </div>
                            <a href="<?= base_url('cbttoken') ?>" class="btn btn-sm btn-outline-secondary">
                                <i class="fas fa-key"></i><span class="ml-1">Kelola Token</span>
                            </a>
                        </div>
                        <div class="card-body">
                            <div class="ui-cbt-hub-grid mb-4">
                                <div class="ui-token-card">
                                    <div class="ui-token-label">
                                        <span><i class="fas fa-key mr-1"></i>Token Aktif</span>
                                        <small class="d-none ui-mono" id="interval">-- : -- : --</small>
                                    </div>
                                    <div class="ui-token-code" id="token-view"><?= $token->token != null ? $token->token : '------' ?></div>
                                    <div class="ui-token-actions">
                                        <button type="button" class="ui-token-copy js-copy-token">
                                            <i class="far fa-copy"></i><span>Salin</span>
                                        </button>
                                        <a href="<?= base_url('cbttoken') ?>" class="ui-token-copy">
                                            <i class="fas fa-sliders-h"></i><span>Atur</span>
                                        </a>
                                    </div>
                                </div>

                                <div class="ui-cbt-metrics">
                                    <?php
                                    $metricIcons = ['fa-door-open', 'fa-clock', 'fa-folder-open', 'fa-calendar-check'];
                                    foreach ($ujian_box as $idx => $info) :
                                        $mIcon = $metricIcons[$idx % count($metricIcons)];
                                        ?>
                                        <a href="<?= base_url() . $info->url ?>" class="ui-cbt-metric-tile">
                                            <span class="ui-cbt-metric-icon"><i class="fas <?= $mIcon ?>"></i></span>
                                            <div>
                                                <div class="ui-cbt-metric-label"><?= $info->title; ?></div>
                                                <div class="ui-cbt-metric-value"><?= $info->total; ?></div>
                                            </div>
                                        </a>
                                    <?php endforeach; ?>
                                </div>
                            </div>

                            <div class="d-flex align-items-center justify-content-between mb-2">
                                <h6 class="font-weight-bold mb-0" style="font-size: 0.84rem; letter-spacing: 0.03em; text-transform: uppercase; color: var(--ui-text-muted);">
                                    Penilaian Hari Ini
                                </h6>
                                <a href="<?= base_url('cbtjadwal') ?>" class="small font-weight-bold" style="color: var(--ui-primary);">
                                    Lihat Jadwal <i class="fas fa-arrow-right ml-1"></i>
                                </a>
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
                                                                    $nama_kls = isset($kelases[$bank_kelas['kelas_id']]) ? $kelases[$bank_kelas['kelas_id']] : '- -';
                                                                    $badge_kelas .= ' <span class="badge badge-info">' . $nama_kls . ' ' . $cnt . ' siswa</span>';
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
