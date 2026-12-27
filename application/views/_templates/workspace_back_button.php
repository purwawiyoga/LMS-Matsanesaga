<?php

if (PHP_SAPI !== 'cli' && ! defined('BASEPATH')) {
    exit('No direct script access allowed');
}

if (! function_exists('garuda_resolve_workspace_akun_url')) {
    /**
     * Resolve the Workspace /akun URL from integration config or known host fallbacks.
     *
     * @param array<string, mixed>|null $config
     */
    function garuda_resolve_workspace_akun_url(?array $config = null, ?string $httpHost = null): string
    {
        if ($config === null) {
            $config = array();
            if (function_exists('get_instance')) {
                $ci =& get_instance();
                if (is_object($ci) && isset($ci->config)) {
                    $ci->config->load('integration', TRUE, TRUE);
                    $loaded = $ci->config->item('integration');
                    if (is_array($loaded)) {
                        $config = $loaded;
                    }
                }
            }

            if (empty($config)) {
                $configFile = defined('APPPATH')
                    ? rtrim(APPPATH, '/\\') . '/config/integration.php'
                    : dirname(__DIR__, 2) . '/config/integration.php';
                if (is_file($configFile)) {
                    $loaded = require $configFile;
                    if (is_array($loaded)) {
                        $config = $loaded;
                    }
                }
            }
        }

        $workspaceUrl = trim((string) ($config['workspace_url'] ?? ''));

        if ($workspaceUrl === '') {
            $rawHost = $httpHost !== null ? $httpHost : (string) ($_SERVER['HTTP_HOST'] ?? '');
            $host = strtolower(trim($rawHost));
            $host = preg_replace('/:\d+$/', '', $host);
            $host = is_string($host) ? $host : '';

            if (
                $host === 'localhost'
                || $host === '127.0.0.1'
                || ($host !== '' && substr($host, -5) === '.test')
            ) {
                $workspaceUrl = 'http://app.test';
            } elseif (
                $host === 'matsanesaga.web.id'
                || ($host !== '' && substr($host, -strlen('.matsanesaga.web.id')) === '.matsanesaga.web.id')
            ) {
                $workspaceUrl = 'https://app.matsanesaga.web.id';
            } elseif (
                $host === 'mtsn1trenggalek.sch.id'
                || ($host !== '' && substr($host, -strlen('.mtsn1trenggalek.sch.id')) === '.mtsn1trenggalek.sch.id')
            ) {
                $workspaceUrl = 'https://mtsn1trenggalek.sch.id';
            }
        }

        if ($workspaceUrl === '') {
            return '';
        }

        $normalized = rtrim($workspaceUrl, '/');
        if (strtolower(substr($normalized, -5)) === '/akun') {
            return $normalized;
        }

        return $normalized . '/akun';
    }
}

if (defined('GARUDA_WORKSPACE_BACK_HELPER_ONLY')) {
    return;
}

$workspaceAkunUrl = isset($workspaceBackUrl) && is_string($workspaceBackUrl)
    ? trim($workspaceBackUrl)
    : garuda_resolve_workspace_akun_url();

if ($workspaceAkunUrl === '') {
    return;
}

$workspaceBackVariant = isset($workspaceBackVariant) ? (string) $workspaceBackVariant : 'navbar';
$workspaceEscapedUrl = function_exists('html_escape')
    ? html_escape($workspaceAkunUrl)
    : htmlspecialchars($workspaceAkunUrl, ENT_QUOTES, 'UTF-8');
?>
<?php if ($workspaceBackVariant === 'siswa'): ?>
<a href="<?= $workspaceEscapedUrl ?>"
   class="btn siswa-btn-workspace"
   title="Kembali ke Halaman Akun"
   aria-label="Kembali ke Halaman Akun">
    <i class="fas fa-arrow-left" aria-hidden="true"></i>
    <span class="d-none d-md-inline-block ml-1">Kembali ke Akun</span>
    <span class="d-none d-sm-inline-block d-md-none ml-1">Akun</span>
</a>
<?php elseif ($workspaceBackVariant === 'siswa-legacy'): ?>
<ul class="navbar-nav ml-auto mr-2">
    <li class="nav-item">
        <a href="<?= $workspaceEscapedUrl ?>"
           class="btn btn-sm btn-light text-success font-weight-bold"
           title="Kembali ke Halaman Akun"
           aria-label="Kembali ke Halaman Akun">
            <i class="fas fa-arrow-left mr-1" aria-hidden="true"></i>
            <span class="d-none d-sm-inline">Kembali ke Akun</span>
        </a>
    </li>
</ul>
<?php else: ?>
<li class="nav-item d-flex align-items-center">
    <a href="<?= $workspaceEscapedUrl ?>"
       class="ui-workspace-back-btn"
       title="Kembali ke Halaman Akun"
       aria-label="Kembali ke Halaman Akun">
        <i class="fas fa-arrow-left" aria-hidden="true"></i>
        <span class="d-none d-md-inline">Kembali ke Akun</span>
        <span class="d-none d-sm-inline d-md-none">Akun</span>
    </a>
</li>
<?php endif; ?>
