<?php

if (PHP_SAPI !== 'cli' && ! defined('BASEPATH')) {
    exit('No direct script access allowed');
}

$rawSecretsJson = getenv('CBT_HMAC_SECRETS_JSON');
$hmacSecrets = array();

if (is_string($rawSecretsJson) && trim($rawSecretsJson) !== '') {
    $parsedSecrets = json_decode($rawSecretsJson, true);
    if (is_array($parsedSecrets)) {
        foreach ($parsedSecrets as $key => $secret) {
            if (is_string($key) && trim($key) !== '' && is_string($secret) && trim($secret) !== '') {
                $hmacSecrets[trim($key)] = trim($secret);
            }
        }
    }
}

$defaultKey = trim((string) (getenv('CBT_INTEGRATION_KEY') ?: ''));
$defaultSecret = trim((string) (getenv('CBT_HMAC_SECRET') ?: ''));

if ($defaultKey !== '' && $defaultSecret !== '' && ! array_key_exists($defaultKey, $hmacSecrets)) {
    $hmacSecrets[$defaultKey] = $defaultSecret;
}

$rawAllowedIps = trim((string) (getenv('CBT_ALLOWED_IPS') ?: ''));
$allowedIps = array();
if ($rawAllowedIps !== '') {
    $parts = preg_split('/[\s,;]+/', $rawAllowedIps);
    if (is_array($parts)) {
        foreach ($parts as $ip) {
            $trimmedIp = trim((string) $ip);
            if ($trimmedIp !== '') {
                $allowedIps[] = $trimmedIp;
            }
        }
    }
}

$rawTrustedProxies = trim((string) (getenv('CBT_TRUSTED_PROXIES') ?: ''));
$trustedProxies = array();
if ($rawTrustedProxies !== '') {
    $proxyParts = preg_split('/[\s,;]+/', $rawTrustedProxies);
    if (is_array($proxyParts)) {
        foreach ($proxyParts as $proxyIp) {
            $trimmedProxy = trim((string) $proxyIp);
            if ($trimmedProxy !== '') {
                $trustedProxies[] = $trimmedProxy;
            }
        }
    }
}

$config = array(
    'workspace_url' => rtrim((string) (getenv('CBT_WORKSPACE_URL') ?: ''), '/'),
    'integration_key' => $defaultKey,
    'hmac_secret' => $defaultSecret,
    'hmac_secrets' => $hmacSecrets,
    'allowed_ips' => $allowedIps,
    'trusted_proxies' => $trustedProxies,
    'readonly_synced_modules' => filter_var(getenv('CBT_READONLY_SYNCED_MODULES') !== false ? getenv('CBT_READONLY_SYNCED_MODULES') : 'true', FILTER_VALIDATE_BOOLEAN),
    'hmac_tolerance_seconds' => max(1, (int) (getenv('CBT_HMAC_TOLERANCE_SECONDS') ?: 300)),
    'http_timeout_seconds' => max(1, (int) (getenv('CBT_HTTP_TIMEOUT_SECONDS') ?: 10)),
    'verify_ssl' => filter_var(getenv('CBT_VERIFY_SSL') !== false ? getenv('CBT_VERIFY_SSL') : 'true', FILTER_VALIDATE_BOOLEAN),
    'enabled_event_sources' => array('exam_schedule', 'competition_event', 'ppdb_selection'),
    'enabled_audience_types' => array('internal_student', 'external_participant'),
    'enabled_participant_types' => array('student', 'competition_participant', 'ppdb_applicant'),
);

$localConfigFile = __DIR__ . '/integration.local.php';
if (is_file($localConfigFile)) {
    $localConfig = require $localConfigFile;
    if (is_array($localConfig)) {
        if (isset($localConfig['hmac_secrets']) && is_array($localConfig['hmac_secrets'])) {
            $localConfig['hmac_secrets'] = array_merge($config['hmac_secrets'], $localConfig['hmac_secrets']);
        }
        $config = array_merge($config, $localConfig);
        if (isset($config['workspace_url'])) {
            $config['workspace_url'] = rtrim((string) $config['workspace_url'], '/');
        }
    }
}

return $config;
