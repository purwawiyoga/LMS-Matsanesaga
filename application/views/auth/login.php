<?php
$logo_app = $setting->logo_kanan == null ? base_url() . 'assets/img/favicon.png' : base_url() . $setting->logo_kanan;
?>
<div class="login-shell">
    <div class="login-theme-float">
        <button type="button" class="btn-theme-toggle js-theme-toggle" aria-label="Ganti Tema" aria-pressed="false">
            <span class="icon-moon"><i class="fas fa-moon"></i></span>
            <span class="icon-sun"><i class="fas fa-sun"></i></span>
        </button>
    </div>

    <div class="login-frame">
        <aside class="login-showcase" aria-label="Tentang Aplikasi">
            <div class="login-brand-row">
                <div class="login-logo-wrap">
                    <img src="<?= $logo_app ?>" alt="Logo <?= html_escape($setting->nama_aplikasi) ?>">
                </div>
                <div>
                    <div class="font-weight-bold" style="font-size: 1.05rem; line-height: 1.25;">
                        <?= html_escape($setting->nama_aplikasi) ?>
                    </div>
                    <div style="font-size: 0.8rem; opacity: 0.82;">
                        <?= html_escape($setting->alamat) ?>
                    </div>
                </div>
            </div>

            <div class="my-4" style="position: relative; z-index: 1;">
                <h1 class="login-showcase-headline">Belajar &amp; Ujian Lebih Fokus, Cepat, dan Nyaman.</h1>
                <p class="login-showcase-desc">
                    Platform LMS &amp; Computer-Based Test terpadu dengan tampilan responsif untuk HP, tablet, dan desktop.
                </p>

                <div class="login-feature-list">
                    <div class="login-feature-item">
                        <i class="fas fa-book-open"></i>
                        <span>Materi, tugas, jadwal, dan nilai dalam satu portal</span>
                    </div>
                    <div class="login-feature-item">
                        <i class="fas fa-stopwatch"></i>
                        <span>Ruang ujian CBT fokus dengan penanda ragu-ragu &amp; progres langsung</span>
                    </div>
                    <div class="login-feature-item">
                        <i class="fas fa-mobile-alt"></i>
                        <span>Dirancang mobile-first agar lancar di semua ukuran layar</span>
                    </div>
                </div>
            </div>

            <div style="font-size: 0.78rem; opacity: 0.72; position: relative; z-index: 1;">
                &copy; <?= date('Y') ?> <?= html_escape($setting->nama_aplikasi) ?>
            </div>
        </aside>

        <main class="login-panel">
            <div class="login-mobile-brand">
                <img src="<?= $logo_app ?>" alt="Logo <?= html_escape($setting->nama_aplikasi) ?>">
                <div>
                    <div class="font-weight-bold" style="font-size: 1rem; line-height: 1.2; color: var(--ui-text);">
                        <?= html_escape($setting->nama_aplikasi) ?>
                    </div>
                    <div style="font-size: 0.78rem; color: var(--ui-text-muted);">
                        <?= html_escape($setting->alamat) ?>
                    </div>
                </div>
            </div>

            <h2 class="login-heading">Selamat Datang</h2>
            <p class="login-subtitle">Masuk menggunakan akun LMS / CBT Anda untuk melanjutkan.</p>

            <div id="infoMessage"><?php echo $message; ?></div>

            <?= form_open("auth/cek_login", array('id' => 'login')); ?>
            <div class="login-input-wrap">
                <label for="identity">Username / NIS / NIP</label>
                <div class="login-input-group has-feedback">
                    <div class="login-input-icon">
                        <i class="fas fa-user"></i>
                    </div>
                    <?= form_input($identity, '', 'required'); ?>
                </div>
                <div class="help-block text-danger small mt-1"></div>
            </div>

            <div class="login-input-wrap">
                <label for="password">Password</label>
                <div class="login-input-group has-feedback">
                    <div class="login-input-icon">
                        <i class="fas fa-lock"></i>
                    </div>
                    <?= form_input($password, '', 'required'); ?>
                    <button type="button" class="login-pass-toggle" aria-label="Tampilkan atau sembunyikan password">
                        <span id="toggle-password" class="fas fa-eye-slash" style="cursor: pointer"></span>
                    </button>
                </div>
                <div class="help-block text-danger small mt-1"></div>
            </div>

            <label for="cbt-only" class="login-cbt-card" id="cbt-mode-card">
                <input type="checkbox" id="cbt-only" name="cbt-only" value="1">
                <div>
                    <div class="login-cbt-card-title">
                        <i class="fas fa-graduation-cap mr-1" style="color: var(--ui-accent);"></i>
                        Mode Ujian CBT
                    </div>
                    <div class="login-cbt-card-desc">
                        Centang jika siswa ingin langsung masuk ke daftar ujian CBT tanpa menu LMS.
                    </div>
                </div>
            </label>

            <?= form_submit('submit', lang('login_submit_btn'), array('id' => 'submit', 'class' => 'login-submit-btn')); ?>
            <?= form_close(); ?>

            <div class="text-center mt-4" style="font-size: 0.78rem; color: var(--ui-text-muted);">
                Kesulitan masuk? Hubungi proktor atau administrator sekolah.
            </div>
        </main>
    </div>
