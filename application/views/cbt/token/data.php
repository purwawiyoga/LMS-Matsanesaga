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
                    <button id="generate" onclick="simpanToken()" class="btn btn-primary btn-sm">
                        <i class="fas fa-sync-alt"></i> Generate Token Baru
                    </button>
                </div>
            </div>
        </div>
    </section>

    <section class="content">
        <div class="container-fluid">
            <div class="row">
                <div class="col-12 col-lg-7 mb-3 mb-lg-0">
                    <div class="ui-token-hero h-100" id="card-view">
                        <span class="ed-token-badge"><i class="fas fa-shield-alt"></i> Token Ujian Aktif</span>
                        <h1 id="token-view" class="ui-token-hero-code"><?= $token->token ?></h1>
                        <div id="info-interval" class="ui-token-hero-timer d-none">
                            <i class="far fa-clock"></i>
                            <span>Berganti otomatis dalam <b id="interval" class="ui-mono">-- : -- : --</b></span>
                        </div>
                        <div class="d-flex flex-wrap justify-content-center mt-2" style="gap: 0.55rem;">
                            <button type="button" class="btn btn-default btn-sm js-copy-token" style="border-radius: 999px; padding: 0.45rem 1rem;">
                                <i class="far fa-copy"></i> <span>Salin Token</span>
                            </button>
                            <button type="button" id="btn-token-projector" class="btn btn-primary btn-sm" style="border-radius: 999px; padding: 0.45rem 1rem;">
                                <i class="fas fa-expand"></i> <span>Mode Proyektor</span>
                            </button>
                            <button type="button" onclick="simpanToken()" class="btn btn-accent btn-sm" style="border-radius: 999px; padding: 0.45rem 1rem;">
                                <i class="fas fa-random"></i> <span>Acak Baru</span>
                            </button>
                        </div>
                    </div>
                </div>

                <div class="col-12 col-lg-5">
                    <div class="card my-shadow h-100 mb-0" id="card-set">
                        <div class="card-header">
                            <h6 class="card-title d-flex align-items-center" style="gap: 0.55rem;">
                                <span class="ui-card-icon tone-accent"><i class="fas fa-sliders-h"></i></span>
                                <span><?= $subjudul ?></span>
                            </h6>
                        </div>
                        <div class="card-body d-flex flex-column justify-content-between">
                            <div>
                                <div class="row">
                                    <div class="col-6">
                                        <div class="form-group">
                                            <label class="font-weight-bold small text-muted">Otomatis?</label>
                                            <?php
                                            $arrVal = ["TIDAK", "YA"];
                                            echo form_dropdown(
                                                'auto',
                                                $arrVal,
                                                $token->auto,
                                                'id="auto" class="form-control"'
                                            ); ?>
                                        </div>
                                    </div>
                                    <div class="col-6">
                                        <div class="form-group">
                                            <label class="font-weight-bold small text-muted">Interval (menit)</label>
                                            <input id="jarak" type="number" class="form-control ui-mono" name="jarak"
                                                   value="<?= $token->jarak ?>" <?= $token->auto == '0' ? 'disabled="disabled"' : '' ?>>
                                        </div>
                                    </div>
                                </div>
                                <button type="button" class="btn btn-primary btn-block mt-1" onclick="simpanToken()">
                                    <i class="fas fa-save"></i> Simpan Pengaturan Token
                                </button>
                            </div>

                            <div class="mt-3 pt-3" style="border-top: 1px dashed var(--ui-border);">
                                <button class="ui-help-toggle" type="button" data-toggle="collapse" data-target="#tokenHelpCollapse" aria-expanded="false" aria-controls="tokenHelpCollapse">
                                    <i class="fas fa-info-circle"></i> Panduan Token
                                </button>
                                <div class="collapse mt-2" id="tokenHelpCollapse">
                                    <div class="alert alert-default-success small mb-0">
                                        <ul class="pl-3 mb-0">
                                            <li>Setelah mengklik <b>Generate Token Baru</b>, beri tahu pengawas/guru lain agar me-refresh token.</li>
                                            <li>Token berganti otomatis jika <b>Otomatis: YA</b> dan ada jadwal ujian hari ini.</li>
                                            <li>Gunakan <b>Mode Proyektor</b> untuk menampilkan token layar penuh di ruang ujian.</li>
                                        </ul>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>
</div>

<!-- Fullscreen Projector Overlay -->
<div id="tokenProjectorOverlay" class="ui-projector-overlay d-none" role="dialog" aria-modal="true" aria-label="Layar Proyektor Token Ujian">
    <button type="button" id="btn-close-projector" class="ui-projector-close">
        <i class="fas fa-times mr-1"></i> Tutup (ESC)
    </button>
    <div class="ed-royal-kicker mb-2">
        <span class="ed-live-dot"></span>
        <span>TOKEN UJIAN CBT &bull; <?= html_escape($setting->nama_aplikasi ?? 'GarudaCBT') ?></span>
    </div>
    <div id="projector-token-value" class="ui-projector-code"><?= $token->token ?></div>
    <div id="projector-timer-wrap" class="ui-projector-timer d-none">
        <i class="far fa-clock mr-2"></i> Berganti dalam <span id="projector-timer-value">-- : -- : --</span>
    </div>
</div>

<script>
    function simpanToken() {
        var auto = $('#auto').val();
        var jarak = $('#jarak').val();
        if (auto == '1' && jarak == '0') {
            swal.fire({
                title: "Ups!",
                text: "Interval menit harus diisi",
                icon: "warning"
            });
        } else {
            globalToken.auto = $('#auto').val();
            globalToken.jarak = $('#jarak').val();
            forceGenerate = 1;
            generateToken();
        }
    }

    function syncProjectorToken() {
        var tEl = document.getElementById('token-view');
        var iEl = document.getElementById('interval');
        var infoEl = document.getElementById('info-interval');
        var pToken = document.getElementById('projector-token-value');
        var pWrap = document.getElementById('projector-timer-wrap');
        var pTime = document.getElementById('projector-timer-value');
        if (tEl && pToken) pToken.textContent = (tEl.textContent || '').trim();
        if (iEl && pTime && pWrap && infoEl) {
            pTime.textContent = (iEl.textContent || '-- : -- : --').trim();
            pWrap.classList.toggle('d-none', infoEl.classList.contains('d-none'));
        }
    }

    $(document).ready(function () {
        $('#auto').on('change', function () {
            var idAuto = $(this).val();
            $('#jarak').attr('disabled', idAuto == '0');
        });

        var overlay = document.getElementById('tokenProjectorOverlay');
        $('#btn-token-projector').on('click', function () {
            syncProjectorToken();
            overlay.classList.remove('d-none');
            document.body.style.overflow = 'hidden';
        });
        function closeProjector() {
            overlay.classList.add('d-none');
            document.body.style.overflow = '';
        }
        $('#btn-close-projector').on('click', closeProjector);
        $(document).on('keydown', function (e) {
            if (e.key === 'Escape' && !overlay.classList.contains('d-none')) {
                closeProjector();
            }
        });

        if (window.MutationObserver) {
            var observer = new MutationObserver(syncProjectorToken);
            var tokenNode = document.getElementById('token-view');
            var intervalNode = document.getElementById('interval');
            var infoNode = document.getElementById('info-interval');
            if (tokenNode) observer.observe(tokenNode, { childList: true, characterData: true, subtree: true });
            if (intervalNode) observer.observe(intervalNode, { childList: true, characterData: true, subtree: true });
            if (infoNode) observer.observe(infoNode, { attributes: true, attributeFilter: ['class'] });
        }
    });
</script>
