<?php

if (isset($jadwal_ujian)) {
    $ist = json_decode(json_encode($jadwal_ujian->istirahat));
    $jmlIst = json_decode(json_encode(unserialize($ist ?? '')));
    $jmlMapelPerHari = $jadwal_ujian->jml_mapel_hari;
} else {
    $jmlMapelPerHari = 0;
}
?>

<div class="content-wrapper bg-white pt-4">
    <section class="content-header">
        <div class="container-fluid">
            <div class="row mb-2">
                <div class="col-sm-6">
                    <h1><?= $judul ?></h1>
                </div>
            </div>
        </div>
    </section>

    <section class="content">
        <div class="container-fluid">
            <div class="card card-default my-shadow mb-4">
                <div class="card-header">
                    <h6 class="card-title">Jadwal Ujian/Ulangan</h6>
                    <div class="card-tools">
                        <a href="<?= base_url('cbtjadwal?mode=' . $mode) ?>" type="button" onclick=""
                           class="btn btn-sm btn-default">
                            <i class="fa fa-sync"></i> <span class="d-none d-sm-inline-block ml-1">Reload</span>
                        </a>
                        <a href="<?= base_url('cbtjadwal/add/0') ?>" type="button"
                           class="btn btn-primary btn-sm ml-1">
                            <i class="fas fa-plus-circle"></i> Tambah Jadwal
                        </a>
                        <div class="btn-group">
                            <?php $activeList = $mode == '1' ? ' active' : ''; ?>
                            <?php $activeGrid = $mode == '2' ? ' active' : ''; ?>
                            <a href="<?= base_url('cbtjadwal?mode=1') ?>" type="button"
                               class="btn btn-sm btn-outline-primary<?= $activeList ?>"><i class="fa fa-list"></i></a>
                            <a href="<?= base_url('cbtjadwal?mode=2') ?>" type="button"
                               class="btn btn-sm btn-outline-primary<?= $activeGrid ?>"><i
                                        class="fa fa-th-large"></i></a>
                        </div>
                    </div>
                </div>
                <div class="card-body">
                    <div class="ui-legend-strip mb-3">
                        <span class="ui-legend-label">Status:</span>
                        <span class="ui-legend-pill"><span class="ui-legend-dot is-muted"></span> Tidak aktif</span>
                        <span class="ui-legend-pill"><span class="ui-legend-dot is-warning"></span> Tidak digunakan</span>
                        <span class="ui-legend-pill"><span class="ui-legend-dot is-danger"></span> Belum dimulai</span>
                        <span class="ui-legend-pill"><span class="ui-legend-dot is-indigo"></span> Sedang dilaksanakan</span>
                        <span class="ui-legend-pill"><span class="ui-legend-dot is-fuchsia"></span> Selesai (belum rekap)</span>
                        <span class="ui-legend-pill"><span class="ui-legend-dot is-success"></span> Selesai (sudah rekap)</span>
                    </div>
                    <div class="d-flex flex-wrap align-items-center justify-content-between" style="gap: 0.65rem;">
                        <div class="d-flex flex-wrap align-items-center" id="jadwal-status-chips" style="gap: 0.4rem;">
                            <button type="button" class="ui-chip is-active" data-jadwal-filter="all">Semua</button>
                            <button type="button" class="ui-chip" data-jadwal-filter="active">Berlangsung</button>
                            <button type="button" class="ui-chip" data-jadwal-filter="upcoming">Belum Mulai</button>
                            <button type="button" class="ui-chip" data-jadwal-filter="done">Selesai</button>
                            <button type="button" class="ui-chip" data-jadwal-filter="inactive">Non Aktif</button>
                        </div>
                        <div class="ui-search-wrap">
                            <i class="fas fa-search ui-search-icon"></i>
                            <input type="search" id="jadwal-quick-search" class="form-control form-control-sm" placeholder="Cari mapel / kode / kelas...">
                        </div>
                    </div>
                </div>
            </div>

            <div class="ui-sub-toolbar" id="row-filter">
                <div class="ui-sub-toolbar-group" style="flex: 1 1 320px;">
                    <span class="font-weight-bold small text-muted mr-1">Filter:</span>
                    <div style="min-width: 155px;">
                        <?php echo form_dropdown(
                            'f',
                            $filters,
                            $id_filter,
                            'id="filter" class="form-control select2"'
                        ); ?>
                    </div>
                    <div id="select-guru" class="d-none" style="min-width: 185px;">
                        <?php echo form_dropdown(
                            'guru',
                            $gurus,
                            $id_guru,
                            'id="guru" class="sel form-control select2"'
                        ); ?>
                    </div>
                    <div id="select-mapel" class="d-none" style="min-width: 185px;">
                        <?php echo form_dropdown(
                            'mapel',
                            $mapels,
                            $id_mapel,
                            'id="mapel" class="sel form-control select2"'
                        ); ?>
                    </div>
                    <div id="select-level" class="d-none" style="min-width: 135px;">
                        <?php echo form_dropdown(
                            'level',
                            $levels,
                            $id_level,
                            'id="level" class="sel form-control select2"'
                        ); ?>
                    </div>
                </div>
                <div class="ui-sub-toolbar-group">
                    <?= form_open('', array('id' => 'hapus_semua', 'class' => 'd-flex align-items-center', 'style' => 'gap: 0.6rem;')) ?>
                        <button id="submit-hapus" type="submit" class="btn btn-danger btn-sm" disabled>
                            <i class="far fa-trash-alt"></i> Hapus Terpilih
                        </button>
                        <label class="d-inline-flex align-items-center mb-0 small font-weight-bold text-muted" style="gap: 0.35rem; cursor: pointer;">
                            <input style="width: 18px; height: 18px" class="check-all" id="check-all" type="checkbox">
                            <span>Semua</span>
                        </label>
                    <?= form_close() ?>
                </div>
            </div>

            <?php
            if (!isset($jadwals)) : ?>
                <div class="alert alert-default-warning align-content-center pb-0 m-2" role="alert">
                    <ul>
                        <li>
                            Silakan pilih <b>Filter</b> untuk menampilkan JADWAL
                        </li>
                        <li>
                            Memilih filter <b>SEMUA</b> mungkin akan memakan waktu <span class="text-danger text-bold">lebih lama</span>.
                        </li>
                    </ul>
                </div>
            <?php else:
            if (count($jadwals) === 0) : ?>
                <?php if (!isset($tp_active) || !isset($smt_active)) : ?>
                    <div class="alert alert-default-warning align-content-center m-2" role="alert">
                        Tahun Pelajaran atau Semester belum di set
                    </div>
                <?php else: ?>
                    <div class="alert alert-default-warning align-content-center m-2" role="alert">
                        Belum ada jadwal penilaian untuk Tahun Pelajaran <b><?= $tp_active->tahun ?></b>
                        Semester: <b><?= $smt_active->smt ?></b>
                    </div>
                <?php endif; ?>
            <?php else:
            ?>
            <div id="konten-jadwal">
                <?php
                if ($mode == '1') :
                    foreach ($jadwals as $title => $arrjadwal) :
                        ?>
                        <div class="card card-default my-shadow mb-4">
                            <div class="card-header">
                                <h3 class="card-title"><?= $title ?></h3>
                                <div class="card-tools">
                                    <button type="button" class="btn btn-tool" data-card-widget="collapse"
                                            title="Collapse">
                                        <i class="fas fa-minus"></i>
                                    </button>
                                </div>
                            </div>
                            <?php foreach ($arrjadwal as $lvl => $sjadwal) : ?>
                                <div class="card-body" style="display: block;">
                                    <h6 class="text-bold mb-2">Kelas: <?= $lvl ?></h6>
                                    <div class="table-responsive ui-table-scroll">
                                    <table class="table table-bordered table-hover w-100">
                                        <thead>
                                        <tr>
                                            <th class="text-center align-middle pt-3 pb-3" style="width: 40px">No.</th>
                                            <th class="d-none">Hari/Tanggal</th>
                                            <th class="align-middle">Bank Soal</th>
                                            <th class="align-middle">Mapel</th>
                                            <th class="align-middle">Kelas</th>
                                            <th class="text-center align-middle">Status</th>
                                            <th colspan="2" class="text-center align-middle"><span>Aksi</span></th>
                                        </tr>
                                        </thead>
                                        <tbody>
                                        <?php
                                        $nomer = 1;
                                        $currTgl = '';
                                        foreach ($sjadwal as $jadwal) :?>
                                            <?php
                                            $jk = json_decode(json_encode($jadwal->bank_kelas));
                                            $jumlahKelas = json_decode(json_encode(unserialize($jk ?? '')));

                                            $kelasbank = '';
                                            $no = 1;
                                            foreach ($jumlahKelas as $j) {
                                                foreach ($kelas as $k) {
                                                    if ($j->kelas_id === $k->id_kelas) {
                                                        $kelasbank .= ' <span class="badge badge-btn badge-info">' . $k->nama_kelas . '</span> ';
                                                        $no++;
                                                    }
                                                }
                                            }
                                            $startDay = strtotime($jadwal->tgl_mulai);
                                            $endDay = strtotime($jadwal->tgl_selesai);
                                            $today = strtotime(date('Y-m-d'));

                                            $hariMulai = new DateTime($jadwal->tgl_mulai);
                                            $hariSampai = new DateTime($jadwal->tgl_selesai);

                                            $enableEdit = true;
                                            $sedangdikerjakan = 0;
                                            $terpakai = true;
                                            $bgRandom = 'text-maroon';
                                            $jadwalPhase = 'upcoming';
                                            if ($jadwal->status == '0') {
                                                $bgRandom = 'text-gray';
                                                $jadwalPhase = 'inactive';
                                            } else {
                                                if ($today < $startDay) {
                                                    //belum dimulai
                                                    $bgRandom = 'text-maroon';
                                                    $jadwalPhase = 'upcoming';
                                                } elseif ($today > $endDay) {
                                                    //selesai
                                                    $terpakai = isset($total_siswa[$jadwal->id_jadwal]);
                                                    $bgRandom = $terpakai ? 'text-fuchsia' : 'text-yellow';
                                                    if ($jadwal->rekap == '1') {
                                                        $bgRandom = $terpakai ? 'text-success' : 'text-yellow';
                                                    }
                                                    $jadwalPhase = 'done';
                                                } else {
                                                    //sedang dilaksanakan
                                                    $terpakai = isset($total_siswa[$jadwal->id_jadwal]);
                                                    $bgRandom = $terpakai ? 'text-indigo' : 'text-yellow';
                                                    $sedangdikerjakan = $terpakai ? 1 : 0;
                                                    $jadwalPhase = 'active';
                                                }
                                            }

                                            $total_seharusnya = ($jadwal->tampil_pg + $jadwal->tampil_kompleks + $jadwal->tampil_jodohkan + $jadwal->tampil_isian + $jadwal->tampil_esai);
                                            $total_soal = $jadwal->total_soal == 0 ? 'Soal belum dibuat' :
                                                ($jadwal->total_soal < $total_seharusnya ? 'Soal belum selesai' :
                                                    'Jml. Soal: <b>' . $total_seharusnya . '</b>');
                                            $rowSearch = strtolower($jadwal->bank_kode . ' ' . $jadwal->nama_mapel . ' ' . strip_tags($kelasbank) . ' ' . $jadwal->kode_jenis);
                                            ?>
                                            <tr class="js-jadwal-item" data-jadwal-status="<?= $jadwalPhase ?>" data-search="<?= html_escape($rowSearch) ?>">
                                            <?php
                                            if ($currTgl != $jadwal->tgl_mulai) :
                                                $currTgl = $jadwal->tgl_mulai; ?>
                                                <td colspan="7"
                                                    class="align-middle pl-3 text-bold" style="background: var(--ui-surface-subtle);"><?= singkat_tanggal(date('D, d M Y', strtotime($jadwal->tgl_mulai))) ?></td>
                                                </tr>
                                                <tr class="js-jadwal-item" data-jadwal-status="<?= $jadwalPhase ?>" data-search="<?= html_escape($rowSearch) ?>">
                                            <?php endif; ?>
                                            <td class="text-center align-middle p-0"><?= $nomer ?></td>
                                            <td class="align-middle d-none"><?= singkat_tanggal(date('D, d M Y', strtotime($jadwal->tgl_mulai))) ?></td>
                                            <td class="align-middle"><i
                                                        class="fas fa-square mr-1 text-lg <?= $bgRandom ?>"></i><?= $jadwal->bank_kode ?>
                                            </td>
                                            <td class="align-middle"><?= $jadwal->nama_mapel ?></td>
                                            <td class="align-middle"><?= $kelasbank ?></td>
                                            <td class="text-center align-middle p-0"><?= ($jadwal->status === '0') ? '<span class="badge badge-btn badge-secondary">Non Aktif</span>' : '<span class="badge badge-btn badge-success">Aktif</span>' ?></td>
                                            <td class="text-center align-middle">
                                                <a type="button" class="btn btn-primary btn-sm ml-1 text-white"
                                                   data-toggle="modal" data-target="#detailModal"
                                                   data-jenis="<?= $jadwal->kode_jenis ?>"
                                                   data-kode="<?= $jadwal->bank_kode ?>"
                                                   data-mulai="<?= singkat_tanggal(date('D, d M Y', strtotime($jadwal->tgl_mulai))) ?>"
                                                   data-sampai="<?= singkat_tanggal(date('D, d M Y', strtotime($jadwal->tgl_selesai))) ?>"
                                                   data-durasi="<?= $jadwal->durasi_ujian ?>"
                                                   data-acaksoal="<?= $jadwal->acak_soal == '1' ? 'Ya' : 'Tidak' ?>"
                                                   data-acakjawaban="<?= $jadwal->acak_opsi == '1' ? 'Ya' : 'Tidak' ?>"
                                                   data-hasiltampil="<?= $jadwal->hasil_tampil == '1' ? 'Ya' : 'Tidak' ?>"
                                                   data-token="<?= $jadwal->token == '1' ? 'Ya' : 'Tidak' ?>"
                                                   data-reset="<?= $jadwal->reset_login == '1' ? 'Ya' : 'Tidak' ?>"
                                                   data-status="<?= ($jadwal->status === '0') ? 'Non Aktif' : 'Aktif' ?>"
                                                   data-rekap="<?= $jadwal->rekap == '1' ? 'Sudah' : 'Belum' ?>"
                                                   data-total="<?= isset($total_siswa[$jadwal->id_jadwal]) ? $total_siswa[$jadwal->id_jadwal] : '0'; ?>">
                                                    <i class="fas fa-eye"></i>
                                                </a>
                                                <a href="<?= $enableEdit ? base_url('cbtjadwal/add/' . $jadwal->id_jadwal . '?enable=' . $sedangdikerjakan) : '#' ?>"
                                                   class="btn btn-warning btn-sm <?= $enableEdit ? '' : 'btn-disabled' ?>"><i
                                                            class="fas fa-pencil-alt"></i></a>
                                                <button class="btn btn-danger btn-sm"
                                                        onclick="hapus(<?= $jadwal->id_jadwal ?>)"><i
                                                            class="fas fa-trash"></i></button>
                                            </td>
                                            <td class="text-center align-middle p-0" style="width: 50px">
                                                <input name="checked[]" value="<?= $jadwal->id_jadwal ?>"
                                                       class="check-jadwal" type="checkbox">
                                            </td>
                                            </tr>
                                            <?php $nomer++; endforeach; ?>
                                        </tbody>
                                    </table>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endforeach; ?>
                <?php else:
                    foreach ($jadwals as $title => $arrjadwal) : ?>
                        <div class="card card-default my-shadow mb-4">
                            <div class="card-header">
                                <h3 class="card-title"><?= $title ?></h3>
                                <div class="card-tools">
                                    <button type="button" class="btn btn-tool" data-card-widget="collapse"
                                            title="Collapse">
                                        <i class="fas fa-minus"></i>
                                    </button>
                                </div>
                            </div>
                            <?php foreach ($arrjadwal as $lvl => $sjadwal) : ?>
                                <div class="card-body" style="display: block;">
                                    <div><b>Kelas: <?= $lvl ?></b></div>
                                    <div class="row mt-2">
                                        <?php foreach ($sjadwal as $jadwal) : ?>
                                            <?php
                                            $jk = json_decode(json_encode($jadwal->bank_kelas));
                                            $jumlahKelas = json_decode(json_encode(unserialize($jk ?? '')));
                                            //$jks = [];

                                            $kelasbank = '';
                                            $no = 1;
                                            foreach ($jumlahKelas as $j) {
                                                foreach ($kelas as $k) {
                                                    if ($j->kelas_id === $k->id_kelas) {
                                                        if ($no > 1) {
                                                            $kelasbank .= ', ';
                                                        }
                                                        $kelasbank .= $k->nama_kelas;
                                                        $no++;
                                                    }
                                                }
                                            }
                                            $startDay = strtotime($jadwal->tgl_mulai);
                                            $endDay = strtotime($jadwal->tgl_selesai);
                                            $today = strtotime(date('Y-m-d'));

                                            //echo 'skrg='.$today . ' start=' . $startDay . ' end=' . $endDay;

                                            $hariMulai = new DateTime($jadwal->tgl_mulai);
                                            $hariSampai = new DateTime($jadwal->tgl_selesai);

                                            $enableEdit = true;
                                            $sedangdikerjakan = 0;
                                            $terpakai = true;//isset($jadwal->total_siswa) && $jadwal->total_siswa != null;
                                            $toneClass = 'tone-danger';
                                            $jadwalPhase = 'upcoming';
                                            $phaseBadge = '<span class="badge badge-danger">Belum Mulai</span>';
                                            if ($jadwal->status == '0') {
                                                $toneClass = 'tone-muted';
                                                $jadwalPhase = 'inactive';
                                                $phaseBadge = '<span class="badge badge-secondary">Non Aktif</span>';
                                            } else {
                                                if ($today < $startDay) {
                                                    $toneClass = 'tone-danger';
                                                    $jadwalPhase = 'upcoming';
                                                    $phaseBadge = '<span class="badge badge-danger">Belum Mulai</span>';
                                                } elseif ($today > $endDay) {
                                                    $terpakai = isset($total_siswa[$jadwal->id_jadwal]);
                                                    $toneClass = $terpakai ? 'tone-fuchsia' : 'tone-warning';
                                                    $phaseBadge = $terpakai ? '<span class="badge badge-info">Selesai &bull; Belum Rekap</span>' : '<span class="badge badge-warning">Tidak Digunakan</span>';
                                                    if ($jadwal->rekap == '1') {
                                                        $toneClass = $terpakai ? 'tone-success' : 'tone-warning';
                                                        $phaseBadge = $terpakai ? '<span class="badge badge-success">Selesai &bull; Rekap</span>' : '<span class="badge badge-warning">Tidak Digunakan</span>';
                                                    }
                                                    $jadwalPhase = 'done';
                                                } else {
                                                    $terpakai = isset($total_siswa[$jadwal->id_jadwal]);
                                                    $toneClass = $terpakai ? 'tone-indigo' : 'tone-warning';
                                                    $phaseBadge = $terpakai ? '<span class="badge badge-primary">Berlangsung</span>' : '<span class="badge badge-warning">Tidak Digunakan</span>';
                                                    $sedangdikerjakan = $terpakai ? 1 : 0;
                                                    $jadwalPhase = 'active';
                                                }
                                            }

                                            $total_seharusnya = ($jadwal->tampil_pg + $jadwal->tampil_kompleks + $jadwal->tampil_jodohkan + $jadwal->tampil_isian + $jadwal->tampil_esai);
                                            $total_soal = $jadwal->total_soal == 0 ? 'Soal belum dibuat' :
                                                ($jadwal->total_soal < $total_seharusnya ? 'Soal belum selesai' :
                                                    $total_seharusnya . ' soal');
                                            $cardSearch = strtolower($jadwal->nama_mapel . ' ' . $jadwal->bank_kode . ' ' . $kelasbank . ' ' . $jadwal->kode_jenis);
                                            ?>
                                            <div class="col-xl-4 col-md-6 col-12 mb-3 js-jadwal-item" data-jadwal-status="<?= $jadwalPhase ?>" data-search="<?= html_escape($cardSearch) ?>">
                                                <div class="ui-bento-item-card <?= $toneClass ?>">
                                                    <div class="ui-bento-item-head">
                                                        <div class="min-width-0">
                                                            <?= $phaseBadge ?>
                                                            <h6 class="ui-bento-item-title"><?= $jadwal->nama_mapel ?></h6>
                                                            <p class="ui-bento-item-sub"><span class="ui-mono"><?= $jadwal->bank_kode ?></span> &bull; <?= $jadwal->kode_jenis ?></p>
                                                        </div>
                                                        <label class="mb-0 d-inline-flex align-items-center justify-content-center" style="width: 32px; height: 32px; border-radius: 8px; border: 1px solid var(--ui-border-strong); background: var(--ui-surface-subtle); cursor: pointer; flex-shrink: 0;">
                                                            <input name="checked[]" value="<?= $jadwal->id_jadwal ?>" class="check-jadwal" type="checkbox" style="width: 16px; height: 16px;">
                                                        </label>
                                                    </div>
                                                    <div class="ui-bento-item-body">
                                                        <ul class="ui-bento-meta-list">
                                                            <li class="ui-bento-meta-row">
                                                                <span class="ui-bento-meta-key">Kelas</span>
                                                                <span class="ui-bento-meta-val"><?= $kelasbank ?: '-' ?></span>
                                                            </li>
                                                            <li class="ui-bento-meta-row">
                                                                <span class="ui-bento-meta-key">Jadwal</span>
                                                                <span class="ui-bento-meta-val"><?= singkat_tanggal(date('d M', strtotime($jadwal->tgl_mulai))) ?> – <?= singkat_tanggal(date('d M Y', strtotime($jadwal->tgl_selesai))) ?></span>
                                                            </li>
                                                            <li class="ui-bento-meta-row">
                                                                <span class="ui-bento-meta-key">Mengerjakan</span>
                                                                <span class="ui-bento-meta-val ui-mono"><?= isset($total_siswa[$jadwal->id_jadwal]) ? $total_siswa[$jadwal->id_jadwal] : '0'; ?> siswa</span>
                                                            </li>
                                                        </ul>
                                                        <div class="ui-bento-kv-grid">
                                                            <div class="ui-bento-kv-chip"><span>Durasi</span><b><?= $jadwal->durasi_ujian ?> mnt</b></div>
                                                            <div class="ui-bento-kv-chip"><span>Soal</span><b><?= $total_soal ?></b></div>
                                                            <div class="ui-bento-kv-chip"><span>Token</span><b><?= $jadwal->token == '1' ? 'Ya' : 'Tidak' ?></b></div>
                                                            <div class="ui-bento-kv-chip"><span>Acak</span><b><?= $jadwal->acak_soal == '1' ? 'Ya' : 'Tidak' ?></b></div>
                                                        </div>
                                                    </div>
                                                    <div class="ui-bento-item-foot d-flex align-items-center" style="gap: 0.45rem;">
                                                        <a href="<?= $enableEdit ? base_url('cbtjadwal/add/' . $jadwal->id_jadwal . '?enable=' . $sedangdikerjakan) : '#' ?>"
                                                           class="btn btn-warning btn-sm flex-fill <?= $enableEdit ? '' : 'btn-disabled' ?>">
                                                            <i class="fas fa-pencil-alt"></i> Edit
                                                        </a>
                                                        <button type="button" class="btn btn-danger btn-sm flex-fill"
                                                                onclick="hapus(<?= $jadwal->id_jadwal ?>)">
                                                            <i class="fas fa-trash"></i> Hapus
                                                        </button>
                                                    </div>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endforeach;
                endif;
                endif;  endif;?>
            </div>
        </div>
    </section>
