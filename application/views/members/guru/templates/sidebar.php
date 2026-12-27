<!-- Main Sidebar Container -->
<aside class="main-sidebar modern-sidebar sidebar-light-teal my-shadow">
    <!-- Brand Logo -->
    <a href="<?= base_url(); ?>" class="brand-link">
        <?php $logo_app = $setting->logo_kiri == null ? base_url() . 'assets/img/favicon.png' : base_url() . $setting->logo_kiri; ?>
        <img src="<?= $logo_app ?>" alt="App Logo" class="brand-image"
             style="opacity: .8">
        <span class="brand-text text-sm"><?= $setting->nama_aplikasi ?></span>
    </a>

    <!-- Sidebar -->
    <div class="sidebar">
        <?php $guruAvatar = $guru->foto != null ? base_url() . $guru->foto : base_url('assets/img/user.jpg'); ?>
        <div class="ui-sidebar-user">
            <img src="<?= $guruAvatar ?>" onerror="this.onerror=null;this.src='<?= base_url('assets/img/user.jpg') ?>';" class="ui-sidebar-user-avatar" alt="Avatar">
            <div class="ui-sidebar-user-meta">
                <div class="ui-sidebar-user-name"><?= html_escape($guru->nama_guru) ?></div>
                <div class="ui-sidebar-user-role">Guru Pengajar</div>
            </div>
        </div>

        <!-- Sidebar Menu -->
        <nav class="mt-2 mb-5">
            <ul class="nav nav-pills nav-sidebar flex-column nav-child-indent" data-widget="treeview" role="menu"
                id="tree-menus" data-accordion="false">
            </ul>
        </nav>
        <!-- /.sidebar-menu -->
    </div>
    <!-- /.sidebar -->
</aside>

