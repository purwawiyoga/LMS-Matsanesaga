<!-- Main Sidebar Container -->
<aside class="main-sidebar modern-sidebar sidebar-light-teal my-shadow">
    <!-- Brand Logo -->
    <a href="<?= base_url(); ?>" class="brand-link">
        <?php $logo_app = $setting->logo_kiri == null ? base_url() . 'assets/img/favicon.png' : base_url() . $setting->logo_kiri; ?>
        <img src="<?= $logo_app ?>" alt="App Logo" class="brand-image"
             style="opacity: .8">
        <span class="brand-text font-weight-light"><?= $setting->nama_aplikasi ?></span>
    </a>

    <!-- Sidebar -->
    <div class="sidebar">
        <?php $avatar = $profile->foto == null ? base_url('assets/img/user.jpg') : base_url() . $profile->foto; ?>
        <div class="ui-sidebar-user">
            <img src="<?= $avatar ?>" onerror="this.onerror=null;this.src='<?= base_url('assets/img/user.jpg') ?>';" class="ui-sidebar-user-avatar" alt="Avatar">
            <div class="ui-sidebar-user-meta">
                <div class="ui-sidebar-user-name"><?= html_escape($profile->nama_lengkap == null ? 'Administrator' : $profile->nama_lengkap) ?></div>
                <div class="ui-sidebar-user-role"><?= html_escape($profile->jabatan == null ? 'Admin' : $profile->jabatan) ?></div>
            </div>
        </div>

        <!-- Sidebar Menu -->
        <nav class="mt-2 mb-5">
            <ul class="nav nav-pills nav-sidebar flex-column nav-child-indent"
                id="tree-menus" data-widget="treeview" role="menu" data-accordion="false">
            </ul>
        </nav>
        <!-- /.sidebar-menu -->
    </div>
    <!-- /.sidebar -->
</aside>

