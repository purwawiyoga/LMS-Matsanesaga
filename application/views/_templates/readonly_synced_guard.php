<?php
defined('BASEPATH') || exit('No direct script access allowed');

$gcbtGuardCfg = [];
$gcbtGuardCfgFile = APPPATH . 'config' . DIRECTORY_SEPARATOR . 'integration.php';
if (is_file($gcbtGuardCfgFile)) {
    $gcbtGuardLoaded = require $gcbtGuardCfgFile;
    if (is_array($gcbtGuardLoaded)) {
        $gcbtGuardCfg = $gcbtGuardLoaded;
    }
}

$gcbtGuardReadonlyEnabled = array_key_exists('readonly_synced_modules', $gcbtGuardCfg)
    ? (bool) $gcbtGuardCfg['readonly_synced_modules']
    : true;

$gcbtGuardPage = isset($gcbtCurrentPage) ? strtolower(trim((string) $gcbtCurrentPage)) : strtolower(trim((string) $this->uri->segment(1)));
$gcbtGuardPages = isset($gcbtReadonlyPages) && is_array($gcbtReadonlyPages) ? $gcbtReadonlyPages : [];
$gcbtGuardIsActive = $gcbtGuardReadonlyEnabled && in_array($gcbtGuardPage, $gcbtGuardPages, true);

if (! $gcbtGuardIsActive) {
    return;
}
?>
<style id="gcbt-readonly-synced-style">
    body.gcbt-readonly-synced .content-wrapper button[type="submit"],
    body.gcbt-readonly-synced .content-wrapper input[type="submit"],
    body.gcbt-readonly-synced .content-wrapper button[type="reset"],
    body.gcbt-readonly-synced .content-wrapper [data-toggle="modal"],
    body.gcbt-readonly-synced .content-wrapper .btn-edit,
    body.gcbt-readonly-synced .content-wrapper .btn-hapus,
    body.gcbt-readonly-synced .content-wrapper .btn-aktif,
    body.gcbt-readonly-synced .content-wrapper .hapuskelas,
    body.gcbt-readonly-synced .content-wrapper #dropdown-btn,
    body.gcbt-readonly-synced .content-wrapper #dropdown-action,
    body.gcbt-readonly-synced .content-wrapper #generate,
    body.gcbt-readonly-synced .content-wrapper #submit-profil,
    body.gcbt-readonly-synced .content-wrapper #undo,
    body.gcbt-readonly-synced .content-wrapper .user-button,
    body.gcbt-readonly-synced .content-wrapper a[href*="/add"],
    body.gcbt-readonly-synced .content-wrapper a[href*="/edit"],
    body.gcbt-readonly-synced .content-wrapper a[href*="/update"],
    body.gcbt-readonly-synced .content-wrapper a[href*="/delete"],
    body.gcbt-readonly-synced .content-wrapper a[href*="/hapus"],
    body.gcbt-readonly-synced .content-wrapper a[href*="/import"],
    body.gcbt-readonly-synced .content-wrapper a[href*="/create"],
    body.gcbt-readonly-synced .content-wrapper table input[type="checkbox"],
    body.gcbt-readonly-synced .content-wrapper .select_all,
    body.gcbt-readonly-synced .content-wrapper .dropify-wrapper .dropify-clear,
    body.gcbt-readonly-synced .content-wrapper .dropify-wrapper input[type="file"] {
        display: none !important;
        pointer-events: none !important;
    }
    body.gcbt-readonly-synced .content-wrapper .dropify-wrapper {
        pointer-events: none !important;
        opacity: 0.75;
    }
