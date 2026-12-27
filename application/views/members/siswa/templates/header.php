<!DOCTYPE html>
<html lang="id">

<head>

    <!-- Meta Tag -->
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <title><?= $judul ?></title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <?php $logo_app = $setting->logo_kiri == null ? base_url() . 'assets/img/favicon.png' : base_url() . $setting->logo_kiri; ?>
    <link rel="shortcut icon" href="<?= $logo_app ?>" type="image/x-icon">

    <script>
        (function () {
            try {
                var t = localStorage.getItem('garudacbt.theme');
                if (t === 'dark' || t === 'light') {
                    document.documentElement.setAttribute('data-theme', t);
                }
            } catch (e) {}
        })();
    </script>

    <!-- Fonts (Online-first with local Poppins fallback) -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@500;600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap">

    <!-- Required CSS -->
    <link rel="stylesheet" href="<?= base_url() ?>/assets/plugins/datatables-bs4/css/dataTables.bootstrap4.min.css">
    <link rel="stylesheet"
          href="<?= base_url() ?>/assets/plugins/datatables-responsive/css/responsive.bootstrap4.min.css">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="<?= base_url() ?>/assets/plugins/fontawesome-free/css/all.min.css">
    <link rel="stylesheet" href="<?= base_url() ?>/assets/plugins/fontawesome-free/css/fontawesome.min.css">
    <link rel="stylesheet" href="<?= base_url() ?>/assets/plugins/fontawesome-free/css/v4-shims.min.css">
    <!-- Ionicons -->
    <link rel="stylesheet" href="<?= base_url() ?>/assets/plugins/Ionicons/css/ionicons.min.css">
    <!-- pace-progress -->
    <link rel="stylesheet"
          href="<?= base_url() ?>/assets/plugins/pace-progress/themes/silver/pace-theme-center-circle.css">
    <!-- Select2 -->
    <link rel="stylesheet" href="<?= base_url() ?>/assets/plugins/select2/css/select2.min.css">
    <link rel="stylesheet" href="<?= base_url() ?>/assets/plugins/select2-bootstrap4-theme/select2-bootstrap4.min.css">
    <!-- multi select -->
    <link rel="stylesheet" href="<?= base_url() ?>/assets/plugins/multiselect/css/multi-select.css">
    <!-- overlayScrollbars -->
    <link rel="stylesheet" href="<?= base_url() ?>/assets/plugins/overlayScrollbars/css/OverlayScrollbars.min.css">
    <!-- summernote -->
    <link rel="stylesheet" href="<?= base_url() ?>/assets/plugins/summernote/summernote-bs4.css">
    <!-- iCheck for checkboxes and radio inputs -->
    <link rel="stylesheet" href="<?= base_url() ?>/assets/plugins/icheck-bootstrap/icheck-bootstrap.min.css">
    <!-- Toastr -->
    <link rel="stylesheet" href="<?= base_url() ?>/assets/app/css/jquery.toast.min.css">
    <link rel="stylesheet" href="<?= base_url() ?>/assets/plugins/toastr/toastr.min.css">
    <!-- SweetAlert2 -->
    <link rel="stylesheet" href="<?= base_url() ?>/assets/plugins/sweetalert2-theme-bootstrap-4/bootstrap-4.min.css">
    <link rel="stylesheet" href="<?= base_url() ?>/assets/plugins/dropify/css/dropify.min.css">

    <!-- Datatables Buttons -->
    <link rel="stylesheet" href="<?= base_url() ?>/assets/plugins/datatables-buttons/css/buttons.bootstrap4.min.css">
    <link rel="stylesheet" href="<?= base_url() ?>/assets/plugins/katex/katex.css">

    <!-- Local fonts fallback -->
    <link rel="stylesheet" href="<?= base_url() ?>/assets/adminlte/dist/css/poppins.css">
    <link rel="stylesheet" href="<?= base_url() ?>/assets/adminlte/dist/css/calibri.css">

    <!-- Theme style -->
    <link rel="stylesheet" href="<?= base_url() ?>/assets/adminlte/dist/css/adminlte.min.css">

    <!-- Custom CSS -->
    <link rel="stylesheet" href="<?= base_url() ?>/assets/app/css/mystyle.css">
    <link rel="stylesheet" href="<?= base_url() ?>/assets/app/css/show.toast.css">
    <link rel="stylesheet" type="text/css" href="<?= base_url() ?>/assets/plugins/fields-linker/fieldsLinker.css">

    <!-- Modern Design System -->
    <link rel="stylesheet" href="<?= base_url() ?>/assets/app/css/modern-ui.css?v=20261227-1">
    <link rel="stylesheet" href="<?= base_url() ?>/assets/app/css/modern-siswa.css?v=20261227-1">
    <?php if ($this->uri->segment(2) == 'penilaian'): ?>
        <link rel="stylesheet" href="<?= base_url() ?>/assets/app/css/modern-cbt.css?v=20261222-4">
    <?php endif; ?>

    <!-- jQuery -->
    <script src="<?= base_url() ?>/assets/plugins/jquery/jquery.min.js"></script>
    <!-- jQuery UI 1.11.4 -->
    <script src="<?= base_url() ?>/assets/plugins/jquery-ui/jquery-ui.min.js"></script>

    <!-- SweetAlert2 -->
    <script src="<?= base_url() ?>/assets/plugins/sweetalert2/sweetalert2.min.js"></script>

    <script defer src="<?= base_url() ?>/assets/plugins/katex/contrib/auto-render.min.js" onload="renderMathInElement(document.body);"></script>

    <style>
        .linker-list p {
            margin-bottom: .5rem;
            margin-top: .5rem;
        }
    </style>
</head>

