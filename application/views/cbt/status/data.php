<?php
/**
 * Created by IntelliJ IDEA.
 * User: multazam
 * Date: 07/07/20
 * Time: 17:20
 */
?>

<div class="content-wrapper bg-white">
    <section class="content-header">
        <div class="container-fluid">
            <div class="row mb-2 align-items-center">
                <div class="col-sm-6">
                    <h1><?= $judul ?></h1>
                </div>
                <div class="col-sm-6 text-sm-right mt-2 mt-sm-0">
                    <button class="btn btn-default btn-sm" data-toggle="modal" data-target="#infoModal">
                        <i class="fas fa-info-circle mr-1"></i> Info Error
                    </button>
                </div>
            </div>
        </div>
    </section>

    <section class="content">
        <div class="container-fluid">
            <div class="card card-default my-shadow mb-4">
                <div class="card-header">
                    <h6 class="card-title d-flex align-items-center" style="gap: 0.55rem;">
                        <span class="ui-card-icon tone-accent"><i class="fas fa-satellite-dish"></i></span>
                        <span><?= $subjudul ?></span>
                    </h6>
                    <div class="card-tools">
                        <button class="ui-help-toggle" type="button" data-toggle="collapse" data-target="#statusHelpCollapse" aria-expanded="false" aria-controls="statusHelpCollapse">
                            <i class="fas fa-question-circle"></i> Panduan Aksi
                        </button>
                    </div>
                </div>
                <div class="card-body">
                    <div class="ui-token-strip">
                        <span class="ui-token-strip-label"><i class="fas fa-key mr-1"></i> Token Aktif</span>
                        <input id="token-input" class="form-control ui-token-strip-input" readonly="readonly" aria-label="Token Ujian"/>
                        <button type="button" class="btn btn-default btn-sm" id="btn-copy-status-token" style="border-radius: 999px;">
                            <i class="far fa-copy"></i> <span>Salin</span>
                        </button>
                        <span id="interval" class="badge badge-light border ui-mono d-none">-- : -- : --</span>
                        <div id="kolom-kanan" class="ml-auto d-flex align-items-center"></div>
                    </div>

                    <div class="row">
                        <div class="col-12 col-md-6 mb-3">
                            <div class="input-group">
                                <div class="input-group-prepend">
                                    <span class="input-group-text">Jadwal</span>
                                </div>
                                <?php
                                echo form_dropdown(
                                    'jadwal',
                                    $jadwal,
                                    null,
                                    'id="jadwal" class="form-control"'
                                ); ?>
                                <div class="input-group-append">
                                    <select name="printby" id="printby" class="form-control">
                                        <option value="1" selected="selected">By Ruang</option>
                                        <option value="2">By Kelas</option>
                                    </select>
                                </div>
                            </div>
                        </div>
                        <div class="col-12 col-md-6 mb-3 d-none" id="by-kelas">
                            <div class="input-group">
                                <div class="input-group-prepend">
                                    <span class="input-group-text">Kelas</span>
                                </div>
                                <select name="kelas" id="kelas" class="form-control">
                                </select>
                            </div>
                        </div>
                        <div class="col-6 mb-3 col-md-3 by-ruang">
                            <div class="input-group">
                                <div class="input-group-prepend">
                                    <span class="input-group-text">Ruang</span>
                                </div>
                                <select name="ruang" id="ruang" class="form-control"></select>
                            </div>
                        </div>
                        <div class="col-6 mb-3 col-md-3 by-ruang">
                            <div class="input-group">
                                <div class="input-group-prepend">
                                    <span class="input-group-text">Sesi</span>
                                </div>
                                <select name="sesi" id="sesi" class="form-control"></select>
                            </div>
                        </div>
                    </div>

                    <div class="collapse mb-3" id="statusHelpCollapse">
                        <div class="alert alert-default-info mb-0 small" id="info-penggunaan">
                            <ul class="pl-3 mb-0">
                                <li>Gunakan tombol <b>Refresh</b> untuk memperbarui status terbaru siswa.</li>
                                <li><b>RESET WAKTU:</b> Mengizinkan siswa melanjutkan jika logout dan waktu ujian habis.</li>
                                <li><b>RESET IZIN:</b> Mengizinkan siswa berpindah perangkat saat ujian berlangsung.</li>
                                <li><b>PAKSA SELESAI:</b> Memaksa sesi ujian siswa diselesaikan.</li>
                                <li><b>ULANG:</b> Mereset ujian siswa untuk mengerjakan ulang dari awal.</li>
                                <li>Klik <b>Terapkan Aksi</b> untuk memproses seluruh siswa yang dicentang.</li>
                            </ul>
                        </div>
                    </div>

                    <div class="d-none" id="info">
                        <!-- Live Proktor KPI & Quick-Filter Strip -->
                        <div class="ui-status-kpi-grid" id="status-kpi-strip">
                            <button type="button" class="ui-status-kpi-btn is-active" data-status-filter="all">
                                <div>
                                    <div class="ui-status-kpi-lbl">Total Peserta</div>
                                    <div class="ui-status-kpi-num" id="kpi-total">0</div>
                                </div>
                                <span class="ui-status-kpi-icon"><i class="fas fa-users"></i></span>
                            </button>
                            <button type="button" class="ui-status-kpi-btn tone-ongoing" data-status-filter="ongoing">
                                <div>
                                    <div class="ui-status-kpi-lbl">Mengerjakan</div>
                                    <div class="ui-status-kpi-num" id="kpi-ongoing">0</div>
                                </div>
                                <span class="ui-status-kpi-icon"><i class="fas fa-pen-nib"></i></span>
                            </button>
                            <button type="button" class="ui-status-kpi-btn tone-done" data-status-filter="done">
                                <div>
                                    <div class="ui-status-kpi-lbl">Selesai</div>
                                    <div class="ui-status-kpi-num" id="kpi-done">0</div>
                                </div>
                                <span class="ui-status-kpi-icon"><i class="fas fa-check-circle"></i></span>
                            </button>
                            <button type="button" class="ui-status-kpi-btn tone-waiting" data-status-filter="not-started">
                                <div>
                                    <div class="ui-status-kpi-lbl">Belum Mulai</div>
                                    <div class="ui-status-kpi-num" id="kpi-waiting">0</div>
                                </div>
                                <span class="ui-status-kpi-icon"><i class="far fa-clock"></i></span>
                            </button>
                        </div>

                        <div class="alert alert-default-success py-2 px-3 mb-3">
                            <div id="info-ujian" class="small"></div>
                        </div>

                        <?php $dnone = $this->ion_auth->is_admin() ? '' : 'd-none'; ?>
                        <div class="ui-sub-toolbar">
                            <div class="ui-sub-toolbar-group">
                                <button type="button" class="btn btn-primary btn-sm"
                                        onclick="refreshStatus()"
                                        data-toggle="tooltip"
                                        title="Refresh">
                                    <i class="fa fa-sync"></i> Refresh
                                </button>
                                <div class="ui-search-wrap">
                                    <i class="fas fa-search ui-search-icon"></i>
                                    <input type="search" id="cari-status-siswa"
                                           class="form-control form-control-sm" placeholder="Cari nama / no. peserta...">
                                </div>
                            </div>
                            <div class="ui-sub-toolbar-group">
                                <button type="button" class="btn btn-success btn-sm <?= $dnone ?>"
                                        onclick="terapkanAksi()"
                                        data-toggle="tooltip"
                                        title="Terapkan Aksi pada siswa terpilih">
                                    <i class="fa fa-check"></i> Terapkan Aksi
                                </button>
                            </div>
                        </div>
                    </div>
                    <div class="table-responsive ui-table-scroll">
                        <table class="table table-bordered table-hover" id="table-status">
                        </table>
                    </div>
                </div>
                <div class="overlay d-none" id="loading">
                    <div class="spinner-grow"></div>
                </div>
            </div>
        </div>
    </section>
