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

    <ul class="navbar-nav ml-auto align-items-center">
        <li class="nav-item mr-2">
            <button type="button" class="btn-theme-toggle js-theme-toggle" aria-label="Ganti Tema" aria-pressed="false">
                <span class="icon-moon"><i class="fas fa-moon"></i></span>
                <span class="icon-sun"><i class="fas fa-sun"></i></span>
            </button>
        </li>
        <li class="nav-item">
            <div id="live-clock" class="ui-clock-pill"></div>
        </li>
    </ul>

</nav>
