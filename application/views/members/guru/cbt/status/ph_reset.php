<style>
    @keyframes ph-reset-enter {
        from { opacity: 0; transform: translateY(0.25rem); }
        to { opacity: 1; transform: translateY(0); }
    }
    .ph-reset-card { animation: ph-reset-enter 180ms ease-out; }
    .ph-reset-dialog {
        border: 0;
        border-radius: 0.5rem;
        box-shadow: 0 1rem 3rem rgba(0, 0, 0, 0.2);
        max-width: calc(100vw - 2rem);
        padding: 1.25rem;
        width: 28rem;
    }
    .ph-reset-dialog::backdrop { background: rgba(0, 0, 0, 0.45); }
    .ph-reset-dialog[open] { display: block; }
    .ph-reset-dialog:modal { overscroll-behavior: contain; }
    .ph-reset-dialog::backdrop { overflow: hidden; overscroll-behavior: contain; }
    @media (prefers-reduced-motion: reduce) {
        .ph-reset-card { animation: none; }
    }
</style>

<div class="content-wrapper bg-white">
    <section class="content-header">
        <div class="container-fluid">
            <h1><?= htmlspecialchars($judul, ENT_QUOTES, 'UTF-8') ?></h1>
        </div>
    </section>

    <section class="content">
        <div class="container-fluid">
            <div class="card card-default my-shadow mb-4 ph-reset-card">
                <div class="card-header">
                    <h6 class="card-title"><?= htmlspecialchars($subjudul, ENT_QUOTES, 'UTF-8') ?></h6>
                </div>
                <div class="card-body">
                    <p class="text-muted">
                        Hanya jadwal PH yang menjadi tanggung jawab Anda yang ditampilkan. Siswa diambil dari kelas
                        jadwal, tanpa memerlukan alokasi ruang atau sesi.
                    </p>

                    <form method="get" action="<?= htmlspecialchars(base_url('cbtstatusph'), ENT_QUOTES, 'UTF-8') ?>"
                          class="form-inline mb-4">
                        <label for="ph-jadwal" class="mr-2">Jadwal PH</label>
                        <select id="ph-jadwal" name="jadwal" class="form-control mr-2" required>
                            <option value="">Pilih jadwal</option>
                            <?php foreach ($schedules as $schedule): ?>
                                <?php
                                $scheduleLabel = $schedule->bank_kode . ' - ' . $schedule->nama_mapel
                                    . ' (' . $schedule->tgl_mulai . ')';
                                ?>
                                <option value="<?= (int) $schedule->id_jadwal ?>"
                                    <?= $selectedSchedule && (int) $selectedSchedule->id_jadwal === (int) $schedule->id_jadwal ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($scheduleLabel, ENT_QUOTES, 'UTF-8') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <button type="submit" class="btn btn-primary">Tampilkan Siswa</button>
                    </form>

                    <?php if (!$schedules): ?>
                        <div class="alert alert-info" role="status">Belum ada jadwal PH yang menjadi tanggung jawab Anda.</div>
                    <?php elseif (!$selectedSchedule): ?>
                        <div class="alert alert-info" role="status">Pilih jadwal PH untuk melihat siswa dan mengelola reset.</div>
                    <?php else: ?>
                        <div id="ph-reset-message" class="mb-3" role="status" aria-live="polite"></div>
                        <?php if (!$students): ?>
                            <div class="alert alert-info" role="status">Belum ada siswa pada kelas jadwal PH ini.</div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-bordered table-striped">
                                    <thead>
                                    <tr>
                                        <th class="text-center">No.</th>
                                        <th>Nama Siswa</th>
                                        <th class="text-center">NIS</th>
                                        <th>Kelas</th>
                                        <th>Status Ujian</th>
                                        <th class="text-center">Reset Izin</th>
                                        <th class="text-center">Reset Waktu</th>
                                    </tr>
                                    </thead>
                                    <tbody>
                                    <?php foreach ($students as $index => $student): ?>
                                        <tr>
                                            <td class="text-center"><?= $index + 1 ?></td>
                                            <td><?= htmlspecialchars($student->nama, ENT_QUOTES, 'UTF-8') ?></td>
                                            <td class="text-center"><?= htmlspecialchars((string) $student->nis, ENT_QUOTES, 'UTF-8') ?></td>
                                            <td><?= htmlspecialchars((string) $student->nama_kelas, ENT_QUOTES, 'UTF-8') ?></td>
                                            <td>
                                                <?= $student->has_log || $student->has_duration
                                                    ? 'Ada aktivitas ujian'
                                                    : 'Belum ada aktivitas' ?>
                                            </td>
                                            <td class="text-center">
                                                <button type="button" class="btn btn-outline-success btn-sm js-ph-reset"
                                                    data-reset-kind="izin"
                                                    data-jadwal="<?= (int) $selectedSchedule->id_jadwal ?>"
                                                    data-siswa="<?= (int) $student->id_siswa ?>"
                                                    data-nama="<?= htmlspecialchars($student->nama, ENT_QUOTES, 'UTF-8') ?>"
                                                    <?= $student->can_reset_izin ? '' : 'disabled' ?>>
                                                    Reset Izin
                                                </button>
                                            </td>
                                            <td class="text-center">
                                                <button type="button" class="btn btn-outline-warning btn-sm js-ph-reset"
                                                    data-reset-kind="waktu"
                                                    data-jadwal="<?= (int) $selectedSchedule->id_jadwal ?>"
                                                    data-siswa="<?= (int) $student->id_siswa ?>"
                                                    data-nama="<?= htmlspecialchars($student->nama, ENT_QUOTES, 'UTF-8') ?>"
                                                    <?= $student->can_reset_time ? '' : 'disabled' ?>>
                                                    Reset Waktu
                                                </button>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </section>