<script>
    const page = '<?= $this->uri->segment(1)?>';
    const jabatan = '<?=$guru->id_jabatan?>';
    const pageact = '<?= $this->uri->segment(2); ?>';
    <?php
    $gcbtIntegrationCfg = [];
    $gcbtCfgFile = APPPATH . 'config' . DIRECTORY_SEPARATOR . 'integration.php';
    if (is_file($gcbtCfgFile)) {
        $gcbtLoaded = require $gcbtCfgFile;
        if (is_array($gcbtLoaded)) {
            $gcbtIntegrationCfg = $gcbtLoaded;
        }
    }
    $gcbtReadonlyEnabled = array_key_exists('readonly_synced_modules', $gcbtIntegrationCfg)
        ? (bool) $gcbtIntegrationCfg['readonly_synced_modules']
        : true;
    ?>
    const readonlySyncedEnabled = <?= $gcbtReadonlyEnabled ? 'true' : 'false' ?>;
    const readonlyPages = ['guruview', 'walisiswa', 'kelasjadwal'];
    const menus = [
        {
            'header': 'HOME', 'cbt': '1',
            'menu': [
                {'name': 'Beranda', 'link': 'dashboard', 'icon': 'fas fa-desktop', 'cbt': '1'},
                {'name': 'Profile (Hanya Baca)', 'link': 'guruview', 'icon': 'fas fa-user', 'cbt': '1'},
                {
                    'name': 'Wali Kelas', 'icon': 'fas fa-chart-pie', 'cbt': '1', 'wali': true,
                    'submenu': [
                        {'name': 'Siswa (Hanya Baca)', 'link':"walisiswa", 'icon': 'fas fa-users'},
                        {'name': 'Catatan', 'link':"walicatatan", 'icon': 'fa fa-pencil-alt'}
                    ]
                },
                {
                    'name': 'E-Learning', 'icon': 'fas fa-chalkboard', 'cbt': '0',
                    'submenu': [
                        {'name': "Jadwal Pelajaran (Hanya Baca)", 'link': "kelasjadwal", 'icon': 'fa fa-calendar-alt'},
                        {'name': "Materi", 'link': "kelasmateri/materi", 'icon': 'fa fa-pencil-ruler'},
                        {'name': "Tugas", 'link': "kelasmateri/tugas", 'icon': 'fa fa-drafting-compass'},
                        {'name': "Jadwal Materi/Tugas", 'link': "kelasmaterijadwal", 'icon': 'fa fa-calendar-alt'},
                        {'name': 'Nilai Harian', 'link':"kelasstatus", 'icon': 'far fa-clipboard'},
                        {'name': 'Kehadiran E-Learning (Harian)', 'link':"kelasabsensiharian", 'icon': 'fa fa-user-check'},
                        {'name': 'Kehadiran E-Learning (Bulanan)', 'link':"kelasabsensibulanan", 'icon': 'fa fa-tasks'},
                        {'name': 'Rekap Nilai', 'link':"kelasnilai", 'icon': 'fa fa-trophy'},
                        {'name': 'Catatan Guru', 'link':"kelascatatan", 'icon': 'fa fa-pencil-alt'},
                    ]
                },
                {
                    'name': 'Ulangan / Ujian', 'icon': 'fa fa-user-graduate', 'cbt': '1',
                    'submenu': [
                        {'name':"Bank Soal", 'link':"cbtbanksoal", 'icon': 'far fa-folder-open'},
                        {'name':"Jadwal", 'link':"cbtjadwal", 'icon': 'far fa-calendar-alt'},
                        {'name': 'Cetak', 'link':"cbtcetak", 'icon': 'fa fa-print'},
                        {'name': 'Status Siswa', 'link':"cbtstatus", 'icon': 'fa fa-user-clock'},
                        {'name': 'Hasil Ujian', 'link':"cbtnilai", 'icon': 'fa fa-file-alt'},
                        {'name': 'Analisis Soal', 'link':"cbtanalisis", 'icon': 'fa fa-chart-line'},
                        {'name': 'Rekap Nilai', 'link':"cbtrekap", 'icon': 'fas fa-trophy'},
                    ]
                },
            ]
        },
        {'name': 'LOGOUT', 'link': '', 'icon': 'fas fa-sign-out-alt', 'cbt': '1'},
    ];

    <?php $serverSsoMode = strtolower(trim((string) ($this->session->userdata('cbt_sso_mode') ?? ''))); ?>
    <?php if ($serverSsoMode === 'lms'): ?>
    localStorage.setItem('garudaCBT.login', '0');
    <?php elseif ($serverSsoMode === 'cbt'): ?>
    localStorage.setItem('garudaCBT.login', '1');
    <?php endif; ?>
    const isLogin = localStorage.getItem('garudaCBT.login')
    const isCbtMode = isLogin ? isLogin === '1' : false
    let htmlMenu = '';
    menus.forEach(function (header) {
        if (isCbtMode && header.cbt === '0') {
            return
        }
        if (jabatan !== '4' && header.wali) {
            return
        }
        if (header.header) {
            htmlMenu += `<li class="nav-header">${header.header}</li>`;
            header.menu.forEach(function (menu) {
                if (isCbtMode && menu.cbt === '0') {
                    return
                }
                if (jabatan !== '4' && menu.wali) {
                    return
                }
                if (menu.submenu) {
                    var subs = menu.submenu.map(function(item) {
                        if (item['link'].includes('/')) {
                            return item['link'].split('/')[1]
                        } else return item['link'];
                    });
                    htmlMenu += `<li class="nav-item has-treeview ${subs.includes(pageact) || subs.includes(page) ? "menu-open" : ""}">
                    <a href="#" class="nav-link ${subs.includes(pageact) || subs.includes(page) ? "active" : ""}">
                        <i class="nav-icon ${menu.icon}"></i>
                        <p>${menu.name}<i class="fas fa-angle-left right"></i></p>
                    </a><ul class="nav nav-treeview">`;
                    menu.submenu.forEach(function (sub) {
                        htmlMenu += `<li class="nav-item">
                            <a href="${base_url + sub.link}"
                               class="nav-link ${page+'/'+pageact === sub.link || page === sub.link ? "active" : ""}">
                                <i class="${sub.icon} nav-icon"></i>
                                <p>${sub.name}</p>
                            </a>
                        </li>`;
                    })
                    htmlMenu += `</ul></li>`;
                } else {
                    htmlMenu += `<li class="nav-item"><a href="${base_url + menu.link}"
                       class="nav-link ${page === menu.link ? "active" : ""}">
                        <i class="nav-icon ${menu.icon}"></i>
                        <p>${menu.name}</p>
                    </a></li>`
                }
            })
        } else {
            htmlMenu += `<hr /><li class="nav-item">
                    <a href="#" onclick="logout()" class="nav-link ui-sidebar-logout">
                        <i class="${header.icon} nav-icon"></i>
                        <p>${header.name}</p>
                    </a>
                </li>`;
        }
    })
    $('#tree-menus').html(htmlMenu);

    if (readonlySyncedEnabled && readonlyPages.includes(page)) {
        $(function () {
            const target = $('.content-wrapper .content').first();
            if (target.length && !$('#readonly-sync-banner').length) {
                target.prepend(
                    '<div id="readonly-sync-banner" class="alert alert-info shadow-sm mx-2 mt-2 mb-3" role="status">' +
                    '<i class="fas fa-lock mr-2"></i>' +
                    '<strong>Mode Hanya Baca:</strong> Data ini disinkronkan otomatis dari App Workspace. ' +
                    'Untuk mengubah data, lakukan di App lalu sinkronkan ulang.' +
                    '</div>'
                );
            }
        });
    }
</script>