</div>

<div class="modal fade" id="detailModal" tabindex="-1" role="dialog" aria-labelledby="detailModalLabel"
     aria-hidden="true">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="createModalLabel">Detail Jadwal</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <table class="table table-borderless table-striped">
                    <tr>
                        <td>Jenis</td>
                        <td id="modal_kode_jenis"
                        </td>
                    </tr>
                    <tr>
                        <td>Kode Soal</td>
                        <td id="modal_bank_kode"></td>
                    </tr>
                    <tr>
                        <td>Mulai</td>
                        <td id="modal_mulai"></td>
                    </tr>
                    <tr>
                        <td>Sampai</td>
                        <td id="modal_sampai"></td>
                    </tr>
                    <tr>
                        <td>Durasi</td>
                        <td id="modal_durasi"></td>
                    </tr>
                    <tr>
                        <td>Acak Soal</td>
                        <td id="modal_acak_soal"></td>
                    </tr>
                    <tr>
                        <td>Acak Jawaban</td>
                        <td id="modal_acak_opsi"></td>
                    </tr>
                    <tr>
                        <td>Hasil Tampil</td>
                        <td id="modal_hasil_tampil"></td>
                    </tr>
                    <tr>
                        <td>Gunakan Token</td>
                        <td id="modal_token"></td>
                    </tr>
                    <tr>
                        <td>Reset Login</td>
                        <td id="modal_reset"></td>
                    </tr>
                    <tr>
                        <td>Status</td>
                        <td id="modal_status"></td>
                    </tr>
                    <tr>
                        <td>Sudah Rekap</td>
                        <td id="modal_rekap"></td>
                    </tr>
                    <tr>
                        <td>Mengerjakan</td>
                        <td id="modal_total"></td>
                    </tr>
                </table>
                <div style="text-align: left">
                    <!--
                    <div class="inner" style="line-height: 1.3">
                        <h6 class="crop-text-1"><b>nama_mapel</b></h6>
                        <span>total_soal</span>
                        <br>
                        <span class="text-sm">Kelas: </span>
                        <span class="float-right"><b>$kelasbank</b></span>
                    </div>
                    -->
                    <div class="row list-jadwal-ujian">
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>

