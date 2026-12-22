</div>
<!-- /.content-wrapper -->

<?php
$seg1 = $this->uri->segment(1);
$seg2 = $this->uri->segment(2);
$is_exam_footer = ($seg2 === 'penilaian');
$has_running_text = isset($running_text) && is_array($running_text) && count($running_text) > 0;
?>

<!-- Modern Slim Announcement Ticker (hidden during CBT exam) -->
<?php if (!$is_exam_footer && $has_running_text): ?>
<script src="<?= base_url() ?>/assets/app/js/jquery.marquee.min.js"></script>
<div class="siswa-ticker" role="region" aria-label="Pengumuman Berjalan">
    <span class="siswa-ticker-label"><i class="fas fa-bullhorn"></i> Info</span>
    <div id="running-text-siswa" class="marquee"></div>
</div>
<?php endif; ?>

<!-- Mobile Bottom Navigation Bar (auto-hidden on desktop, exam screen, & CBT-only mode) -->
<?php if (!$is_exam_footer): ?>
<nav class="siswa-bottom-nav" aria-label="Navigasi Siswa">
    <a href="<?= base_url('dashboard') ?>"
       class="siswa-bottom-nav-item <?= $seg1 === 'dashboard' ? 'is-active' : '' ?>">
        <i class="fas fa-home"></i>
        <span>Beranda</span>
    </a>
    <a href="<?= base_url('siswa/materi') ?>"
       class="siswa-bottom-nav-item <?= in_array($seg2, ['materi', 'bukamateri']) ? 'is-active' : '' ?>">
        <i class="fas fa-book-open"></i>
        <span>Materi</span>
    </a>
    <a href="<?= base_url('siswa/tugas') ?>"
       class="siswa-bottom-nav-item <?= in_array($seg2, ['tugas', 'bukatugas']) ? 'is-active' : '' ?>">
        <i class="fas fa-tasks"></i>
        <span>Tugas</span>
    </a>
    <a href="<?= base_url('siswa/cbt') ?>"
       class="siswa-bottom-nav-item is-exam-accent <?= in_array($seg2, ['cbt', 'konfirmasi']) ? 'is-active' : '' ?>">
        <i class="fas fa-graduation-cap"></i>
        <span>Ujian</span>
    </a>
    <a href="<?= base_url('siswa/jadwal') ?>"
       class="siswa-bottom-nav-item <?= $seg2 === 'jadwal' ? 'is-active' : '' ?>">
        <i class="fas fa-calendar-alt"></i>
        <span>Jadwal</span>
    </a>
</nav>
<?php endif; ?>

<footer class="main-footer d-none">
    <strong>Copyright &copy; 2014-2019 <a href="http://adminlte.io">AdminLTE.io</a>.</strong>
    All rights reserved.
    <div class="d-none float-right d-none d-sm-inline-block">
        <b>Version</b> 3.0.5
    </div>
</footer>

<!-- Control Sidebar -->
<aside class="control-sidebar control-sidebar-dark">
    <!-- Control sidebar content goes here -->
</aside>
<!-- /.control-sidebar -->

<!-- Required JS -->
<script>
    $.widget.bridge('uibutton', $.ui.button);

    <?php if (!$is_exam_footer && $has_running_text): ?>
    var runningText = JSON.parse('<?= json_encode($running_text) ?>');
    var teks = '';
    $.each(runningText, function (i, v) {
        teks += '<span class="ml-3 mr-3">' + v.text + '</span> &bull; ';
    });

    $('#running-text-siswa').html(teks);

    if ($.fn.marquee) {
        $('.marquee').marquee({
            duration: 15000,
            gap: 20,
            delayBeforeStart: 1,
            direction: 'left',
            duplicated: true
        });
    }
    <?php endif; ?>
</script>
<!-- DataTables -->
<script src="<?= base_url() ?>/assets/plugins/datatables/jquery.dataTables.min.js"></script>
<script src="<?= base_url() ?>/assets/plugins/datatables-bs4/js/dataTables.bootstrap4.min.js"></script>
<script src="<?= base_url() ?>/assets/plugins/datatables-responsive/js/dataTables.responsive.min.js"></script>
<script src="<?= base_url() ?>/assets/plugins/datatables-responsive/js/responsive.bootstrap4.min.js"></script>