</div>

<?= form_open('', array('id' => 'reset')) ?>
<div class="modal fade" id="resetModal" tabindex="-1" role="dialog" aria-labelledby="resetLabel" aria-hidden="true">
    <div class="modal-dialog modal-xs" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="resetLabel">Reset Waktu Siswa</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <div class="form-group">
                    <div class="icheck-success">
                        <input class="radio" type="radio" name="reset" id="reset1" value="1">
                        <label for="reset1">Reset Waktu dari awal</label>
                    </div>
                    <div class="icheck-success">
                        <input class="radio" type="radio" name="reset" id="reset2" value="2">
                        <label for="reset2">Lanjutkan sisa waktu</label>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="submit" class="btn btn-primary">OK</button>
                <button type="button" class="btn btn-secondary" data-dismiss="modal">BATAL</button>
            </div>
        </div>
    </div>
</div>
<?= form_close() ?>

<div class="modal fade" id="infoModal" tabindex="-1" role="dialog" aria-labelledby="infoLabel" aria-hidden="true">
    <div class="modal-dialog modal-xs" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="infoLabel">Kode error siswa</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <table class="table w-100">
                    <tr>
                        <td class="text-bold">001</td>
                        <td>:</td>
                        <td>Token salah atau token belum digenerate</td>
                    </tr>
                    <tr>
                        <td class="text-bold">002</td>
                        <td>:</td>
                        <td>Harus reset izin</td>
                    </tr>
                    <tr>
                        <td class="text-bold">003</td>
                        <td>:</td>
                        <td>Harus reset waktu</td>
                    </tr>
                    <tr>
                        <td class="text-bold">004</td>
                        <td>:</td>
                        <td>Soal belum dibuat atau belum dipilih</td>
                    </tr>
                    <tr>
                        <td class="text-bold">005</td>
                        <td>:</td>
                        <td>Siswa menggunakan browser yang tidak mendukung</td>
                    </tr>
                    <tr>
                        <td class="text-bold">006</td>
                        <td>:</td>
                        <td>internet down atau error dari database/server</td>
                    </tr>
                </table>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>

