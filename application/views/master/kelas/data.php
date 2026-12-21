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
                <div class="card-body">
                    <div class="row">
                        <div class="col-12 alert alert-default-info align-content-center" role="alert">
                            <i class="fas fa-info-circle mr-1"></i>
                            Data kelas, mutasi siswa, dan kenaikan kelas dikelola di <b>Workspace (Panel Kurikulum)</b> lalu disinkronkan otomatis ke LMS/CBT.
                        </div>
                        <div>
                            <a type="button" href="<?= base_url('datakelas') ?>" class="btn btn-default mr-2 mb-3"
                               data-toggle="tooltip" title="Reload"><i class="fa fa-sync ml-1 mr-1"></i> Reload
                            </a>
                            <span data-toggle="tooltip" title="Tambah Kelas">
                                <a href="<?= base_url('datakelas/add') ?>" type="button"
                                   class="btn btn-success mr-2 mb-3">
                                    <i class="fas fa-plus mr-1"></i> Rombel Baru
                                </a>
                            </span>
                        </div>
                    </div>

                    <?php
                    //var_dump($kelas);
                    if (count($kelas) === 0) : ?>
                        <div class="col-12">
                            <div class="alert alert-default-warning shadow align-content-center" role="alert">
                                Belum ada data kelas untuk Tahun Pelajaran <b><?= $tp_active->tahun ?></b> Semester:
                                <b><?= $smt_active->smt ?></b>
                            </div>
                        </div>
                    <?php else: ?>
                    <div class="table-responsive">
                        <table id="table-kelas" class="w-100 table table-sm table-striped table-bordered table-hover">
                            <thead>
                            <tr class="alert alert-info">
                                <th height="40" class="text-center align-middle p-0">No.</th>
                                <th class="align-middle">Nama Kelas</th>
                                <th class="align-middle">Kode Kelas</th>
                                <?php if ($setting->jenjang == '3') : ?>
                                    <td>Jurusan</td>
                                <?php endif; ?>
                                <th class="align-middle">Wali Kelas</th>
                                <th class="align-middle text-center">Jumlah Siswa</th>
                                <th class="text-center align-middle p-0" style="width: 180px"><span>Aksi</span></th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php
                            $no = 1;
                            foreach ($kelas as $kls) : ?>
                                <tr>
                                    <td class="align-middle text-center"><?= $no ?></td>
                                    <td class="align-middle"><?= $kls->nama_kelas ?></td>
                                    <td class="align-middle"><?= $kls->kode_kelas ?></td>
                                    <?php if ($setting->jenjang == '3') : ?>
                                        <td class="align-middle text-center"><?= $kls->nama_jurusan ?></td>
                                    <?php endif; ?>
                                    <td class="align-middle"><?= $kls->nama_guru ?></td>
                                    <td class="align-middle text-center"><?= $kls->jml_siswa ?></td>
                                    <td class="align-middle text-center">
                                        <div class="btn-group btn-group-xs">
                                <span data-toggle="tooltip" title="Lihat Detail Kelas">
										<a type="button" href="<?= base_url('datakelas/detail/' . $kls->id_kelas) ?>"
                                           class="btn btn-default btn-xs mr-1">
											<i class="fa fa-eye"></i>
										</a>
									</span>
                                            <span data-toggle="tooltip" title="Edit Kelas">
										<a type="button" href="<?= base_url('datakelas/edit/' . $kls->id_kelas) ?>"
                                           class="btn btn-default btn-xs mr-1">
											<i class="fa fa-pencil-alt"></i>
										</a>
									</span>
                                            <button data-id="<?= $kls->id_kelas ?>" type="button"
                                                    class="btn-xs btn btn-default hapuskelas" data-toggle="tooltip"
                                                    title="Hapus Data Kelas">
                                                <i class="far fa-trash-alt text-xs"></i>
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