<script src="<?= base_url() ?>/assets/plugins/pace-progress/pace.min.js"></script>
<!-- Bootstrap 4 -->
<script src="<?= base_url() ?>/assets/plugins/bootstrap/js/bootstrap.bundle.min.js"></script>
<!-- Summernote -->
<script src="<?= base_url() ?>/assets/plugins/summernote/summernote-bs4.min.js"></script>
<script src="<?= base_url() ?>/assets/plugins/summernote/plugin/audio/summernote-audio.js"></script>
<script src="<?= base_url() ?>/assets/plugins/summernote/plugin/file/summernote-file.js"></script>
<script src="<?= base_url() ?>/assets/plugins/summernote/plugin/gallery/dist/summernote-gallery.min.js"></script>
<script src="<?= base_url() ?>/assets/plugins/summernote/plugin/math/summernote-math.js"></script>
<!-- overlayScrollbars -->
<script src="<?= base_url() ?>/assets/plugins/overlayScrollbars/js/jquery.overlayScrollbars.min.js"></script>
<!-- Toastr -->
<script src="<?= base_url() ?>/assets/plugins/toastr/toastr.min.js"></script>
<!-- Select2 -->
<script src="<?= base_url() ?>/assets/plugins/select2/js/select2.full.min.js"></script>
<!-- multi select -->
<script src="<?= base_url() ?>/assets/plugins/multiselect/js/jquery.multi-select.js"></script>
<!-- Bootstrap Switch -->
<script src="<?= base_url() ?>/assets/plugins/bootstrap-switch/js/bootstrap-switch.min.js"></script>
<script src="<?= base_url() ?>/assets/plugins/dropify/js/dropify.min.js"></script>
<script src="<?= base_url() ?>/assets/app/js/jquery.toast.min.js"></script>

<!-- TimeAgo -->
<script src="<?= base_url() ?>/assets/plugins/jquery-timeago/jquery.timeago.js" type="text/javascript"></script>
<!-- AdminLTE App -->
<script src="<?= base_url() ?>/assets/adminlte/dist/js/adminlte.js"></script>

<!-- App JS -->
<script src="<?= base_url() ?>/assets/app/js/show.toast.js"></script>
<script src="<?= base_url() ?>/assets/app/js/dashboard_guru.js"></script>

<!-- Lucide Icons & Modern UI Runtime -->
<script defer src="https://unpkg.com/lucide@latest/dist/umd/lucide.min.js"></script>
<script src="<?= base_url() ?>/assets/app/js/modern-ui.js?v=20261222-2"></script>

<!-- Custom JS -->
<script type="text/javascript">
    $.fn.dataTableExt.oApi.fnPagingInfo = function (oSettings) {
        return {
            "iStart": oSettings._iDisplayStart,
            "iEnd": oSettings.fnDisplayEnd(),
            "iLength": oSettings._iDisplayLength,
            "iTotal": oSettings.fnRecordsTotal(),
            "iFilteredTotal": oSettings.fnRecordsDisplay(),
            "iPage": Math.ceil(oSettings._iDisplayStart / oSettings._iDisplayLength),
            "iTotalPages": Math.ceil(oSettings.fnRecordsDisplay() / oSettings._iDisplayLength)
        };
    };

    function ajaxcsrf() {
        var csrfname = '<?= $this->security->get_csrf_token_name() ?>';
        var csrfhash = '<?= $this->security->get_csrf_hash() ?>';
        var csrf = {};
        csrf[csrfname] = csrfhash;
        $.ajaxSetup({
            "data": csrf
        });
    }

    function reload_ajax() {
        table.ajax.reload();
    }

    var initDestroyTimeOutPace = function () {
        var counter = 0;

        var refreshIntervalId = setInterval(function () {
            var progress;

            if (typeof $('.pace-progress').attr('data-progress-text') !== 'undefined') {
                progress = Number($('.pace-progress').attr('data-progress-text').replace("%", ''));
            }

            if (progress === 99) {
                counter++;
            }

            if (counter > 50) {
                clearInterval(refreshIntervalId);
                Pace.stop();
            }
        }, 100);
    };
    initDestroyTimeOutPace();
</script>

</body>

</html>