</div>

<script type="text/javascript">
    let base_url = '<?=base_url();?>';

    $(document).ready(function () {
        function syncCbtCard() {
            $('#cbt-mode-card').toggleClass('is-checked', $('#cbt-only').is(':checked'));
        }
        $('#cbt-only').on('change', syncCbtCard);
        syncCbtCard();

        $('form#login input').on('change input', function () {
            $(this).closest('.login-input-group').removeClass('has-error');
            $(this).closest('.login-input-wrap').find('.help-block').text('');
        });

        $('form#login').on('submit', function (e) {
            e.preventDefault();
            e.stopImmediatePropagation();

            var infobox = $('#infoMessage');
            infobox.removeAttr('class').addClass('info-box align-items-center justify-content-center bg-gradient-info').text('Memeriksa akun...');

            var btnsubmit = $('#submit');
            btnsubmit.attr('disabled', 'disabled').val('Memproses...');

            const arrForm = $(this).serializeArray();
            const cbtOnly = arrForm.find(function (obj) {
                return obj.name === 'cbt-only';
            });
            localStorage.setItem('garudaCBT.login', cbtOnly !== undefined ? '1' : '0');

            $.ajax({
                url: $(this).attr('action'),
                type: 'POST',
                data: $(this).serialize(),
                success: function (data) {
                    infobox.removeAttr('class').text('');
                    btnsubmit.removeAttr('disabled').val('Login');
                    if (data.status) {
                        infobox.addClass('info-box align-items-center justify-content-center bg-gradient-success').text('Login sukses, mengalihkan...');

                        const isLogin = localStorage.getItem('garudaCBT.login');
                        const isCbtMode = isLogin ? isLogin === '1' : false;
                        let go = base_url + data.url;
                        if (isCbtMode && data.role === 'siswa') {
                            go = 'siswa/cbt';
                        }
                        window.location.href = go;
                    } else {
                        if (data.invalid) {
                            $.each(data.invalid, function (key, val) {
                                const input = $('[name="' + key + '"]');
                                const wrap = input.closest('.login-input-wrap');
                                if (val == '') {
                                    input.closest('.login-input-group').removeClass('has-error');
                                    wrap.find('.help-block').text('');
                                } else {
                                    input.closest('.login-input-group').addClass('has-error');
                                    wrap.find('.help-block').text(val);
                                }
                            });
                        }
                        if (data.failed) {
                            infobox.addClass('info-box align-items-center justify-content-center bg-gradient-danger').text(data.failed);
                        }
                    }
                },
                error: function (xhr) {
                    infobox.removeAttr('class').text('');
                    btnsubmit.removeAttr('disabled').val('Login');
                    let message = 'Terjadi kesalahan saat menghubungi server. Silakan coba lagi.';
                    if (xhr.responseJSON && xhr.responseJSON.failed) {
                        message = xhr.responseJSON.failed;
                    } else if (xhr.responseText) {
                        try {
                            const parsed = JSON.parse(xhr.responseText);
                            if (parsed && parsed.failed) {
                                message = parsed.failed;
                            }
                        } catch (err) {}
                    }
                    infobox.addClass('info-box align-items-center justify-content-center bg-gradient-danger').text(message);
                }
            });
        });

        $('.login-pass-toggle').on('click', function () {
            const type = $('#password').attr('type') === 'password' ? 'text' : 'password';
            $('#password').attr('type', type);
            $('#toggle-password').toggleClass('fa-eye-slash fa-eye');
        });
    });
</script>
