<?php
/**
 * Created by IntelliJ IDEA.
 * User: AbangAzmi
 * Date: 14/06/2020
 * Time: 01.31
 */

function sortByPosition($a, $b)
{
    if ($a->id_jabatan == $b->id_jabatan) return 0;
    if ($a->id_jabatan == 0) return 1;
    if ($b->id_jabatan == 0) return -1;
    return $a->id_jabatan > $b->id_jabatan ? 1 : -1;
}

?>

<div class="content-wrapper bg-white pt-4">
    <section class="content-header">
        <div class="container-fluid">
            <div class="row mb-2">
                <div class="col-6 col-sm-7 col-lg-9">
                    <h1><?= $judul ?></h1>
                </div>
            </div>
        </div>
    </section>

    <section class="content">
        <div class="container-fluid">
            <div class="card card-default my-shadow mb-4">
                <div class="card-header">
                    <h6 class="card-title">Master <?= $subjudul ?></h6>
                    <div class="card-tools">
                        <button type="button" onclick="reload_ajax()" class="btn btn-sm btn-default">
                            <i class="fa fa-sync"></i> <span class="d-none d-sm-inline-block ml-1">Reload</span>
                        </button>
                        <a href="<?= base_url('dataguru/import') ?>" class="btn btn-sm bg-gradient-primary"><i
                                    class="fas fa-upload"></i><span class="d-none d-sm-inline-block ml-1">Tambah Guru / Import</span></a>
                    </div>
                </div>
                <div class="card-body">
                    <?php
                    //echo "<pre>";
                    //var_dump($gurus);
                    //echo "</pre>";
                    if (count($gurus) > 0) :
                        //usort($gurus, 'sortByPosition');
                        ?>
                        <table id="list-guru" class="table w-100 dataTable no-footer" role="grid"
                               aria-describedby="guru_info"
                               style="width: 0;">
                            <thead class="alert alert-primary" style="display: none;">
                            <tr role="row">
                                <th class="align-middle p-0 sorting_asc" tabindex="0" aria-controls="listguru"
                                    rowspan="1"
                                    colspan="1" aria-label="Profil Guru: activate to sort column descending"
                                    style="width: 0;" aria-sort="ascending">Profil Guru
                                </th>
                            </tr>
                            </thead>
                            <tbody class="row">
                            <?php foreach ($gurus as $guru):
                                $mapels_guru = json_decode(json_encode(unserialize($guru->mapel_kelas ?? '')));
                                $ekstras_guru = json_decode(json_encode(unserialize($guru->ekstra_kelas ?? ''))); ?>
                                <tr role="row" class="col-md-6 col-xl-4 d-flex align-items-stretch">
                                    <td class="sorting_1 flex-fill">
                                        <div class="ui-bento-item-card <?= $guru->status ? 'tone-primary' : 'tone-muted' ?> h-100">
                                            <div class="ui-bento-item-body d-flex flex-column justify-content-between">
                                                <div>
                                                    <div class="d-flex align-items-center mb-3" style="gap: 0.85rem;">
                                                        <img class="ui-guru-avatar"
                                                             src="<?= base_url() . $guru->foto ?>"
                                                             onerror="this.onerror=null;this.src='<?= base_url('assets/img/user.jpg') ?>';"
                                                             alt="foto"/>
                                                        <div class="min-width-0 flex-fill">
                                                            <div class="ui-mono small text-muted mb-0" style="font-size: 0.72rem;"><?= $guru->nip ?: '-' ?></div>
                                                            <h6 class="font-weight-bold mb-1" style="line-height: 1.25; color: var(--ui-text);"><?= $guru->nama_guru ?></h6>
                                                            <div class="d-flex flex-wrap align-items-center" style="gap: 0.3rem;">
                                                                <?php if (trim(($guru->level ?? '') . ' ' . ($guru->nama_kelas ?? '')) !== ''): ?>
                                                                    <span class="badge badge-primary"><?= trim($guru->level . ' ' . $guru->nama_kelas) ?></span>
                                                                <?php endif; ?>
                                                                <?php if ($guru->status): ?>
                                                                    <span class="badge badge-success">Aktif</span>
                                                                <?php else: ?>
                                                                    <span class="badge badge-danger">Nonaktif</span>
                                                                <?php endif; ?>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <?php if ($mapels_guru != null || $ekstras_guru != null): ?>
                                                        <div class="small font-weight-bold text-uppercase text-muted mb-2" style="font-size: 0.68rem;">Pengampu</div>
                                                        <div class="d-flex flex-column mb-3" style="gap: 0.4rem;">
                                                            <?php foreach ((array)$mapels_guru as $mapel) : ?>
                                                                <div class="ui-guru-mapel-item">
                                                                    <div class="small font-weight-bold" style="color: var(--ui-text);"><?= $mapel->nama_mapel ?></div>
                                                                    <div class="d-flex flex-wrap" style="gap: 0.25rem;">
                                                                        <?php foreach ((array)$mapel->kelas_mapel as $kls_mpl): ?>
                                                                            <?php if (isset($kelass[$kls_mpl->kelas])): ?>
                                                                                <span class="badge badge-light border"><?= $kelass[$kls_mpl->kelas]->nama_kelas ?></span>
                                                                            <?php endif; ?>
                                                                        <?php endforeach; ?>
                                                                    </div>
                                                                </div>
                                                            <?php endforeach; ?>
                                                            <?php foreach ((array)$ekstras_guru as $ekstra) : ?>
                                                                <div class="ui-guru-mapel-item">
                                                                    <div class="small font-weight-bold" style="color: var(--ui-text);"><?= $ekstra->nama_ekstra ?></div>
                                                                    <div class="d-flex flex-wrap" style="gap: 0.25rem;">
                                                                        <?php foreach ((array)$ekstra->kelas_ekstra as $kls_eks): ?>
                                                                            <?php if (isset($kelass[$kls_eks->kelas])): ?>
                                                                                <span class="badge badge-light border"><?= $kelass[$kls_eks->kelas]->nama_kelas ?></span>
                                                                            <?php endif; ?>
                                                                        <?php endforeach; ?>
                                                                    </div>
                                                                </div>
                                                            <?php endforeach; ?>
                                                        </div>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                            <div class="ui-bento-item-foot d-flex align-items-center" style="gap: 0.4rem;">
                                                <a href="<?= base_url('dataguru/edit/' . $guru->id_guru) ?>"
                                                   class="btn btn-sm btn-default"><i class="fa fa-pencil"></i> Profile</a>
                                                <a href="<?= base_url('dataguru/editJabatan/' . $guru->id_guru) ?>"
                                                   class="btn btn-sm btn-primary"><i class="fa fa-briefcase"></i> Jabatan</a>
                                                <button onclick="hapus('<?= $guru->id_guru ?>')"
                                                        class="btn btn-sm btn-danger ml-auto" title="Hapus Guru"><i class="fa fa-trash"></i></button>
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php else: ?>
                        <div class="alert alert-default-warning align-content-center" role="alert">Belum ada
                            data GURU
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </section>
</div>
<?= form_open('', array('id' => 'hapus-guru')) ?>
<?= form_close() ?>