<script>
    const page = '<?= $this->uri->segment(1)?>';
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
    const readonlyPages = [
        'datatahun', 'datamapel', 'datasiswa', 'datakelas', 'dataguru',
        'cbtjenis', 'cbtsesi', 'cbtruang', 'cbtsesisiswa', 'cbtnomorpeserta',
        'cbtalokasi', 'settings'
    ];
    const menus = [
        {
            'header': 'HOME', 'cbt': '1',
            'menu': [
                {'name': 'Dashboard', 'link': 'dashboard', 'icon': 'fas fa-desktop', 'cbt': '1'},
                {
                    'name': 'Data E-Learning', 'icon': 'fas fa-chalkboard', 'cbt': '1',
                    'submenu': [
                        {'name': "Materi", 'link': "kelasmateri/materi", 'icon': 'fa fa-pencil-ruler'},
                        {'name': "Tugas", 'link': "kelasmateri/tugas", 'icon': 'fa fa-drafting-compass'},
                        {'name': "Jadwal Materi/Tugas", 'link': "kelasmaterijadwal", 'icon': 'fa fa-calendar-alt'},
                    ]
                },
                {
                    'name': 'Pelaksanaan CBT', 'icon': 'fa fa-user-graduate', 'cbt': '1',
                    'submenu': [
                        {'name':"Bank Soal", 'link':"cbtbanksoal", 'icon': 'far fa-folder-open'},
                        {'name':"Jadwal", 'link':"cbtjadwal", 'icon': 'far fa-calendar-alt'},
                        {'name':"Token", 'link':"cbttoken", 'icon': 'fa fa-key'}
                    ]
                },
            ]
        },
        {
            'header': 'PELAKSANAAN', 'cbt': '1',
            'menu': [
                {
                    'name': 'Hasil E-Learning', 'icon': 'fas fa-microscope', 'cbt': '1',
                    'submenu': [
                        {'name': 'Nilai Harian', 'link':"kelasstatus", 'icon': 'far fa-clipboard'},
                        {'name': 'Rekap Nilai', 'link':"kelasnilai", 'icon': 'fa fa-trophy'},
                    ]
                },
                {
                    'name': 'Pelaksanaan Ujian', 'icon': 'fas fa-graduation-cap', 'cbt': '1',
                    'submenu': [
                        {'name': 'Cetak', 'link':"cbtcetak", 'icon': 'fa fa-print'},
                        {'name': 'Status Siswa', 'link':"cbtstatus", 'icon': 'fa fa-user-clock'},
                        {'name': 'Hasil Ujian', 'link':"cbtnilai", 'icon': 'fa fa-file-alt'},
                        {'name': 'Analisis Soal', 'link':"cbtanalisis", 'icon': 'fa fa-chart-line'},
                        {'name': 'Rekap Nilai', 'link':"cbtrekap", 'icon': 'fas fa-trophy'},
                    ]
                },
            ]
        },
        {
            'header': 'DATA SINKRON APP (HANYA BACA)', 'cbt': '1',
            'menu': [
                {
                    'name': 'Data Umum', 'icon': 'fas fa-server', 'cbt': '1',
                    'submenu': [
                        {'name':"Tahun Pelajaran", 'link':"datatahun", 'icon': 'far fa-calendar-check'},
                        {'name':"Mata Pelajaran", 'link':"datamapel", 'icon': 'fa fa-book'},
                        {'name':"Siswa", 'link':"datasiswa", 'icon': 'fa fa-users'},
                        {'name':"Kelas / Rombel", 'link':"datakelas", 'icon': 'fa fa-school'},
                        {'name':"Guru", 'link':"dataguru", 'icon': 'fa fa-chalkboard-teacher'}
                    ]
                },
                {
                    'name': 'Pengaturan Ujian App', 'icon': 'fas fa-sliders-h', 'cbt': '1',
                    'submenu': [
                        {'name':"Jenis Ujian", 'link':"cbtjenis", 'icon': 'fa fa-project-diagram'},
                        {'name':"Sesi", 'link':"cbtsesi", 'icon': 'far fa-clock'},
                        {'name':"Ruang", 'link':"cbtruang", 'icon': 'fa fa-door-open'},
                        {'name':"Atur Ruang/Sesi", 'link':"cbtsesisiswa", 'icon': 'fa fa-user-clock'},
                        {'name':"Nomor Peserta", 'link':"cbtnomorpeserta", 'icon': 'far fa-id-card'},
                        {'name':"Alokasi Waktu", 'link':"cbtalokasi", 'icon': 'fa fa-clock-o'},
                    ]
                },
                {'name': 'Profile Sekolah', 'link': 'settings', 'icon': 'fas fa-university', 'cbt': '1'},
            ]
        },
        {
            'header': 'PENGATURAN',  'cbt': '1',
            'menu': [
                {
                    'name': 'User Management', 'icon': 'fa fa-users-cog', 'cbt': '1',
                    'submenu': [
                        {'name': 'Administrator', 'link':"useradmin", 'icon': 'fas fa-cog'}
                    ]
                },
                {
                    'name': 'Database', 'icon': 'fa fa-database', 'cbt': '1',
                    'submenu': [
                        {'name': 'Backup', 'link':"dbmanager", 'icon': 'fas fa-database'}
                    ]
                },
            ]
        },
        {'name': 'LOGOUT', 'link': 'pengumuman', 'icon': 'fas fa-sign-out-alt',  'cbt': '1'},
    ];

    const isLogin = localStorage.getItem('garudaCBT.login')
    const isCbtMode = isLogin ? isLogin === '1' : false
    let htmlMenu = '';
    menus.forEach(function (header) {
        //console.log(header)
        if (isCbtMode && header.cbt === '0') {
            return
        }
        if (header.header) {
            htmlMenu += `<li class="nav-header">${header.header}</li>`;
            header.menu.forEach(function (menu) {
                if (isCbtMode && menu.cbt === '0') {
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