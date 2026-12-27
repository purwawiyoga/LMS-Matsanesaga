<!-- Navbar -->
<nav class="main-header navbar navbar-expand navbar-white navbar-light">
    <!-- Left navbar links -->
    <ul class="navbar-nav align-items-center">
        <li class="nav-item">
            <a class="nav-link" data-widget="pushmenu" href="#" role="button"><i class="fas fa-bars"></i></a>
        </li>

        <li class="nav-item">
            <span class="ui-term-pill ml-1"><span class="ui-dot"></span>TP <?= isset($tp_active) ? $tp_active->tahun : "Belum di set" ?> &bull; Smt <?= isset($smt_active) ? $smt_active->nama_smt : "Belum di set" ?></span>
        </li>
    </ul>

    <ul class="navbar-nav ml-auto align-items-center" style="gap: 0.45rem;">
        <li class="nav-item">
            <button type="button" class="ui-cmd-trigger js-cmd-open" aria-label="Cari menu">
                <i class="fas fa-search"></i>
                <span class="d-none d-md-inline">Cari menu...</span>
                <span class="ui-cmd-kbd d-none d-lg-inline">Ctrl K</span>
            </button>
        </li>
        <?php
        $workspaceBackVariant = 'navbar';
        include APPPATH . 'views/_templates/workspace_back_button.php';
        ?>
        <li class="nav-item">
            <button type="button" class="btn-theme-toggle js-theme-toggle" aria-label="Ganti Tema" aria-pressed="false">
                <span class="icon-moon"><i class="fas fa-moon"></i></span>
                <span class="icon-sun"><i class="fas fa-sun"></i></span>
            </button>
        </li>
        <li class="nav-item">
            <div id="live-clock" class="ui-clock-pill d-none d-sm-inline-flex"></div>
        </li>
    </ul>

</nav>
