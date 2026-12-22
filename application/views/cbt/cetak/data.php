<div class="content-wrapper bg-white pt-4">
    <section class="content-header">
        <div class="container-fluid">
            <div class="row mb-2 align-items-center">
                <div class="col-6">
                    <h1><?= $judul ?></h1>
                </div>
                <div class="col-6 text-right">
                    <a type="button" href="<?= base_url('cbtcetak') ?>" class="btn btn-sm btn-default"
                       data-toggle="tooltip"
                       title="Reload">
                        <i class="fa fa-sync"></i><span class="d-none d-sm-inline-block ml-1"> Reload</span>
                    </a>
                </div>
            </div>
        </div>
    </section>

    <section class="content">
        <div class="container-fluid">
            <div class="card my-shadow">
                <div class="card-header">
                    <div class="card-title d-flex align-items-center" style="gap: 0.55rem;">
                        <span class="ui-card-icon tone-info"><i class="fas fa-print"></i></span>
                        <span>Pusat Dokumen Cetak CBT</span>
                    </div>
                    <span class="badge badge-light border">Siap Cetak A4</span>
                </div>
                <?php
                $isAdmin = $this->ion_auth->is_admin();
                $dnone = $isAdmin ? '' : 'd-none';
                if ($isAdmin || (isset($guru) && isset($ids_pengawas) && in_array($guru->id_guru, $ids_pengawas))) :
                ?>
                <div class="card-body">
                    <div class="ui-cetak-grid">
                        <a href="<?= base_url('cbtcetak/kartupeserta') ?>" class="ui-cetak-tile <?= $dnone ?>">
                            <span class="ui-cetak-tile-icon">
                                <i class="fas fa-id-card"></i>
                            </span>
                            <div class="ui-cetak-tile-body">
                                <div class="ui-cetak-tile-title">Kartu Peserta</div>
                                <p class="ui-cetak-tile-desc">Cetak kartu login peserta ujian beserta foto &amp; nomor.</p>
                            </div>
                            <i class="fas fa-chevron-right ui-cetak-tile-arrow"></i>
                        </a>

                        <a href="<?= base_url('cbtcetak/absenpeserta') ?>" class="ui-cetak-tile tone-emerald">
                            <span class="ui-cetak-tile-icon">
                                <i class="fas fa-clipboard-list"></i>
                            </span>
                            <div class="ui-cetak-tile-body">
                                <div class="ui-cetak-tile-title">Daftar Hadir</div>
                                <p class="ui-cetak-tile-desc">Rekap absensi tanda tangan peserta per ruang &amp; sesi.</p>
                            </div>
                            <i class="fas fa-chevron-right ui-cetak-tile-arrow"></i>
                        </a>

                        <a href="<?= base_url('cbtcetak/pengawas') ?>" class="ui-cetak-tile tone-orange <?= $dnone ?>">
                            <span class="ui-cetak-tile-icon">
                                <i class="fas fa-user-shield"></i>
                            </span>
                            <div class="ui-cetak-tile-body">
                                <div class="ui-cetak-tile-title">Jadwal Pengawas</div>
                                <p class="ui-cetak-tile-desc">Format pembagian tugas pengawas ruang ujian.</p>
                            </div>
                            <i class="fas fa-chevron-right ui-cetak-tile-arrow"></i>
                        </a>

                        <a href="<?= base_url('cbtcetak/pesertaujian') ?>" class="ui-cetak-tile tone-sky">
                            <span class="ui-cetak-tile-icon">
                                <i class="fas fa-users"></i>
                            </span>
                            <div class="ui-cetak-tile-body">
                                <div class="ui-cetak-tile-title">Peserta Ujian</div>
                                <p class="ui-cetak-tile-desc">Daftar penempatan peserta ujian tiap ruang/kelas.</p>
                            </div>
                            <i class="fas fa-chevron-right ui-cetak-tile-arrow"></i>
                        </a>

                        <a href="<?= base_url('cbtcetak/beritaacara') ?>" class="ui-cetak-tile tone-violet">
                            <span class="ui-cetak-tile-icon">
                                <i class="fas fa-file-signature"></i>
                            </span>
                            <div class="ui-cetak-tile-body">
                                <div class="ui-cetak-tile-title">Berita Acara</div>
                                <p class="ui-cetak-tile-desc">Dokumen resmi pelaksanaan &amp; catatan pengawas.</p>
                            </div>
                            <i class="fas fa-chevron-right ui-cetak-tile-arrow"></i>
                        </a>
                    </div>
                </div>
                <?php else: ?>
                    <div class="card-body">
                        <div class="ui-empty-state">
                            <div class="ui-empty-icon"><i class="fas fa-lock"></i></div>
                            <div class="ui-empty-title">Akses Terbatas</div>
                            <p class="ui-empty-desc">Halaman CETAK hanya untuk PENGAWAS UJIAN</p>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </section>
</div>