</style>
<script>
    (function () {
        if (document.body) {
            document.body.classList.add('gcbt-readonly-synced');
        }

        const currentPage = <?= json_encode($gcbtGuardPage) ?>;
        const formLockedPages = ['settings', 'guruview'];
        const checkboxLockedPages = [
            'datasiswa', 'dataguru', 'datamapel', 'datakelas', 'datatahun',
            'cbtjenis', 'cbtsesi', 'cbtruang', 'walisiswa'
        ];
        const mutationKeywords = [
            'tambah', 'rombel baru', 'simpan', 'save', 'edit', 'ubah', 'hapus',
            'delete', 'import', 'update data', 'aktifkan', 'nonaktifkan',
            'buat nomor', 'reset', 'copy', 'salin', 'aksi massal', 'ganti foto',
            'submitsetting', 'deleteimage', 'createnumber', 'resetnumber',
            '/add', '/edit', '/update', '/delete', '/hapus', '/import', '/create'
        ];
        const mutationIcons = '.fa-plus, .fa-trash, .fa-trash-alt, .fa-pencil, .fa-pencil-alt, .fa-edit, .fa-save, .fa-upload, .fa-database';
        const allowKeywords = ['cetak', 'print', 'export', 'unduh', 'download', 'detail', 'lihat'];

        function isAllowedControl(el) {
            if (!el) return true;
            if (el.closest('.pagination, .paginate_button')) return true;
            const dt = (el.getAttribute('data-toggle') || '').toLowerCase();
            if (dt === 'tab' || dt === 'pill') return true;
            const id = (el.id || '').toLowerCase();
            if (id === 'btn-search' || id === 'btn-clear') return true;

            const text = (el.textContent || '').trim().toLowerCase();
            const title = ((el.getAttribute('title') || '') + ' ' + (el.getAttribute('data-original-title') || '')).toLowerCase();
            const onclick = (el.getAttribute('onclick') || '').toLowerCase();
            const href = (el.getAttribute('href') || '').toLowerCase();
            const combined = text + ' ' + title + ' ' + onclick;

            if (combined.includes('reload') || combined.includes('refresh') || combined.includes('muat ulang')) {
                return true;
            }
            if (el.querySelector && el.querySelector('.fa-sync') && !combined.includes('reset')) {
                return true;
            }
            if (href.includes('/detail/') || href.includes('/kelas/')) {
                return true;
            }
            if (el.querySelector && el.querySelector('.fa-eye, .fa-print')) {
                return true;
            }
            for (let i = 0; i < allowKeywords.length; i++) {
                if (text.includes(allowKeywords[i]) || title.includes(allowKeywords[i])) {
                    return true;
                }
            }
            return false;
        }

        function isMutatingControl(el) {
            if (!el || isAllowedControl(el)) return false;

            if (el.matches('button[type="submit"], input[type="submit"], button[type="reset"], [data-toggle="modal"], .btn-edit, .btn-hapus, .btn-aktif, .hapuskelas, #dropdown-btn, #submit-profil, #undo')) {
                return true;
            }

            if (el.querySelector && el.querySelector(mutationIcons)) {
                return true;
            }

            const haystack = [
                el.textContent || '',
                el.getAttribute('title') || '',
                el.getAttribute('data-original-title') || '',
                el.getAttribute('onclick') || '',
                el.getAttribute('href') || ''
            ].join(' ').toLowerCase();

            for (let i = 0; i < mutationKeywords.length; i++) {
                if (haystack.includes(mutationKeywords[i])) {
                    return true;
                }
            }

            return false;
        }

        function lockControl(el) {
            el.classList.add('d-none');
            el.setAttribute('aria-disabled', 'true');
            el.setAttribute('tabindex', '-1');
            if ('disabled' in el) {
                el.disabled = true;
            }
            if (el.hasAttribute('onclick')) {
                el.removeAttribute('onclick');
            }
        }

        function applyReadonlySyncedUiLock() {
            if (!document.body) return;
            document.body.classList.add('gcbt-readonly-synced');

            const wrapper = document.querySelector('.content-wrapper');
            if (!wrapper) return;

            // 1. Prepend read-only banner once
            const contentArea = wrapper.querySelector('.content');
            if (contentArea && !document.getElementById('readonly-sync-banner')) {
                const banner = document.createElement('div');
                banner.id = 'readonly-sync-banner';
                banner.className = 'alert alert-info shadow-sm mx-2 mt-2 mb-3';
                banner.setAttribute('role', 'status');
                banner.innerHTML =
                    '<i class="fas fa-lock mr-2"></i>' +
                    '<strong>Mode Hanya Baca:</strong> Data ini disinkronkan otomatis dari App Workspace. ' +
                    'Untuk mengubah data, lakukan di App lalu sinkronkan ulang.';
                contentArea.insertBefore(banner, contentArea.firstChild);
            }

            // 2. Scan and hide/disable all mutating buttons and links
            wrapper.querySelectorAll('button, a.btn, input[type="button"], input[type="submit"]').forEach(function (el) {
                if (isMutatingControl(el)) {
                    lockControl(el);
                }
            });

            // 3. Page-specific form input locks (keeps search/filter controls usable)
            if (formLockedPages.includes(currentPage)) {
                wrapper.querySelectorAll('form input, form select, form textarea').forEach(function (field) {
                    const type = (field.getAttribute('type') || '').toLowerCase();
                    if (type === 'search' || field.id === 'input-search') return;
                    field.disabled = true;
                    if ('readOnly' in field) {
                        field.readOnly = true;
                    }
                });
            }

            if (currentPage === 'cbtalokasi') {
                wrapper.querySelectorAll('#tbl input[name="jamke"]').forEach(function (field) {
                    field.disabled = true;
                    field.readOnly = true;
                });
            }

            if (currentPage === 'cbtsesisiswa') {
                wrapper.querySelectorAll('#g-ruang, #g-sesi, #editsesisiswa select, #editsesisiswa input, #sesi-siswa select, #sesi-siswa input').forEach(function (field) {
                    field.disabled = true;
                    if ('readOnly' in field) {
                        field.readOnly = true;
                    }
                });
            }

            if (checkboxLockedPages.includes(currentPage)) {
                wrapper.querySelectorAll('table input[type="checkbox"], .select_all').forEach(function (cb) {
                    cb.disabled = true;
                    cb.classList.add('d-none');
                });
            }

            // 4. Block non-GET form submissions inside .content-wrapper
            wrapper.querySelectorAll('form').forEach(function (form) {
                if (form.dataset.gcbtReadonlyBound === '1') return;
                const method = (form.getAttribute('method') || 'post').toLowerCase();
                if (method === 'get') return;
                form.dataset.gcbtReadonlyBound = '1';
                form.addEventListener('submit', function (e) {
                    e.preventDefault();
                    e.stopImmediatePropagation();
                    return false;
                }, true);
            });
        }

        let lockTimer = null;
        function scheduleLock() {
            if (lockTimer) clearTimeout(lockTimer);
            lockTimer = setTimeout(applyReadonlySyncedUiLock, 40);
        }

        document.addEventListener('DOMContentLoaded', function () {
            applyReadonlySyncedUiLock();
            const wrapper = document.querySelector('.content-wrapper');
            if (wrapper && typeof MutationObserver !== 'undefined') {
                const observer = new MutationObserver(scheduleLock);
                observer.observe(wrapper, { childList: true, subtree: true });
            }
        });

        if (window.jQuery) {
            window.jQuery(document).on('draw.dt ajaxComplete', scheduleLock);
            window.jQuery(applyReadonlySyncedUiLock);
        }
    })();
</script>
