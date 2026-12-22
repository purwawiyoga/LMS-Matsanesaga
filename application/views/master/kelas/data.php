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
            <div class="card my-shadow mb-4">
                <div class="card-header">
                    <h6 class="card-title d-flex align-items-center" style="gap: 0.55rem;">
                        <span class="ui-card-icon tone-info"><i class="fas fa-chalkboard"></i></span>
                        <span>Daftar Rombongan Belajar</span>
                    </h6>
                    <div class="card-tools">
                        <a type="button" href="<?= base_url('datakelas') ?>" class="btn btn-default btn-sm"
                           data-toggle="tooltip" title="Reload"><i class="fa fa-sync"></i> <span class="d-none d-sm-inline-block ml-1">Reload</span>
                        </a>
                        <a href="<?= base_url('datakelas/add') ?>" type="button"
                           class="btn btn-success btn-sm" data-toggle="tooltip" title="Tambah Kelas">
                            <i class="fas fa-plus"></i> Rombel Baru
                        </a>
                    </div>
                </div>
                <div class="card-body">
                    <div class="alert alert-default-info small py-2 mb-3" role="alert">
                        <i class="fas fa-info-circle mr-1"></i>
                        Data kelas, mutasi siswa, dan kenaikan kelas dikelola di <b>Workspace (Panel Kurikulum)</b> lalu disinkronkan otomatis ke LMS/CBT.
                    </div>

                    <?php
                    if (count($kelas) === 0) : ?>
                        <div class="alert alert-default-warning align-content-center mb-0" role="alert">
                            Belum ada data kelas untuk Tahun Pelajaran <b><?= $tp_active->tahun ?></b> Semester:
                            <b><?= $smt_active->smt ?></b>
                        </div>
                    <?php else: ?>
                    <div class="table-responsive ui-table-scroll">
                        <table id="table-kelas" class="w-100 table table-sm table-striped table-bordered table-hover">
                            <thead>
                            <tr>
                                <th height="42" class="text-center align-middle p-0" style="width: 52px;">No.</th>
                                <th class="align-middle">Nama Kelas</th>
                                <th class="align-middle">Kode Kelas</th>
                                <?php if ($setting->jenjang == '3') : ?>
                                    <th class="align-middle text-center">Jurusan</th>
                                <?php endif; ?>
                                <th class="align-middle">Wali Kelas</th>
                                <th class="align-middle text-center">Jumlah Siswa</th>
                                <th class="text-center align-middle p-0" style="width: 140px"><span>Aksi</span></th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php
                            $no = 1;
                            foreach ($kelas as $kls) : ?>
                                <tr>
                                    <td class="align-middle text-center ui-mono"><?= $no ?></td>
                                    <td class="align-middle font-weight-bold"><?= $kls->nama_kelas ?></td>
                                    <td class="align-middle ui-mono"><?= $kls->kode_kelas ?></td>
                                    <?php if ($setting->jenjang == '3') : ?>
                                        <td class="align-middle text-center"><?= $kls->nama_jurusan ?></td>
                                    <?php endif; ?>
                                    <td class="align-middle"><?= $kls->nama_guru ?></td>
                                    <td class="align-middle text-center">
                                        <span class="badge badge-primary ui-mono"><?= $kls->jml_siswa ?> siswa</span>
                                    </td>
                                    <td class="align-middle text-center">
                                        <div class="d-inline-flex align-items-center" style="gap: 0.3rem;">
                                            <a type="button" href="<?= base_url('datakelas/detail/' . $kls->id_kelas) ?>"
                                               class="btn btn-default btn-sm" data-toggle="tooltip" title="Lihat Detail Kelas">
                                                <i class="fa fa-eye"></i>
                                            </a>
                                            <a type="button" href="<?= base_url('datakelas/edit/' . $kls->id_kelas) ?>"
                                               class="btn btn-warning btn-sm" data-toggle="tooltip" title="Edit Kelas">
                                                <i class="fa fa-pencil-alt"></i>
                                            </a>
                                            <button data-id="<?= $kls->id_kelas ?>" type="button"
                                                    class="btn btn-danger btn-sm hapuskelas" data-toggle="tooltip"
                                                    title="Hapus Data Kelas">
                                                <i class="far fa-trash-alt"></i>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                                <?php
                                $no++; endforeach;
                            endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </section>
</div>

<script src="<?= base_url() ?>/assets/app/js/master/kelas/crud.js"></script>