</div>

<dialog id="ph-reset-confirm" class="ph-reset-dialog" aria-labelledby="ph-reset-title"
        aria-describedby="ph-reset-description">
    <form method="dialog">
        <h2 id="ph-reset-title" class="h5">Konfirmasi Reset</h2>
        <p id="ph-reset-description"></p>
        <fieldset id="ph-reset-time-options" class="form-group" hidden>
            <legend class="h6">Pilih cara reset waktu</legend>
            <div class="custom-control custom-radio">
                <input class="custom-control-input" type="radio" name="reset" id="ph-reset-from-start" value="1">
                <label class="custom-control-label" for="ph-reset-from-start">Reset waktu dari awal</label>
            </div>
            <div class="custom-control custom-radio">
                <input class="custom-control-input" type="radio" name="reset" id="ph-reset-remaining" value="2">
                <label class="custom-control-label" for="ph-reset-remaining">Lanjutkan sisa waktu</label>
            </div>
        </fieldset>
        <div class="d-flex justify-content-end">
            <button type="submit" class="btn btn-secondary mr-2" value="cancel" autofocus>Batalkan</button>
            <button id="ph-reset-confirm-button" type="submit" class="btn btn-danger" value="confirm">Ya, reset</button>
        </div>
    </form>
</dialog>

<script>
    $(function () {
        ajaxcsrf();

        const dialog = document.getElementById('ph-reset-confirm');
        const dialogDescription = document.getElementById('ph-reset-description');
        const timeOptions = document.getElementById('ph-reset-time-options');
        const confirmButton = document.getElementById('ph-reset-confirm-button');
        const message = document.getElementById('ph-reset-message');
        const endpoint = <?= json_encode(base_url('cbtstatusph'), JSON_UNESCAPED_SLASHES) ?>;
        let pendingReset = null;

        $('.js-ph-reset').on('click', function () {
            pendingReset = {
                kind: this.dataset.resetKind,
                jadwalId: this.dataset.jadwal,
                siswaId: this.dataset.siswa,
                nama: this.dataset.nama
            };

            const isTimeReset = pendingReset.kind === 'waktu';
            dialog.querySelector('#ph-reset-title').textContent = isTimeReset ? 'Reset Waktu PH' : 'Reset Izin PH';
            dialogDescription.textContent = isTimeReset
                ? 'Pilih tindakan waktu untuk ' + pendingReset.nama + '.'
                : 'Reset izin perangkat untuk ' + pendingReset.nama + '?';
            timeOptions.hidden = !isTimeReset;
            timeOptions.querySelectorAll('input[name="reset"]').forEach(function (radio) {
                radio.checked = false;
            });
            confirmButton.disabled = isTimeReset;
            dialog.showModal();
        });

        timeOptions.addEventListener('change', function () {
            confirmButton.disabled = !timeOptions.querySelector('input[name="reset"]:checked');
        });

        dialog.addEventListener('close', function () {
            const action = dialog.returnValue;
            dialog.returnValue = '';

            if (action !== 'confirm' || !pendingReset) {
                pendingReset = null;
                return;
            }

            const reset = pendingReset.kind === 'waktu'
                ? timeOptions.querySelector('input[name="reset"]:checked').value
                : null;
            const actionUrl = pendingReset.kind === 'waktu' ? '/reset_waktu' : '/reset_izin';

            $.ajax({
                url: endpoint + actionUrl,
                type: 'POST',
                dataType: 'json',
                data: {
                    id_jadwal: pendingReset.jadwalId,
                    id_siswa: pendingReset.siswaId,
                    reset: reset
                },
                success: function (response) {
                    if (!response.status) {
                        message.className = 'alert alert-danger';
                        message.textContent = response.message || 'Reset tidak berhasil.';
                        return;
                    }

                    message.className = 'alert alert-success';
                    message.textContent = response.message;
                    window.setTimeout(function () {
                        window.location.reload();
                    }, 500);
                },
                error: function (xhr) {
                    let response = xhr.responseJSON;
                    if (!response && xhr.responseText) {
                        try {
                            response = JSON.parse(xhr.responseText);
                        } catch (error) {
                            response = null;
                        }
                    }

                    message.className = 'alert alert-danger';
                    message.textContent = response && response.message
                        ? response.message
                        : 'Reset gagal diproses (HTTP ' + xhr.status + ').';
                }
            });
            pendingReset = null;
        });
    });
</script>
