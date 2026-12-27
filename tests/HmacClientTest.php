<?php

(static function (): void {
    $assert = static function ($condition, string $message): void {
        if (! $condition) {
            throw new RuntimeException('Assertion failed: ' . $message);
        }
    };

    $rootDir = dirname(__DIR__);
    require_once $rootDir . '/application/libraries/Integration_client.php';

    // 1. Verify config/config.php hardening & externalized encryption_key
    $configContents = file_get_contents($rootDir . '/application/config/config.php');
    $assert($configContents !== false, 'Unable to read application/config/config.php');
    $assert(strpos($configContents, '498f8140edc311eb94b9c83dd4416dc8') === false, 'Hardcoded encryption_key must be removed from config.php');

    if (! defined('BASEPATH')) {
        define('BASEPATH', $rootDir . '/system/');
    }
    if (! defined('APPPATH')) {
        define('APPPATH', $rootDir . '/application/');
    }

    $_SERVER['HTTP_HOST'] = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $_SERVER['SCRIPT_NAME'] = $_SERVER['SCRIPT_NAME'] ?? '/index.php';

    $origEncKey = getenv('GARUDACBT_ENCRYPTION_KEY');
    putenv('GARUDACBT_ENCRYPTION_KEY=test-runtime-encryption-key-32chars');
    try {
        $config = array();
        require $rootDir . '/application/config/config.php';
        $assert(($config['enable_hooks'] ?? false) === true, 'enable_hooks must be TRUE');
        $assert(($config['cookie_httponly'] ?? false) === true, 'cookie_httponly must be TRUE');
        $assert(in_array('integration_api/.*', $config['csrf_exclude_uris'] ?? array(), true), 'csrf_exclude_uris must exclude integration_api/.*');
        $assert(($config['encryption_key'] ?? '') === 'test-runtime-encryption-key-32chars', 'encryption_key must come from GARUDACBT_ENCRYPTION_KEY env');
    } finally {
        if ($origEncKey === false) {
            putenv('GARUDACBT_ENCRYPTION_KEY');
        } else {
            putenv('GARUDACBT_ENCRYPTION_KEY=' . $origEncKey);
        }
    }

    // 2. Verify integration.php loads environment variables without hardcoded secrets
    $origWs = getenv('CBT_WORKSPACE_URL');
    $origKey = getenv('CBT_INTEGRATION_KEY');
    $origSec = getenv('CBT_HMAC_SECRET');
    putenv('CBT_WORKSPACE_URL=https://workspace.example.test/');
    putenv('CBT_INTEGRATION_KEY=garuda-test-key');
    putenv('CBT_HMAC_SECRET=garuda-test-secret');
    try {
        $integrationCfg = require $rootDir . '/application/config/integration.php';
        $assert(($integrationCfg['workspace_url'] ?? '') === 'https://workspace.example.test', 'workspace_url must be trimmed');
        $assert(($integrationCfg['integration_key'] ?? '') === 'garuda-test-key', 'integration_key must load from env');
        $assert(($integrationCfg['hmac_secrets']['garuda-test-key'] ?? '') === 'garuda-test-secret', 'hmac_secrets must map env key');
    } finally {
        $origWs === false ? putenv('CBT_WORKSPACE_URL') : putenv('CBT_WORKSPACE_URL=' . $origWs);
        $origKey === false ? putenv('CBT_INTEGRATION_KEY') : putenv('CBT_INTEGRATION_KEY=' . $origKey);
        $origSec === false ? putenv('CBT_HMAC_SECRET') : putenv('CBT_HMAC_SECRET=' . $origSec);
    }

    // 3. Verify outgoing HMAC signing and mock HTTP transport
    $pdo = new PDO('sqlite::memory:');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec('CREATE TABLE integration_nonces (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        integration_key TEXT NOT NULL,
        nonce TEXT NOT NULL,
        expires_at TEXT NOT NULL,
        created_at TEXT NOT NULL,
        UNIQUE(integration_key, nonce)
    )');

    $secret = 'shared-hmac-secret-value-123456';
    $capturedRequest = null;
    $client = new Integration_client(array(
        'config' => array(
            'workspace_url' => 'https://workspace.example.test',
            'integration_key' => 'garudacbt-cli',
            'hmac_secret' => $secret,
            'hmac_secrets' => array('garudacbt-cli' => $secret),
            'hmac_tolerance_seconds' => 300,
            'http_timeout_seconds' => 10,
            'verify_ssl' => true,
        ),
        'db' => $pdo,
        'http_transport' => static function ($method, $url, $headers, $rawBody, $timeout) use (&$capturedRequest): array {
            $capturedRequest = compact('method', 'url', 'headers', 'rawBody', 'timeout');

            return array(
                'status' => 200,
                'body' => json_encode(array('status' => 'ok', 'role' => 'student')),
            );
        },
    ));

    $ssoResp = $client->consumeSsoTicket('sample-sso-ticket');
    $assert($ssoResp['ok'] === true, 'consumeSsoTicket should succeed with mock 200 response');
    $assert($capturedRequest !== null, 'http_transport should be invoked');
    $assert($capturedRequest['method'] === 'POST', 'consumeSsoTicket must use POST');
    $assert($capturedRequest['url'] === 'https://workspace.example.test/api/v1/cbt/sso/consume', 'consumeSsoTicket target URL mismatch');
    $assert(($capturedRequest['headers']['X-Integration-Key'] ?? '') === 'garudacbt-cli', 'X-Integration-Key header missing');

    $expectedCanonical = Integration_client::buildCanonicalString(
        'POST',
        '/api/v1/cbt/sso/consume',
        $capturedRequest['headers']['X-Integration-Timestamp'],
        $capturedRequest['headers']['X-Integration-Nonce'],
        $capturedRequest['rawBody']
    );
    $expectedSig = hash_hmac('sha256', $expectedCanonical, $secret);
    $assert(hash_equals($expectedSig, $capturedRequest['headers']['X-Integration-Signature']), 'Outgoing HMAC signature mismatch');

    $resultResp = $client->sendResult(array('attempt_id' => 'uuid-1234', 'total' => 95), 3);
    $assert($resultResp['ok'] === true, 'sendResult should succeed');
    $assert($capturedRequest['timeout'] === 3, 'sendResult must honor 3s timeout');
    $assert($capturedRequest['url'] === 'https://workspace.example.test/api/v1/cbt/results', 'sendResult URL mismatch');

    // 4. Verify incoming HMAC verification + replay protection + error codes
    $incomingBody = json_encode(array('workspace_event_id' => '42'));
    $validNonce = bin2hex(random_bytes(16));
    $validTs = (string) time();
    $signedHeaders = $client->signHeaders('POST', '/integration_api/sync_event', $incomingBody, 'garudacbt-cli', $validTs, $validNonce);
    $server = array(
        'REQUEST_METHOD' => 'POST',
        'REQUEST_URI' => '/integration_api/sync_event?ignore=query',
        'REMOTE_ADDR' => '127.0.0.1',
    );

    $okCheck = $client->verifyIncomingRequest($server, $incomingBody, $signedHeaders);
    $assert($okCheck['ok'] === true && $okCheck['status'] === 200, 'Valid incoming HMAC request must pass');

    // Replay same nonce -> 409
    $replayCheck = $client->verifyIncomingRequest($server, $incomingBody, $signedHeaders);
    $assert($replayCheck['ok'] === false && $replayCheck['status'] === 409 && ($replayCheck['code'] ?? '') === 'nonce_replayed', 'Replayed nonce must return 409 nonce_replayed');

    // Missing headers -> 401
    $missingCheck = $client->verifyIncomingRequest($server, $incomingBody, array());
    $assert($missingCheck['ok'] === false && $missingCheck['status'] === 401 && ($missingCheck['code'] ?? '') === 'missing_hmac_headers', 'Missing headers must return 401');

    // Unknown client -> 401
    $unknownHeaders = $signedHeaders;
    $unknownHeaders['X-Integration-Key'] = 'unknown-client';
    $unknownCheck = $client->verifyIncomingRequest($server, $incomingBody, $unknownHeaders);
    $assert($unknownCheck['ok'] === false && $unknownCheck['status'] === 401 && ($unknownCheck['code'] ?? '') === 'invalid_client', 'Unknown client must return 401');

    // Expired timestamp -> 401
    $staleTs = (string) (time() - 301);
    $staleNonce = bin2hex(random_bytes(16));
    $staleHeaders = $client->signHeaders('POST', '/integration_api/sync_event', $incomingBody, 'garudacbt-cli', $staleTs, $staleNonce);
    $staleCheck = $client->verifyIncomingRequest($server, $incomingBody, $staleHeaders);
    $assert($staleCheck['ok'] === false && $staleCheck['status'] === 401 && ($staleCheck['code'] ?? '') === 'timestamp_expired', 'Stale timestamp must return 401');

    // Tampered body -> 401
    $freshNonce = bin2hex(random_bytes(16));
    $freshHeaders = $client->signHeaders('POST', '/integration_api/sync_event', $incomingBody, 'garudacbt-cli', (string) time(), $freshNonce);
    $tamperCheck = $client->verifyIncomingRequest($server, '{"workspace_event_id":"999"}', $freshHeaders);
    $assert($tamperCheck['ok'] === false && $tamperCheck['status'] === 401 && ($tamperCheck['code'] ?? '') === 'invalid_signature', 'Tampered body must fail HMAC check');

    // IP allowlist enforcement -> 403
    $ipClient = new Integration_client(array(
        'config' => array(
            'integration_key' => 'garudacbt-cli',
            'hmac_secret' => $secret,
            'hmac_secrets' => array('garudacbt-cli' => $secret),
            'allowed_ips' => array('10.0.0.5'),
        ),
        'db' => $pdo,
    ));
    $ipCheck = $ipClient->verifyIncomingRequest($server, $incomingBody, $freshHeaders);
    $assert($ipCheck['ok'] === false && $ipCheck['status'] === 403 && ($ipCheck['code'] ?? '') === 'ip_not_allowed', 'Disallowed IP must return 403');

    // Trusted proxy IP resolution: honors X-Forwarded-For / CF-Connecting-IP ONLY from trusted_proxies (with CIDR)
    $proxyClient = new Integration_client(array(
        'config' => array(
            'integration_key' => 'garudacbt-cli',
            'hmac_secret' => $secret,
            'hmac_secrets' => array('garudacbt-cli' => $secret),
            'allowed_ips' => array('203.0.113.0/24'),
            'trusted_proxies' => array('10.10.0.0/16'),
        ),
        'db' => $pdo,
    ));

    $xffHeaders = $client->signHeaders('POST', '/integration_api/sync_event', $incomingBody, 'garudacbt-cli', (string) time(), bin2hex(random_bytes(16)));
    $xffHeaders['X-Forwarded-For'] = '203.0.113.42, 10.10.1.5';
    $xffServer = array(
        'REQUEST_METHOD' => 'POST',
        'REQUEST_URI' => '/integration_api/sync_event',
        'REMOTE_ADDR' => '10.10.2.9',
    );
    $xffOk = $proxyClient->verifyIncomingRequest($xffServer, $incomingBody, $xffHeaders);
    $assert($xffOk['ok'] === true && $xffOk['status'] === 200, 'Trusted proxy X-Forwarded-For client matching CIDR allowlist must pass');

    $cfHeaders = $client->signHeaders('POST', '/integration_api/sync_event', $incomingBody, 'garudacbt-cli', (string) time(), bin2hex(random_bytes(16)));
    $cfHeaders['CF-Connecting-IP'] = '203.0.113.88';
    $cfOk = $proxyClient->verifyIncomingRequest($xffServer, $incomingBody, $cfHeaders);
    $assert($cfOk['ok'] === true && $cfOk['status'] === 200, 'Trusted proxy CF-Connecting-IP matching CIDR allowlist must pass');

    // Spoofed headers from untrusted REMOTE_ADDR must be ignored -> 403
    $spoofHeaders = $client->signHeaders('POST', '/integration_api/sync_event', $incomingBody, 'garudacbt-cli', (string) time(), bin2hex(random_bytes(16)));
    $spoofHeaders['X-Forwarded-For'] = '203.0.113.42';
    $spoofHeaders['CF-Connecting-IP'] = '203.0.113.42';
    $spoofServer = array(
        'REQUEST_METHOD' => 'POST',
        'REQUEST_URI' => '/integration_api/sync_event',
        'REMOTE_ADDR' => '198.51.100.7',
    );
    $spoofCheck = $proxyClient->verifyIncomingRequest($spoofServer, $incomingBody, $spoofHeaders);
    $assert($spoofCheck['ok'] === false && $spoofCheck['status'] === 403 && ($spoofCheck['code'] ?? '') === 'ip_not_allowed', 'Untrusted proxy spoofed forwarding headers must be ignored and return 403');

    echo "[PASS] HmacClientTest\n";
})();
