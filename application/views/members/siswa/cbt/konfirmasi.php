<?php
/**
 * Created by IntelliJ IDEA.
 * User: multazam
 * Date: 23/08/20
 * Time: 23:18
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

            <div class="container-fluid h-100">
                <div class="row h-100 justify-content-center">
                    <div class="col-md-8 col-lg-6">
                        <div class="card card-primary my-shadow">
                            <div class="card-body">
                                <?php
                                if ($support && $valid) : ?>
                                    <div class="text-center mb-3">
                                        <span class="badge mb-2" style="background: var(--ui-accent-soft); color: var(--ui-accent); font-weight: 700; padding: 0.3rem 0.75rem; border-radius: 999px;">
                                            <?= $bank->kode_jenis . ' • ' . $bank->tahun . ' • ' . $bank->smt ?>
                                        </span>
                                        <h3 class="font-weight-bold mb-0" style="font-size: 1.35rem;">Konfirmasi Peserta Ujian</h3>
                                        <p class="text-muted small mb-0 mt-1">Periksa detail ujian berikut sebelum menekan tombol Mulai.</p>
                                    </div>
                                    <?php
                                    $jk = json_decode(json_encode($bank->bank_kelas));
                                    $jumlahKelas = json_decode(json_encode(unserialize($jk ?? '')));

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
                                    $totalSoal = $bank->tampil_pg + $bank->tampil_kompleks + $bank->tampil_jodohkan + $bank->tampil_isian + $bank->tampil_esai;
                                    ?>
                                    <?= form_open('', array('id' => 'konfir')) ?>
                                    <input type="hidden" name="siswa" value="<?= $siswa->id_siswa ?>">
                                    <input type="hidden" name="jadwal" value="<?= $bank->id_jadwal ?>">
                                    <input type="hidden" name="bank" value="<?= $bank->id_bank ?>">

                                    <div class="cbt-info-grid mb-3">
                                        <div class="cbt-info-item" style="grid-column: span 2;">
                                            <div class="cbt-info-item-label">Mata Pelajaran</div>
                                            <div class="cbt-info-item-value" style="font-family: var(--ui-font-sans);"><?= $bank->nama_mapel ?></div>
                                        </div>
                                        <div class="cbt-info-item">
                                            <div class="cbt-info-item-label">Durasi</div>
                                            <div class="cbt-info-item-value"><?= $bank->durasi_ujian ?> Menit</div>
                                        </div>
                                        <div class="cbt-info-item">
                                            <div class="cbt-info-item-label">Jumlah Soal</div>
                                            <div class="cbt-info-item-value"><?= $totalSoal ?> Soal</div>
                                        </div>
                                        <div class="cbt-info-item" style="grid-column: span 2;">
                                            <div class="cbt-info-item-label">Kelas</div>
                                            <div class="cbt-info-item-value" style="font-family: var(--ui-font-sans); font-size: 0.84rem;"><?= $kelasbank ?></div>
                                        </div>
                                    </div>

                                    <?php if ($bank->token === '1') : ?>
                                        <div class="mb-3">
                                            <label for="input-token" class="font-weight-bold d-block text-center mb-2" style="color: var(--ui-accent); font-size: 0.85rem;">
                                                <i class="fas fa-key mr-1"></i>Masukkan Token Ujian
                                            </label>
                                            <input type="text" id="input-token" class="form-control ui-token-input" name="token" placeholder="TOKEN" autocomplete="off" autocapitalize="characters"/>
                                        </div>
                                    <?php endif; ?>

                                    <div class="alert alert-default-info mb-3" style="font-size: 0.86rem;">
                                        <div class="font-weight-bold mb-1"><i class="fas fa-user-shield mr-1"></i>Pengawas Ujian:</div>
                                        <ul class="pl-3 mb-0">
                                            <?php foreach ($pengawas as $pws) :?>
                                                <li><?= $pws->nama_guru ?></li>
                                            <?php endforeach; ?>
                                        </ul>
                                    </div>

                                    <button id="load-soal" type="submit" class="btn btn-accent btn-lg btn-block" data-toggle="tooltip" title="MULAI">
                                        <i class="fas fa-play-circle"></i> MULAI UJIAN
                                    </button>
                                    <?= form_close(); ?>

                                <?php elseif (!$valid) : ?>
                                    <div class="alert alert-default-danger text-center p-3 mb-3">
                                        <h4 class="font-weight-bold"><i class="icon fas fa-ban"></i> Ujian Dibatasi</h4>
                                        <div>Anda keluar dari halaman ujian. Ujian tidak bisa dilanjutkan sebelum mendapat <b>Reset Izin</b> dari proktor/guru.</div>
                                    </div>
                                    <button type="button" onclick="window.location.reload();" class="btn btn-primary btn-block mb-2">
                                        <i class="fas fa-sync-alt mr-1"></i> Cek Status / Lanjutkan Ujian
                                    </button>
                                    <a href="<?= base_url('siswa/cbt') ?>" class="btn btn-default btn-block mb-2">
                                        <i class="fas fa-arrow-left mr-1"></i> Kembali ke Daftar Ujian
                                    </a>
                                    <p class="text-center text-muted small mb-0">Akun Anda tetap login — cukup tekan tombol di atas setelah diizinkan oleh proktor/guru.</p>
                                <?php elseif (!$support): ?>
                                    <div class="alert alert-default-danger text-center p-3 mb-0">
                                        <h4 class="font-weight-bold"><i class="icon fas fa-ban"></i> Browser Tidak Didukung</h4>
                                        <div>Silakan gunakan Google Chrome atau Mozilla Firefox versi terbaru.</div>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>
</div>

<script src="<?= base_url() ?>/assets/app/js/redirect.js"></script>
<script>
    $('#konfir').submit(function (e) {
        e.stopPropagation();
        e.preventDefault();

        swal.fire({
            title: "Membuka Soal",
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
        console.log($(this).serialize());
        var jadwal = $(this).find('input[name="jadwal"]').val();
        $.ajax({
            type: 'POST',
            url: base_url + 'siswa/validasisiswa',
            data: $(this).serialize(),
            success: function (data) {
                console.log(data);
                // jika menggunakan token, cek token
                if (data.token === true) {
                    // token ok
                    // cek browser dulu
                    if (data.support === false) {
                        // browser tidak support
                        // siswa stop disini
                        swal.fire({
                            "title": "Error",
                            "html": "Browser tidak mendukung!<br>Gunakan browser Chrome, atau Mozilla<br>005",
                            "icon": "error"
                        });
                    } else {
                        // browser OK
                        // cek izin ujian
                        if (data.izinkan === true) {
                            // diizinkan
                            // cek sisa waktu
                            if (data.ada_waktu === true) {
                                // masih ada waktu
                                // cek apakah ada soal?
                                if (data.jml_soal > 0) {
                                    // ada soal
                                    // siswa masuk halaman ujian
                                    window.location.href = base_url + 'siswa/penilaian/' + jadwal;
                                } else {
                                    // soal belum dibuat
                                    swal.fire({
                                        "title": "Error",
                                        "html": "Tidak ada soal ujian<br>Hubungi proktor<br>004",
                                        "icon": "error"
                                    });
                                }
                            } else {
                                // siswa logout ditengah ujian dan tidak melanjutkan sampai waktu ujian habis
                                // admin harus reset waktu
                                swal.fire({
                                    "title": "Error",
                                    "html": data.warn.msg + "<br>Hubungi proktor<br>003",
                                    "icon": "error"
                                });
                            }
                        } else {
                            // ditengah ujian, siswa ganti hape/komputer
                            // siswa tidak diizinkan ujian
                            // admin perlu reset izin
                            swal.fire({
                                "title": "Error",
                                "html": "Anda sedang mengerjakan ujian di perangkat lain<br>Hubungi proktor<br>002",
                                "icon": "error"
                            });
                        }
                    }
                } else {
                    // token salah, atau token tidak dibuat oleh admin
                    swal.fire({
                        "title": "Error",
                        "html": "TOKEN salah!<br>Hubungi proktor<br>001",
                        "icon": "error"
                    });
                }
            }, error: function (xhr, error, status) {
                swal.fire({
                    "title": "Error",
                    "html": "Coba kembali ke beranda, lalu ulangi lagi<br>006",
                    "icon": "error"
                });
                console.log(xhr.responseText);
            }
        });
    });

    console.log('mnt', getMinutes('2023-01-30 11:30:30'));

    function getMinutes(d) {
        var startTime = new Date(d);
        var endTime = new Date();
        endTime.setHours(endTime.getHours() - startTime.getHours());
        endTime.setMinutes(endTime.getMinutes() - startTime.getMinutes());
        endTime.setSeconds(endTime.getSeconds() - startTime.getSeconds());

        return {h: endTime.getHours(), m: endTime.getMinutes(), s: endTime.getSeconds()}
    }

</script>