<script type="text/javascript">
    let base_url = '<?=base_url()?>';
</script>

<?php

function buat_tanggal($str)
{
    $str = str_replace("Jan", "Januari", $str);
    $str = str_replace("Feb", "Februari", $str);
    $str = str_replace("Mar", "Maret", $str);
    $str = str_replace("Apr", "April", $str);
    $str = str_replace("May", "Mei", $str);
    $str = str_replace("Jun", "Juni", $str);
    $str = str_replace("Jul", "Juli", $str);
    $str = str_replace("Aug", "Agustus", $str);
    $str = str_replace("Sep", "September", $str);
    $str = str_replace("Oct", "Oktober", $str);
    $str = str_replace("Nov", "Nopember", $str);
    $str = str_replace("Dec", "Desember", $str);
    $str = str_replace("Mon", "Senin", $str);
    $str = str_replace("Tue", "Selasa", $str);
    $str = str_replace("Wed", "Rabu", $str);
    $str = str_replace("Thu", "Kamis", $str);
    $str = str_replace("Fri", "Jumat", $str);
    $str = str_replace("Sat", "Sabtu", $str);
    $str = str_replace("Sun", "Minggu", $str);
    return $str;
}

function singkat_tanggal($str)
{
    $str = str_replace("Jan", "Jan", $str);
    $str = str_replace("Feb", "Feb", $str);
    $str = str_replace("Mar", "Mar", $str);
    $str = str_replace("Apr", "Apr", $str);
    $str = str_replace("May", "Mei", $str);
    $str = str_replace("Jun", "Jun", $str);
    $str = str_replace("Jul", "Jul", $str);
    $str = str_replace("Aug", "Aug", $str);
    $str = str_replace("Sep", "Sep", $str);
    $str = str_replace("Oct", "Okt", $str);
    $str = str_replace("Nov", "Nov", $str);
    $str = str_replace("Dec", "Des", $str);
    $str = str_replace("Mon", "Sen", $str);
    $str = str_replace("Tue", "Sel", $str);
    $str = str_replace("Wed", "Rab", $str);
    $str = str_replace("Thu", "Kam", $str);
    $str = str_replace("Fri", "Jum", $str);
    $str = str_replace("Sat", "Sab", $str);
    $str = str_replace("Sun", "Min", $str);
    return $str;
}

$dash = $this->uri->segment(1);
$cbt = $this->uri->segment(2);
$exludes = ["dashboard", "penilaian"];
$dnone = in_array($dash, $exludes) || in_array($cbt, $exludes) ? 'invisible' : '';

$is_exam = ($cbt == "penilaian");
$display_clock = $is_exam ? '' : 'd-none';
$display_logout = $is_exam ? 'd-none' : '';
$body_mode_class = $is_exam ? 'is-cbt-exam' : 'siswa-has-bottom-nav';
?>

<body class="layout-top-nav layout-navbar-fixed siswa-modern-shell <?= $body_mode_class ?>">
<div class="wrapper">
    <nav class="main-header navbar navbar-expand-md siswa-navbar border-bottom-0">
        <ul class="navbar-nav <?= $dnone ?>" id="back">
            <li class="nav-item">
                <a href="<?= base_url('dashboard') ?>" type="button" class="btn siswa-btn-back" id="url-back">
                    <i class="fas fa-arrow-left"></i><span class="d-none d-sm-inline-block ml-1">Beranda</span>
                </a>
            </li>
        </ul>
        <div class="mx-auto siswa-nav-brand px-2">
            <span class="siswa-nav-title"><?= $setting->nama_aplikasi ?></span>
            <span class="siswa-nav-meta">TP <?= $tp_active->tahun ?> &bull; Smt <?= $smt_active->smt ?></span>
        </div>
        <div class="d-flex align-items-center" style="gap: 0.4rem;">
            <button type="button" class="btn-theme-toggle js-theme-toggle" aria-label="Ganti Tema" aria-pressed="false">
                <span class="icon-moon"><i class="fas fa-moon"></i></span>
                <span class="icon-sun"><i class="fas fa-sun"></i></span>
            </button>
            <ul class="navbar-nav <?= $display_clock ?>">
                <li class="nav-item">
                    <div id="live-clock" class="ui-clock-pill"></div>
                </li>
            </ul>
            <ul class="navbar-nav <?= $display_logout ?>">
                <li class="nav-item">
                    <?php
                    $workspaceBackVariant = 'siswa';
                    include APPPATH . 'views/_templates/workspace_back_button.php';
                    ?>
                </li>
            </ul>
            <ul class="navbar-nav <?= $display_logout ?>">
                <li class="nav-item">
                    <button onclick="logout()" class="btn siswa-btn-logout">
                        <span class="d-none d-sm-inline-block mr-1">Keluar</span><i class="fas fa-sign-out-alt"></i>
                    </button>
                </li>
            </ul>
        </div>
    </nav>

    <script type="text/javascript">
        <?php $serverSsoMode = strtolower(trim((string) ($this->session->userdata('cbt_sso_mode') ?? ''))); ?>
        <?php if ($serverSsoMode === 'lms'): ?>
        localStorage.setItem('garudaCBT.login', '0');
        <?php elseif ($serverSsoMode === 'cbt'): ?>
        localStorage.setItem('garudaCBT.login', '1');
        <?php endif; ?>
        const isLogin = localStorage.getItem('garudaCBT.login');
        const isCbtMode = isLogin ? isLogin === '1' : false;
        if (isCbtMode) {
            document.body.classList.add('is-cbt-mode');
            $("a#url-back").attr("href", base_url + 'siswa/cbt');
            if ('<?= $cbt ?>' === 'cbt') {
                $('#back').addClass('d-none');
            }
        }
    </script>