<script>
    $('.thumb-lg').css({'width': '6rem', 'height': '6rem'});

    function hapus(idGuru) {
        swal.fire({
            title: "Anda yakin?",
            text: "Data guru akan dihapus!",
            icon: "warning",
            showCancelButton: true,
            confirmButtonColor: "#3085d6",
            cancelButtonColor: "#d33",
            confirmButtonText: "Hapus!"
        }).then(result => {
            if (result.value) {
                $.ajax({
                    url: base_url + 'dataguru/deleteguru',
                    data: $('#hapus-guru').serialize() + '&id_guru=' + idGuru,
                    type: "POST",
                    success: function (respon) {
                        console.log(respon);
                        if (respon.status) {
                            swal.fire({
                                title: "Berhasil",
                                text: "Data guru berhasil dihapus",
                                icon: "success"
                            }).then(result => {
                                if (result.value) {
                                    window.location.reload(true);
                                }
                            });
                        } else {
                            if (respon.count > 0) {
                                window.location.href = base_url + 'dataguru/detail/' + idGuru
                            } else {
                                swal.fire({
                                    title: "Gagal",
                                    html: respon.message,
                                    icon: "error"
                                });
                            }
                        }
                    },
                    error: function () {
                        swal.fire({
                            title: "Gagal",
                            text: "Ada data yang sedang digunakan",
                            icon: "error"
                        });
                    }
                });
            }
        });
    }

    $(document).ready(function () {
        $("#list-guru").DataTable({
            paging: false,
            ordering: false,
            info: false,
        });
        /*
        $(`img.avatar`).each(function () {
            $(this).on("error", function () {
                console.log('foto', $(this).attr('src'));
                $(this).attr("src", base_url + '/assets/img/siswa.png'); // default foto
            });
        });
         */
    });
</script>