<script>
    var idFilter = '<?=$id_filter?>';
    var idMapel = '<?=$id_mapel?>';
    var idLevel = '<?=$id_level?>';
    var idGuru = '<?=$id_guru?>';
    var mode = '<?=$mode?>';

    adaJadwalUjian = '<?=count($ada_ujian)?>';
    localStorage.setItem('ada_jadwal_ujian', adaJadwalUjian);

    $('.btn-disabled').click(function (e) {
        e.preventDefault();
    });

    function hapus(id) {
        swal.fire({
            title: "Anda yakin?",
            text: "Jadwal Ujian akan dihapus!",
            icon: "warning",
            showCancelButton: true,
            confirmButtonColor: "#3085d6",
            cancelButtonColor: "#d33",
            confirmButtonText: "Hapus!"
        }).then(result => {
            if (result.value) {
                swal.fire({
                    text: "Silahkan tunggu....",
                    button: false,
                    closeOnClickOutside: false,
                    closeOnEsc: false,
                    allowEscapeKey: false,
                    allowOutsideClick: false,
                    onOpen: () => {
                        swal.showLoading();
                    }
                });
                $.ajax({
                    url: base_url + 'cbtjadwal/deletejadwal?id_jadwal=' + id,
                    type: "GET",
                    success: function (respon) {
                        console.log(respon);
                        if (respon.status) {
                            swal.fire({
                                title: "Berhasil",
                                text: "Jadwal Ujian berhasil dihapus",
                                icon: "success"
                            }).then(result => {
                                if (result.value) {
                                    window.location.reload();
                                }
                            });
                        } else {
                            swal.fire({
                                title: "Gagal",
                                text: "Tidak bisa menghapus, " + respon.message,
                                icon: "error"
                            });
                        }
                    },
                    error: function (xhr, status, error) {
                        console.log(xhr, status, error)
                        const err = JSON.parse(xhr.responseText)
                        swal.fire({
                            title: "Error",
                            text: err.Message,
                            icon: "error"
                        });
                    }
                });
            }
        });
    }

    $(document).ready(function () {
        $('.jam').datetimepicker({
            datepicker: false,
            format: 'H:i',
            step: 15,
            minTime: '06:00',
            maxTime: '17:00'
        });

        $('.tgl').datetimepicker({
            i18n: {
                id: {
                    months: [
                        'Januari', 'Februari', 'Maret', 'April', 'Mei',
                        'Juni', 'Juli', 'Agustus', 'September',
                        'Oktober', 'November', 'Desember'
                    ],
                    dayOfWeek: [
                        'Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'
                    ]
                }
            },
            icons:
                {
                    next: 'fa fa-angle-right',
                    previous: 'fa fa-angle-left'
                },
            timepicker: false,
            scrollInput: false,
            scrollMonth: false,
            format: 'Y-m-d',
            disabledWeekDays: [0],
            widgetPositioning: {
                horizontal: 'left',
                vertical: 'bottom'
            }
        });

        var count = $('#konten-jadwal .check-jadwal').length;

        var selectedF = idFilter == '' ? 'selected' : '';
        var selectedM = idMapel == '' ? 'selected' : '';
        var selectedL = idLevel == '' ? 'selected' : '';

        var opsiFilter = $('#filter')
        var opsiGuru = $('#guru')
        var opsiMapel = $('#mapel')
        var opsiLevel = $('#level')

        opsiFilter.select2();
        opsiGuru.select2();
        opsiMapel.select2();
        opsiLevel.select2();

        opsiFilter.prepend("<option value='' " + selectedF + " disabled='disabled'>Filter berdasarkan:</option>");
        opsiMapel.prepend("<option value='' " + selectedM + " disabled='disabled'>Pilih mapel:</option>");
        opsiLevel.prepend("<option value='' " + selectedL + " disabled='disabled'>Pilih level:</option>");

        function onChangeFilter(type) {
            if (type == '1') {
                $('#select-guru').removeClass('d-none');
                $('#select-mapel').addClass('d-none');
                $('#select-level').addClass('d-none');
            } else if (type == '2') {
                $('#select-guru').addClass('d-none');
                $('#select-mapel').removeClass('d-none');
                $('#select-level').addClass('d-none');
            } else if (type == '3') {
                $('#select-guru').addClass('d-none');
                $('#select-mapel').addClass('d-none');
                $('#select-level').removeClass('d-none');
            } else {
                $('#select-guru').addClass('d-none');
                $('#select-mapel').addClass('d-none');
                $('#select-level').addClass('d-none');
            }
        }

        opsiFilter.on('change', function () {
            var type = $(this).val();
            console.log(type);
            if (type == '0' && idFilter != '0') {
                window.location.href = base_url + 'cbtjadwal?type=0&mode=' + mode;
            } else {
                onChangeFilter(type);
            }
        });

        $('.sel').on('change', function () {
            var id = $(this).val();
            window.location.href = base_url + 'cbtjadwal?id=' + id + '&type=' + opsiFilter.val() + '&mode=' + mode;
        });

        onChangeFilter(opsiFilter.val());

        var unchecked = [];
        var checked = [];

        function findUnchecked() {
            unchecked = [];
            checked = [];
            var count = $('#konten-jadwal .check-jadwal').length;

            $("#konten-jadwal .check-jadwal:not(:checked)").each(function () {
                unchecked.push($(this).val());
            });
            $("#konten-jadwal .check-jadwal:checked").each(function () {
                checked.push($(this).val());
            });
            var countChecked = $("#konten-jadwal .check-jadwal:checked").length;
            $("#check-all").prop("checked", countChecked == count);

            $("#submit-hapus").attr('disabled', countChecked == 0);
        }

        $("#konten-jadwal").on("change", ".check-jadwal", function () {
            findUnchecked();
        });

        $("#check-all").on("click", function () {
            if (count > 0) {
                if (this.checked) {
                    $(".check-jadwal").each(function () {
                        this.checked = true;
                        $("#check-all").prop("checked", true);
                    });
                } else {
                    $(".check-jadwal").each(function () {
                        this.checked = false;
                        $("#check-all").prop("checked", false);
                    });
                }
                findUnchecked()
            }
        });

        $('#hapus_semua').on('submit', function (e) {
            e.stopPropagation();
            e.preventDefault();
            e.stopImmediatePropagation();

            var dataPost = $(this).serialize() + '&checked=' + JSON.stringify(checked);
            console.log(dataPost);

            swal.fire({
                title: "Anda yakin?",
                text: "Semua Bank Soal yang dipilih akan dihapus!",
                icon: "warning",
                showCancelButton: true,
                confirmButtonColor: "#3085d6",
                cancelButtonColor: "#d33",
                confirmButtonText: "Hapus!"
            }).then(result => {
                if (result.value) {
                    swal.fire({
                        text: "Silahkan tunggu....",
                        button: false,
                        closeOnClickOutside: false,
                        closeOnEsc: false,
                        allowEscapeKey: false,
                        allowOutsideClick: false,
                        onOpen: () => {
                            swal.showLoading();
                        }
                    });
                    $.ajax({
                        url: base_url + 'cbtjadwal/deletealljadwal',
                        type: "POST",
                        data: dataPost,
                        success: function (respon) {
                            console.log(respon);
                            if (respon.status) {
                                swal.fire({
                                    title: "Berhasil",
                                    text: "Jadwal berhasil dihapus",
                                    icon: "success"
                                }).then(result => {
                                    if (result.value) {
                                        window.location.reload();
                                    }
                                });
                            } else {
                                swal.fire({
                                    title: "Gagal",
                                    text: "Tidak bisa menghapus, " + respon.message,
                                    icon: "error"
                                });
                            }
                        },
                        error: function (xhr) {
                            console.log(xhr.responseText)
                            const err = JSON.parse(xhr.responseText)
                            swal.fire({
                                title: "Error",
                                text: err.Message,
                                icon: "error"
                            });
                        }
                    });
                }
            });
        });

        $('#detailModal').on('show.bs.modal', function (e) {
            var jenis = $(e.relatedTarget).data('jenis');
            var kode = $(e.relatedTarget).data('kode');
            var mulai = $(e.relatedTarget).data('mulai');
            var sampai = $(e.relatedTarget).data('sampai');
            var durasi = $(e.relatedTarget).data('durasi');
            var acak_soal = $(e.relatedTarget).data('acaksoal');
            var acak_jawaban = $(e.relatedTarget).data('acakjawaban');
            var hasil_tampil = $(e.relatedTarget).data('hasiltampil');
            var token = $(e.relatedTarget).data('token');
            var reset = $(e.relatedTarget).data('reset');
            var status = $(e.relatedTarget).data('status');
            var rekap = $(e.relatedTarget).data('rekap');
            var total = $(e.relatedTarget).data('total');

            $('#modal_kode_jenis').html('<b>' + jenis + '</b>');
            $('#modal_bank_kode').html('<b>' + kode + '</b>');
            $('#modal_mulai').html('<b>' + mulai + '</b>');
            $('#modal_sampai').html('<b>' + sampai + '</b>');
            $('#modal_durasi').html('<b>' + durasi + ' menit</b>');
            $('#modal_acak_soal').html('<b>' + acak_soal + '</b>');
            $('#modal_acak_opsi').html('<b>' + acak_jawaban + '</b>');
            $('#modal_hasil_tampil').html('<b>' + hasil_tampil + '</b>');
            $('#modal_token').html('<b>' + token + '</b>');
            $('#modal_reset').html('<b>' + reset + '</b>');
            $('#modal_status').html('<b>' + status + '</b>');
            $('#modal_rekap').html('<b>' + rekap + '</b>');
            $('#modal_total').html('<b>' + total + '</b>');
        });

        function applyJadwalFilter() {
            var activeChip = $('#jadwal-status-chips .ui-chip.is-active');
            var statusFilter = activeChip.length ? activeChip.data('jadwal-filter') : 'all';
            var q = ($('#jadwal-quick-search').val() || '').trim().toLowerCase();
            $('.js-jadwal-item').each(function () {
                var st = $(this).attr('data-jadwal-status') || '';
                var key = ($(this).attr('data-search') || $(this).text()).toLowerCase();
                var show = (statusFilter === 'all' || st === statusFilter) && (!q || key.indexOf(q) !== -1);
                $(this).toggle(show);
            });
        }
        $('#jadwal-status-chips').on('click', '.ui-chip', function () {
            $('#jadwal-status-chips .ui-chip').removeClass('is-active');
            $(this).addClass('is-active');
            applyJadwalFilter();
        });
        $('#jadwal-quick-search').on('input', applyJadwalFilter);
    })

</script>