<script>
    const ruangs = JSON.parse('<?=json_encode($ruang)?>');
    const arrRuang = JSON.parse('<?=json_encode($ruangs)?>');
    var dnone = '<?= $this->ion_auth->is_admin() ? "" : "d-none" ?>';
    var printBy = '1';
    var url = '';

    var kelas;
    var jadwal, ruang, sesi;

    function terapkanAksi() {
        const $rows = $('#table-status').find('tr'), headers = $rows.splice(0, 2);
        let item = {};
        item ["reset"] = [];
        //item ["id_logs"] = [];
        item ["force"] = [];
        item ["log"] = [];
        item ["ulang"] = [];
        item ["hapus"] = [];
        $rows.each((i, row) => {
            var siswa_id = $(row).attr("data-id");

            const $colReset = $(row).find('.input-reset');
            const $colForce = $(row).find('.input-force');
            const $colUlang = $(row).find('.input-ulang');
            if ($colReset.prop("checked") === true) {
                item ["reset"].push(siswa_id + '0' + jadwal + '1');
                //item ["id_logs"].push(siswa_id+''+jadwal);
            }
            if ($colForce.prop("checked") === true) {
                item ["force"].push(siswa_id + '0' + jadwal);
                item ["log"].push(siswa_id);
            }
            if ($colUlang.prop("checked") === true) {
                item ["ulang"].push(siswa_id);
                item ["hapus"].push(siswa_id + '0' + jadwal);
            }
        });

        var dataSiswa = $('#reset').serialize() + '&jadwal=' + jadwal + "&aksi=" + JSON.stringify(item);
        console.log(dataSiswa);

        var jmlReset = item.reset.length === 0 ? '' : '<b>' + item.reset.length + '</b> siswa akan direset<br>';
        var jmlForce = item.force.length === 0 ? '' : '<b>' + item.force.length + '</b> siswa akan dipaksa selesai<br>';
        var jmlUlang = item.ulang.length === 0 ? '' : '<b>' + item.ulang.length + '</b> siswa akan mengulang ujian';

        if (item.reset.length === 0 && item.force.length === 0 && item.ulang.length === 0) {
            showWarningToast('Silahkan pilih siswa terlebih dulu');
            return;
        }

        swal.fire({
            title: "Terapkan Aksi",
            html: jmlReset + jmlForce + jmlUlang,
            icon: "warning",
            showCancelButton: true,
            confirmButtonColor: "#3085d6",
            cancelButtonColor: "#d33",
            confirmButtonText: "Apply"
        }).then(result => {
            if (result.value) {
                $.ajax({
                    url: base_url + "siswa/applyaction",
                    type: 'POST',
                    data: dataSiswa,
                    success: function (data) {
                        console.log(data);
                        if (printBy === '1') {
                            url = base_url + "cbtstatus/getsiswaruang?ruang=" + ruang + '&sesi=' + sesi + '&jadwal=' + jadwal;
                        } else {
                            url = base_url + "cbtstatus/getsiswakelas?kelas=" + kelas + '&jadwal=' + jadwal;
                        }
                        refreshStatus();
                    }, error: function (xhr, status, error) {
                        console.log(xhr.responseText);
                    }
                });
            }
        });
    }

    function refreshStatus() {
        $('#cari-status-siswa').val('')
        $('#loading').removeClass('d-none');
        setTimeout(function () {
            $.ajax({
                type: "GET",
                url: url,
                success: function (response) {
                    console.log(response);
                    createPreview(response)
                }
            });
        }, 500);
    }

    function createPreview(data) {
        var tbody = '<thead class="alert-light">' +
            '<tr>' +
            '<th rowspan="2" class="text-center align-middle" width="40">No.</th>' +
            '<th rowspan="2" class="text-center align-middle" width="100">No. Peserta</th>' +
            '<th rowspan="2" class="text-center align-middle">Nama</th>' +
            '<th rowspan="2" class="text-center align-middle">Kelas</th>' +
            '<th rowspan="2" class="text-center align-middle">Sesi</th>' +
            '<th rowspan="2" class="text-center align-middle">Ruang</th>' +
            '<th colspan="2" class="text-center align-middle">Status</th>' +
            '<th rowspan="2" class="text-center align-middle ' + dnone + '">Reset<br>Waktu</th>' +
            '<th colspan="3" class="text-center align-middle ' + dnone + '">Aksi</th>' +
            '</tr>' +
            '<tr>' +
            '<th class="text-center align-middle p-1">Mulai</th>' +
            '<th class="text-center align-middle">Durasi</th>' +
            '<th class="text-center align-middle ' + dnone + '">Reset<br>Izin<br><input id="input-reset-all" class="check" type="checkbox"></th>' +
            '<th class="text-center align-middle ' + dnone + '">Paksa<br>Selesai<br><input id="input-force-all" class="check" type="checkbox"></th>' +
            '<th class="text-center align-middle ' + dnone + '">Ulang<br><input id="input-ulang-all" class="check" type="checkbox"></th>' +
            '</tr></thead><tbody>';

        var cntOngoing = 0, cntDone = 0, cntWaiting = 0;
        if (data.siswa.length > 0) {
            for (let i = 0; i < data.siswa.length; i++) {
                var idSiswa = data.siswa[i].id_siswa;
                var durasi = data.durasi[idSiswa].dur != null ? data.durasi[idSiswa].dur.lama_ujian : ' - -';
                var adaWaktu = data.durasi[idSiswa].dur != null ? data.durasi[idSiswa].dur.ada_waktu : true;

                var logging = data.durasi[idSiswa].log;
                var mulai = '- -  :  - -';
                var selesai = '- -  :  - -';
                var reset = null;
                for (let k = 0; k < logging.length; k++) {
                    if (logging[k].log_type === '1') {
                        if (logging[k] != null) {
                            reset = logging[k].reset;
                            var t = logging[k].log_time.split(/[- :]/);
                            mulai = t[3] + ':' + t[4];
                        }
                    } else {
                        if (logging[k] != null) {
                            var ti = logging[k].log_time.split(/[- :]/);
                            selesai = ti[3] + ':' + ti[4];
                        }
                    }
                }

                var belumUjian = data.durasi[idSiswa].dur == null;
                var sudahSelesai = !belumUjian && data.durasi[idSiswa].dur.selesai != null;
                var rowStatus = belumUjian ? 'not-started' : (sudahSelesai ? 'done' : 'ongoing');
                if (rowStatus === 'ongoing') cntOngoing++;
                else if (rowStatus === 'done') cntDone++;
                else cntWaiting++;

                var statusPill = belumUjian
                    ? '<span class="badge badge-secondary ml-1">Belum</span>'
                    : (sudahSelesai
                        ? '<span class="badge badge-success ml-1">Selesai</span>'
                        : '<span class="badge badge-warning ml-1"><i class="fa fa-spinner fa-spin mr-1"></i>Aktif</span>');

                var disabledResetWaktu = !sudahSelesai && !adaWaktu ? '' : 'disabled';
                var disabledReset = !sudahSelesai && reset != null && reset == '0' ? '' : 'disabled';
                var disabledSelesai = !sudahSelesai && !belumUjian ? '' : 'disabled';
                var disabledUlang = belumUjian ? 'disabled' : (sudahSelesai ? '' : 'disabled');

                var sesi = data.siswa[i].kode_sesi;
                var ruang = data.siswa[i].kode_ruang;
                var kelas = data.siswa[i].kode_kelas;

                tbody += '<tr data-id="' + idSiswa + '" data-status="' + rowStatus + '">' +
                    '<td class="text-center align-middle">' + (i + 1) + '</td>' +
                    '<td class="text-center align-middle ui-mono">' + data.siswa[i].nomor_peserta + '</td>' +
                    '<td class="align-middle font-weight-bold">' + data.siswa[i].nama + '</td>' +
                    '<td class="text-center align-middle"><span class="badge badge-light border">' + kelas + '</span></td>' +
                    '<td class="text-center align-middle">' + sesi + '</td>' +
                    '<td class="text-center align-middle">' + ruang + '</td>' +
                    '<td class="text-center align-middle ui-mono">' + mulai + '</td>' +
                    '<td class="text-center align-middle ui-mono">' + durasi + ' ' + statusPill + '</td>' +
                    '<td class="text-center align-middle '+dnone+'">' +
                    '	<button type="button" class="btn btn-default btn-sm" ' +
                    'data-siswa="' + idSiswa + '" data-jadwal="' + data.info.id_jadwal + '" ' +
                    'data-toggle="modal" data-target="#resetModal" ' + disabledReset + '><i class="fa fa-refresh"></i></button>' +
                    '</td>' +
                    '<td class="text-center text-success align-middle ' + dnone + '">' +
                    '<input class="check input-reset" type="checkbox" ' + disabledReset + '>' +
                    '</td>' +
                    '<td class="text-center text-danger align-middle ' + dnone + '">' +
                    '<input class="check input-force" type="checkbox" ' + disabledSelesai + '>' +
                    '</td>' +
                    '<td class="text-center text-danger align-middle ' + dnone + '">' +
                    '<input class="check input-ulang" type="checkbox" ' + disabledUlang + '>' +
                    '</td>' +
                    '</tr>';
            }
        } else {
            tbody += '<tr><td colspan="12" class="text-center">Tidak ada siswa tergabung disini!</td></tr>'
        }

        tbody += '</tbody>';
        $('#table-status').html(tbody);
        $('#kpi-total').text(data.siswa.length);
        $('#kpi-ongoing').text(cntOngoing);
        $('#kpi-done').text(cntDone);
        $('#kpi-waiting').text(cntWaiting);
        $('#status-kpi-strip .ui-status-kpi-btn').removeClass('is-active');
        $('#status-kpi-strip .ui-status-kpi-btn[data-status-filter="all"]').addClass('is-active');
        $('#info').removeClass('d-none');

        var totalSoalInfo = parseInt(data.info.tampil_pg) + parseInt(data.info.tampil_kompleks) +
            parseInt(data.info.tampil_jodohkan) + parseInt(data.info.tampil_isian) +
            parseInt(data.info.tampil_esai);
        var infoJadwal = '<div class="d-flex flex-wrap align-items-center" style="gap: 0.75rem 1.25rem;">' +
            '<span><i class="fas fa-book mr-1"></i> Mapel: <b>' + data.info.nama_mapel + '</b></span>' +
            '<span><i class="fas fa-user-tie mr-1"></i> Guru: <b>' + data.info.nama_guru + '</b></span>' +
            '<span><i class="fas fa-tag mr-1"></i> Jenis: <b>' + data.info.kode_jenis + '</b></span>' +
            '<span><i class="fas fa-list-ol mr-1"></i> Jml. Soal: <b>' + totalSoalInfo + '</b></span>' +
            '</div>';

        $('#info-ujian').html(infoJadwal);
        $('#loading').addClass('d-none');

        $("#input-reset-all").on("click", function () {
            if (this.checked) {
                $(".input-reset").each(function () {
                    if (!$(this).prop('disabled')) {
                        this.checked = true;
                    }
                    $("#input-reset-all").prop("checked", true);
                });
            } else {
                $(".input-reset").each(function () {
                    if (!$(this).prop('disabled')) {
                        this.checked = false;
                    }
                    $("#input-reset-all").prop("checked", false);
                });
            }
        });

        $("#input-force-all").on("click", function () {
            if (this.checked) {
                $(".input-force").each(function () {
                    if (!$(this).prop('disabled')) {
                        this.checked = true;
                    }
                    $("#input-force-all").prop("checked", true);
                });
            } else {
                $(".input-force").each(function () {
                    if (!$(this).prop('disabled')) {
                        this.checked = false;
                    }
                    $("#input-force-all").prop("checked", false);
                });
            }
        });

        $("#input-ulang-all").on("click", function () {
            if (this.checked) {
                $(".input-ulang").each(function () {
                    if (!$(this).prop('disabled')) {
                        this.checked = true;
                    }
                    $("#input-ulang-all").prop("checked", true);
                });
            } else {
                $(".input-ulang").each(function () {
                    if (!$(this).prop('disabled')) {
                        this.checked = false;
                    }
                    $("#input-ulang-all").prop("checked", false);
                });
            }
        });

        function applyStatusFilter() {
            var activeBtn = $('#status-kpi-strip .ui-status-kpi-btn.is-active');
            var filter = activeBtn.length ? activeBtn.data('status-filter') : 'all';
            var q = ($('#cari-status-siswa').val() || '').trim().toLowerCase();
            $('#table-status tbody tr[data-id]').each(function () {
                var st = $(this).attr('data-status') || '';
                var txt = $(this).text().toLowerCase();
                $(this).toggle((filter === 'all' || st === filter) && (!q || txt.indexOf(q) !== -1));
            });
        }
        window.applyStatusFilter = applyStatusFilter;
        applyStatusFilter();
    }

    function getDetailJadwal(idJadwal) {
        $.ajax({
            type: "GET",
            url: base_url + "cbtstatus/getjadwalujianbyjadwal?id_jadwal=" + idJadwal,
            cache: false,
            success: function (response) {
                console.log(response);
                var selKelas = $('#kelas');
                selKelas.html('');
                selKelas.append('<option value="">Pilih Kelas</option>');
                $.each(response, function (k, v) {
                    if (v != null) {
                        selKelas.append('<option value="' + k + '">' + v + '</option>');
                    }
                });
            }
        });
    }

    $(document).ready(function () {
        ajaxcsrf();

        var opsiPrintBy = $("#printby");
        var opsiJadwal = $("#jadwal");
        var opsiRuang = $("#ruang");
        var opsiSesi = $("#sesi");
        var opsiKelas = $("#kelas");

        opsiJadwal.prepend("<option value='' selected='selected'>Pilih Jadwal</option>");
        opsiRuang.prepend("<option value='' selected='selected'>Pilih Ruang</option>");
        opsiSesi.prepend("<option value='' selected='selected'>Pilih Sesi</option>");
        opsiKelas.prepend("<option value='' selected='selected'>Pilih Kelas</option>");

        function loadSiswaRuang(ruang, sesi, jadwal) {
            var empty = ruang === '' || sesi === '' || jadwal === '';
            if (!empty) {
                url = base_url + "cbtstatus/getsiswaruang?ruang=" + ruang + '&sesi=' + sesi + '&jadwal=' + jadwal;
                refreshStatus();
            } else {
                console.log('empty')
            }
        }

        function loadSiswaKelas(kelas, jadwal) {
            var empty = kelas === '' || jadwal === '';
            if (!empty) {
                url = base_url + "cbtstatus/getsiswakelas?kelas=" + kelas + '&jadwal=' + jadwal;
                refreshStatus();
            } else {
                console.log('empty')
            }
        }

        opsiPrintBy.change(function () {
            printBy = $(this).val();
            if (printBy === '1') {
                $('#by-kelas').addClass('d-none');
                $('.by-ruang').removeClass('d-none');
                if (ruang && sesi && jadwal) loadSiswaRuang(ruang, sesi, jadwal)
            } else {
                $('#by-kelas').removeClass('d-none');
                $('.by-ruang').addClass('d-none');
                if (kelas && jadwal) loadSiswaKelas(kelas, jadwal)
            }
        });

        opsiJadwal.change(function () {
            getDetailJadwal($(this).val());
            opsiRuang.html("<option value='' selected='selected'>Pilih Ruang</option>");
            if ($(this).val()) {
                $.each(arrRuang, function (k, v) {
                    opsiRuang.append("<option value='"+k+"'>"+ruangs[k]+"</option>");
                })
            }
        });

        opsiKelas.change(function () {
            kelas = $(this).val();
            jadwal = opsiJadwal.val();
            loadSiswaKelas(kelas, jadwal)
        });

        opsiRuang.change(function () {
            opsiSesi.html("<option value='' selected='selected'>Pilih Sesi</option>");
            if ($(this).val()) {
                $.each(arrRuang[$(this).val()], function (k, v) {
                    opsiSesi.append("<option value='"+k+"'>"+v.nama_sesi+"</option>");
                })
            }
        });

        opsiSesi.change(function () {
            sesi = $(this).val();
            ruang = opsiRuang.val();
            jadwal = opsiJadwal.val();
            loadSiswaRuang(ruang, $(this).val(), jadwal)
        })

        var idSiswa = '';
        var idJadwal = '';
        $('#resetModal').on('show.bs.modal', function (e) {
            idSiswa = $(e.relatedTarget).data('siswa');
            idJadwal = $(e.relatedTarget).data('jadwal');

            console.log('siswa:' + idSiswa, 'jadwal:' + idJadwal);
        });

        $('#reset').on('submit', function (e) {
            e.preventDefault();
            e.stopImmediatePropagation();

            $('#resetModal').modal('hide').data('bs.modal', null);
            $('#resetModal').on('hidden', function () {
                $(this).data('modal', null);
            });

            $.ajax({
                url: base_url + "siswa/resettimer",
                type: 'POST',
                data: $(this).serialize() + '&id_durasi=' + idSiswa + '0' + idJadwal,
                success: function (data) {
                    console.log(data.status);
                    if (data.status) refreshStatus();
                    else showDangerToast('tidak bisa mereset waktu');
                }, error: function (xhr, status, error) {
                    console.log('error');
                }
            });
        });

        opsiKelas.select2({theme: 'bootstrap4'});
        opsiRuang.select2({theme: 'bootstrap4'});
        opsiSesi.select2({theme: 'bootstrap4'});
        opsiJadwal.select2({theme: 'bootstrap4'});

        // Live Proktor status KPI quick filter
        $('#status-kpi-strip').on('click', '.ui-status-kpi-btn', function () {
            var filter = $(this).data('status-filter');
            $('#status-kpi-strip .ui-status-kpi-btn').removeClass('is-active');
            $(this).addClass('is-active');
            var q = ($('#cari-status-siswa').val() || '').trim().toLowerCase();
            $('#table-status tbody tr[data-id]').each(function () {
                var st = $(this).attr('data-status') || '';
                var txt = $(this).text().toLowerCase();
                var okStatus = (filter === 'all' || st === filter);
                var okText = (!q || txt.indexOf(q) !== -1);
                $(this).toggle(okStatus && okText);
            });
        });
        $('#cari-status-siswa').on('input', function () {
            var activeBtn = $('#status-kpi-strip .ui-status-kpi-btn.is-active');
            var filter = activeBtn.length ? activeBtn.data('status-filter') : 'all';
            var q = ($(this).val() || '').trim().toLowerCase();
            $('#table-status tbody tr[data-id]').each(function () {
                var st = $(this).attr('data-status') || '';
                var txt = $(this).text().toLowerCase();
                $(this).toggle((filter === 'all' || st === filter) && (!q || txt.indexOf(q) !== -1));
            });
        });
        $('#btn-copy-status-token').on('click', function () {
            var val = ($('#token-input').val() || '').trim();
            if (!val) return;
            var btn = this;
            var done = function () {
                var old = btn.innerHTML;
                btn.innerHTML = '<i class="fas fa-check"></i> <span>Tersalin</span>';
                setTimeout(function () { btn.innerHTML = old; }, 1400);
            };
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(val).then(done).catch(function () {});
            } else {
                $('#token-input').select();
                try { document.execCommand('copy'); done(); } catch (e) {}
            }
        });

    });

</script>
