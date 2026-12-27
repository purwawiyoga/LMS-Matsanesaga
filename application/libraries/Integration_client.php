<?php

if (PHP_SAPI !== 'cli' && ! defined('BASEPATH')) {
    exit('No direct script access allowed');
}

class Integration_client
{
    /** @var object|null */
    protected $CI = null;

    /** @var array<string, mixed> */
    protected $config = array();

    /** @var mixed */
    protected $db = null;

    /** @var callable|null */
    protected $httpTransport = null;

    /**
     * @param array<string, mixed> $params
     */
    public function __construct(array $params = array())
    {
        if (function_exists('get_instance')) {
            $this->CI =& get_instance();
            if (is_object($this->CI) && isset($this->CI->config)) {
                $this->CI->config->load('integration', TRUE, TRUE);
                $loaded = $this->CI->config->item('integration');
                if (is_array($loaded)) {
                    $this->config = $loaded;
                }
            }
            if (is_object($this->CI) && isset($this->CI->db)) {
                $this->db = $this->CI->db;
            }
        }

        if (empty($this->config)) {
            $configFile = dirname(__DIR__) . '/config/integration.php';
            if (is_file($configFile)) {
                $loaded = require $configFile;
                if (is_array($loaded)) {
                    $this->config = $loaded;
                }
            }
        }

        if (isset($params['config']) && is_array($params['config'])) {
            if (isset($params['config']['hmac_secrets']) && is_array($params['config']['hmac_secrets']) && isset($this->config['hmac_secrets']) && is_array($this->config['hmac_secrets'])) {
                $params['config']['hmac_secrets'] = array_merge($this->config['hmac_secrets'], $params['config']['hmac_secrets']);
            }
            $this->config = array_merge($this->config, $params['config']);
        }

        if (array_key_exists('db', $params)) {
            $this->db = $params['db'];
        }

        if (isset($params['http_transport']) && is_callable($params['http_transport'])) {
            $this->httpTransport = $params['http_transport'];
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function getConfig()
    {
        return $this->config;
    }

    /**
     * @param callable $transport
     * @return void
     */
    public function setHttpTransport(callable $transport)
    {
        $this->httpTransport = $transport;
    }

    /**
     * @param mixed $db
     * @return void
     */
    public function setDb($db)
    {
        $this->db = $db;
    }

    public static function buildCanonicalString($method, $path, $timestamp, $nonce, $rawBody)
    {
        $parsedPath = parse_url((string) $path, PHP_URL_PATH);
        $normalizedPath = '/' . ltrim($parsedPath !== false && $parsedPath !== null ? $parsedPath : '/', '/');

        return strtoupper((string) $method) . "\n"
            . $normalizedPath . "\n"
            . (string) $timestamp . "\n"
            . (string) $nonce . "\n"
            . hash('sha256', (string) $rawBody);
    }

    /**
     * @return array<string, string>
     */
    public function signHeaders($method, $path, $rawBody = '', $integrationKey = null, $timestamp = null, $nonce = null)
    {
        $key = trim((string) ($integrationKey !== null ? $integrationKey : ($this->config['integration_key'] ?? '')));
        if ($key === '') {
            throw new RuntimeException('CBT integration key is not configured.');
        }

        $secret = $this->resolveSecret($key);
        if ($secret === null) {
            throw new RuntimeException('CBT HMAC secret is not configured for integration key.');
        }

        $ts = (string) ($timestamp !== null ? $timestamp : time());
        $n = (string) ($nonce !== null ? $nonce : bin2hex(random_bytes(16)));
        $canonical = self::buildCanonicalString($method, $path, $ts, $n, $rawBody);
        $signature = hash_hmac('sha256', $canonical, $secret);

        return array(
            'X-Integration-Key' => $key,
            'X-Integration-Timestamp' => $ts,
            'X-Integration-Nonce' => $n,
            'X-Integration-Signature' => $signature,
        );
    }

    /**
     * @param array<string, mixed>|string|null $payload
     * @return array{ok: bool, status: int, body: string, json: ?array<string, mixed>, error: ?string}
     */
    public function request($method, $path, $payload = null, $timeoutSeconds = null)
    {
        $baseUrl = rtrim((string) ($this->config['workspace_url'] ?? ''), '/');
        if ($baseUrl === '') {
            return array(
                'ok' => false,
                'status' => 0,
                'body' => '',
                'json' => null,
                'error' => 'workspace_url_not_configured',
            );
        }

        $normalizedPath = '/' . ltrim((string) $path, '/');
        $url = $baseUrl . $normalizedPath;

        $rawBody = '';
        if ($payload !== null) {
            if (is_string($payload)) {
                $rawBody = $payload;
            } else {
                $encoded = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                $rawBody = $encoded !== false ? $encoded : '';
            }
        }

        try {
            $hmacHeaders = $this->signHeaders($method, $normalizedPath, $rawBody);
        } catch (Throwable $e) {
            return array(
                'ok' => false,
                'status' => 0,
                'body' => '',
                'json' => null,
                'error' => $e->getMessage(),
            );
        }

        $headers = array_merge(array(
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
        ), $hmacHeaders);

        $timeout = $timeoutSeconds !== null
            ? max(1, (int) $timeoutSeconds)
            : max(1, (int) ($this->config['http_timeout_seconds'] ?? 10));

        if ($this->httpTransport !== null) {
            $result = call_user_func($this->httpTransport, strtoupper((string) $method), $url, $headers, $rawBody, $timeout);
            $status = (int) ($result['status'] ?? 0);
            $body = (string) ($result['body'] ?? '');
            $decoded = json_decode($body, true);

            return array(
                'ok' => $status >= 200 && $status < 300,
                'status' => $status,
                'body' => $body,
                'json' => is_array($decoded) ? $decoded : null,
                'error' => isset($result['error']) ? (string) $result['error'] : null,
            );
        }

        if (! function_exists('curl_init')) {
            return array(
                'ok' => false,
                'status' => 0,
                'body' => '',
                'json' => null,
                'error' => 'curl_extension_missing',
            );
        }

        $curlHeaders = array();
        foreach ($headers as $name => $value) {
            $curlHeaders[] = $name . ': ' . $value;
        }

        $verifySsl = (bool) ($this->config['verify_ssl'] ?? true);

        $ch = curl_init($url);
        if ($ch === false) {
            return array(
                'ok' => false,
                'status' => 0,
                'body' => '',
                'json' => null,
                'error' => 'curl_init_failed',
            );
        }

        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, strtoupper((string) $method));
        curl_setopt($ch, CURLOPT_HTTPHEADER, $curlHeaders);
        curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, min($timeout, 5));
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, $verifySsl);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, $verifySsl ? 2 : 0);

        if ($rawBody !== '' && strtoupper((string) $method) !== 'GET') {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $rawBody);
        }

        $responseBody = curl_exec($ch);
        $curlError = curl_error($ch);
        $statusCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($responseBody === false) {
            return array(
                'ok' => false,
                'status' => $statusCode,
                'body' => '',
                'json' => null,
                'error' => $curlError !== '' ? $curlError : 'curl_exec_failed',
            );
        }

        $decoded = json_decode((string) $responseBody, true);

        return array(
            'ok' => $statusCode >= 200 && $statusCode < 300,
            'status' => $statusCode,
            'body' => (string) $responseBody,
            'json' => is_array($decoded) ? $decoded : null,
            'error' => null,
        );
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{ok: bool, status: int, body: string, json: ?array<string, mixed>, error: ?string}
     */
    public function postJson($path, array $payload, $timeoutSeconds = null)
    {
        return $this->request('POST', $path, $payload, $timeoutSeconds);
    }

    /**
     * @return array{ok: bool, status: int, body: string, json: ?array<string, mixed>, error: ?string}
     */
    public function getJson($path, $timeoutSeconds = null)
    {
        return $this->request('GET', $path, null, $timeoutSeconds);
    }

    /**
     * @return array{ok: bool, status: int, body: string, json: ?array<string, mixed>, error: ?string}
     */
    public function consumeSsoTicket($ticket)
    {
        return $this->postJson('/api/v1/cbt/sso/consume', array('ticket' => (string) $ticket));
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{ok: bool, status: int, body: string, json: ?array<string, mixed>, error: ?string}
     */
    public function sendResult(array $payload, $timeoutSeconds = 3)
    {
        return $this->postJson('/api/v1/cbt/results', $payload, $timeoutSeconds);
    }

    /**
     * @param array<string, mixed>|null $server
     * @param array<string, string>|null $headers
     * @return array{ok: bool, status: int, code?: string, message?: string, integration_key?: string}
     */
    public function verifyIncomingRequest(?array $server = null, $rawBody = null, ?array $headers = null)
    {
        $srv = $server !== null ? $server : $_SERVER;
        $body = $rawBody !== null ? (string) $rawBody : (string) file_get_contents('php://input');
        $resolvedHeaders = $this->extractHeaders($srv, $headers);

        $integrationKey = trim((string) ($resolvedHeaders['x-integration-key'] ?? ''));
        $timestamp = trim((string) ($resolvedHeaders['x-integration-timestamp'] ?? ''));
        $nonce = trim((string) ($resolvedHeaders['x-integration-nonce'] ?? ''));
        $signature = trim((string) ($resolvedHeaders['x-integration-signature'] ?? ''));

        if ($integrationKey === '' || $timestamp === '' || $nonce === '' || $signature === '') {
            return array(
                'ok' => false,
                'status' => 401,
                'code' => 'missing_hmac_headers',
                'message' => 'Missing required X-Integration-* authentication headers.',
            );
        }

        if (! $this->isKeyConfigured($integrationKey)) {
            return array(
                'ok' => false,
                'status' => 401,
                'code' => 'invalid_client',
                'message' => 'Integration client key is unknown or inactive.',
            );
        }

        $clientIp = $this->resolveClientIp($srv, $resolvedHeaders);
        if (! $this->isIpAllowed($clientIp)) {
            return array(
                'ok' => false,
                'status' => 403,
                'code' => 'ip_not_allowed',
                'message' => 'Client IP address is not in the configured allowlist.',
            );
        }

        $tolerance = max(1, (int) ($this->config['hmac_tolerance_seconds'] ?? 300));
        if (preg_match('/^\d+$/', $timestamp) !== 1 || abs(time() - (int) $timestamp) > $tolerance) {
            return array(
                'ok' => false,
                'status' => 401,
                'code' => 'timestamp_expired',
                'message' => 'Integration timestamp is outside the +/-' . $tolerance . 's tolerance window.',
            );
        }

        if (strlen($nonce) < 16 || strlen($nonce) > 128 || preg_match('/^[A-Za-z0-9._-]+$/', $nonce) !== 1) {
            return array(
                'ok' => false,
                'status' => 401,
                'code' => 'invalid_nonce',
                'message' => 'Integration nonce format is invalid.',
            );
        }

        $secret = $this->resolveSecret($integrationKey);
        if ($secret === null) {
            return array(
                'ok' => false,
                'status' => 401,
                'code' => 'secret_not_configured',
                'message' => 'HMAC secret is not configured for this integration key.',
            );
        }

        $method = strtoupper((string) ($srv['REQUEST_METHOD'] ?? 'GET'));
        $requestPath = $this->resolveIncomingPath($srv);
        $canonical = self::buildCanonicalString($method, $requestPath, $timestamp, $nonce, $body);
        $expectedSignature = hash_hmac('sha256', $canonical, $secret);

        if (! hash_equals($expectedSignature, strtolower($signature))) {
            return array(
                'ok' => false,
                'status' => 401,
                'code' => 'invalid_signature',
                'message' => 'HMAC signature verification failed.',
            );
        }

        if (! $this->recordNonce($integrationKey, $nonce, $tolerance)) {
            return array(
                'ok' => false,
                'status' => 409,
                'code' => 'nonce_replayed',
                'message' => 'Request nonce has already been consumed.',
            );
        }

        return array(
            'ok' => true,
            'status' => 200,
            'integration_key' => $integrationKey,
        );
    }

    /**
     * @param string $integrationKey
     * @return string|null
     */
    protected function resolveSecret($integrationKey)
    {
        $secrets = $this->config['hmac_secrets'] ?? array();
        if (is_array($secrets) && isset($secrets[$integrationKey]) && is_string($secrets[$integrationKey]) && trim($secrets[$integrationKey]) !== '') {
            return trim($secrets[$integrationKey]);
        }

        $configuredKey = trim((string) ($this->config['integration_key'] ?? ''));
        $fallbackSecret = trim((string) ($this->config['hmac_secret'] ?? ''));

        if ($fallbackSecret !== '' && ($configuredKey === '' || $configuredKey === $integrationKey)) {
            return $fallbackSecret;
        }

        return null;
    }

    /**
     * @param string $integrationKey
     * @return bool
     */
    protected function isKeyConfigured($integrationKey)
    {
        $secrets = $this->config['hmac_secrets'] ?? array();
        if (is_array($secrets) && isset($secrets[$integrationKey]) && is_string($secrets[$integrationKey]) && trim($secrets[$integrationKey]) !== '') {
            return true;
        }

        $configuredKey = trim((string) ($this->config['integration_key'] ?? ''));
        $fallbackSecret = trim((string) ($this->config['hmac_secret'] ?? ''));

        return $configuredKey !== '' && $configuredKey === $integrationKey && $fallbackSecret !== '';
    }

    /**
     * Resolve client IP honoring forwarding headers only when REMOTE_ADDR is a configured trusted proxy.
     *
     * @param array<string, mixed> $server
     * @param array<string, string> $headers
     * @return string
     */
    protected function resolveClientIp(array $server, array $headers)
    {
        $remoteAddr = isset($server['REMOTE_ADDR']) ? trim((string) $server['REMOTE_ADDR']) : '';
        $trustedProxies = $this->normalizeIpList($this->config['trusted_proxies'] ?? array());

        if ($trustedProxies === array() || $remoteAddr === '' || ! $this->ipMatchesList($remoteAddr, $trustedProxies)) {
            return $remoteAddr;
        }

        $cfIp = trim((string) ($headers['cf-connecting-ip'] ?? ''));
        if ($cfIp !== '' && filter_var($cfIp, FILTER_VALIDATE_IP) !== false) {
            return $cfIp;
        }

        $forwardedFor = trim((string) ($headers['x-forwarded-for'] ?? ''));
        if ($forwardedFor !== '') {
            $candidates = array();
            foreach (explode(',', $forwardedFor) as $part) {
                $candidate = trim($part);
                if ($candidate !== '' && filter_var($candidate, FILTER_VALIDATE_IP) !== false) {
                    $candidates[] = $candidate;
                }
            }

            if ($candidates !== array()) {
                for ($i = count($candidates) - 1; $i >= 0; $i--) {
                    if (! $this->ipMatchesList($candidates[$i], $trustedProxies)) {
                        return $candidates[$i];
                    }
                }

                return $candidates[0];
            }
        }

        return $remoteAddr;
    }

    /**
     * @param mixed $rawList
     * @return array<int, string>
     */
    protected function normalizeIpList($rawList)
    {
        $entries = array();
        if (is_array($rawList)) {
            foreach ($rawList as $item) {
                $trimmed = trim((string) $item);
                if ($trimmed !== '') {
                    $entries[] = $trimmed;
                }
            }
        } elseif (is_string($rawList) && trim($rawList) !== '') {
            $parts = preg_split('/[\s,;]+/', $rawList);
            if (is_array($parts)) {
                foreach ($parts as $item) {
                    $trimmed = trim((string) $item);
                    if ($trimmed !== '') {
                        $entries[] = $trimmed;
                    }
                }
            }
        }

        return $entries;
    }

    /**
     * @param string $ip
     * @param array<int, string> $entries
     * @return bool
     */
    protected function ipMatchesList($ip, array $entries)
    {
        if ($ip === '') {
            return false;
        }

        $ipBin = @inet_pton($ip);
        foreach ($entries as $entry) {
            if ($entry === $ip) {
                return true;
            }
            if (strpos($entry, '/') === false || $ipBin === false) {
                continue;
            }

            $parts = explode('/', $entry, 2);
            $subnet = trim($parts[0]);
            $prefixRaw = trim($parts[1]);
            if (preg_match('/^\d+$/', $prefixRaw) !== 1) {
                continue;
            }

            $subnetBin = @inet_pton($subnet);
            if ($subnetBin === false || strlen($subnetBin) !== strlen($ipBin)) {
                continue;
            }

            $maxBits = strlen($ipBin) * 8;
            $prefix = (int) $prefixRaw;
            if ($prefix < 0 || $prefix > $maxBits) {
                continue;
            }

            $fullBytes = intdiv($prefix, 8);
            $remainderBits = $prefix % 8;

            if ($fullBytes > 0 && substr($ipBin, 0, $fullBytes) !== substr($subnetBin, 0, $fullBytes)) {
                continue;
            }
            if ($remainderBits > 0) {
                $mask = (0xFF << (8 - $remainderBits)) & 0xFF;
                if ((ord($ipBin[$fullBytes]) & $mask) !== (ord($subnetBin[$fullBytes]) & $mask)) {
                    continue;
                }
            }

            return true;
        }

        return false;
    }

    /**
     * @param string $remoteIp
     * @return bool
     */
    protected function isIpAllowed($remoteIp)
    {
        $allowed = $this->normalizeIpList($this->config['allowed_ips'] ?? array());

        if (empty($allowed)) {
            return true;
        }

        return $this->ipMatchesList($remoteIp, $allowed);
    }

    /**
     * @param array<string, mixed> $server
     * @param array<string, string>|null $explicitHeaders
     * @return array<string, string>
     */
    protected function extractHeaders(array $server, ?array $explicitHeaders)
    {
        $normalized = array();

        if (function_exists('getallheaders') && $explicitHeaders === null) {
            $all = getallheaders();
            if (is_array($all)) {
                foreach ($all as $name => $value) {
                    $normalized[strtolower((string) $name)] = (string) $value;
                }
            }
        }

        foreach ($server as $key => $value) {
            if (strpos((string) $key, 'HTTP_') === 0) {
                $headerName = strtolower(str_replace('_', '-', substr((string) $key, 5)));
                $normalized[$headerName] = (string) $value;
            }
        }

        if ($explicitHeaders !== null) {
            foreach ($explicitHeaders as $name => $value) {
                $normalized[strtolower((string) $name)] = (string) $value;
            }
        }

        return $normalized;
    }

    /**
     * @param array<string, mixed> $server
     * @return string
     */
    protected function resolveIncomingPath(array $server)
    {
        $uri = (string) ($server['REQUEST_URI'] ?? '/');
        $parsedPath = parse_url($uri, PHP_URL_PATH);
        $path = $parsedPath !== false && $parsedPath !== null ? $parsedPath : '/';

        $scriptName = (string) ($server['SCRIPT_NAME'] ?? '');
        if ($scriptName !== '') {
            $scriptDir = rtrim(str_replace('\\', '/', dirname($scriptName)), '/');
            if ($scriptDir !== '' && $scriptDir !== '/' && strpos($path, $scriptDir . '/') === 0) {
                $path = substr($path, strlen($scriptDir));
            }
            if (strpos($path, '/index.php/') === 0) {
                $path = substr($path, strlen('/index.php'));
            }
        }

        return '/' . ltrim($path, '/');
    }

    /**
     * @param string $integrationKey
     * @param string $nonce
     * @param int $toleranceSeconds
     * @return bool False if nonce is already present (replay), true if recorded
     */
    protected function recordNonce($integrationKey, $nonce, $toleranceSeconds)
    {
        if ($this->db === null) {
            throw new RuntimeException('Database connection is required for integration_nonces replay protection.');
        }

        $now = gmdate('Y-m-d H:i:s');
        $expiresAt = gmdate('Y-m-d H:i:s', time() + $toleranceSeconds);

        if ($this->db instanceof PDO) {
            try {
                $stmt = $this->db->prepare(
                    'INSERT INTO integration_nonces (integration_key, nonce, expires_at, created_at) VALUES (:integration_key, :nonce, :expires_at, :created_at)'
                );
                $stmt->execute(array(
                    ':integration_key' => $integrationKey,
                    ':nonce' => $nonce,
                    ':expires_at' => $expiresAt,
                    ':created_at' => $now,
                ));

                return true;
            } catch (PDOException $e) {
                $sqlState = (string) $e->getCode();
                $driverCode = isset($e->errorInfo[1]) ? (int) $e->errorInfo[1] : 0;
                if ($sqlState === '23000' || $sqlState === '23505' || in_array($driverCode, array(1062, 19, 1555, 2067), true)) {
                    return false;
                }
                throw $e;
            }
        }

        if ($this->db instanceof mysqli) {
            try {
                $stmt = $this->db->prepare(
                    'INSERT INTO integration_nonces (integration_key, nonce, expires_at, created_at) VALUES (?, ?, ?, ?)'
                );
                if ($stmt === false) {
                    throw new RuntimeException('Failed to prepare integration_nonces insert.');
                }
                $stmt->bind_param('ssss', $integrationKey, $nonce, $expiresAt, $now);
                $ok = $stmt->execute();
                $errno = $stmt->errno;
                $stmt->close();

                if (! $ok) {
                    if ($errno === 1062) {
                        return false;
                    }
                    throw new RuntimeException('Failed to insert integration nonce.');
                }

                return true;
            } catch (mysqli_sql_exception $e) {
                if ((int) $e->getCode() === 1062) {
                    return false;
                }
                throw $e;
            }
        }

        // CodeIgniter 3 DB_query_builder / CI_DB
        if (is_object($this->db) && method_exists($this->db, 'query')) {
            $prevDebug = property_exists($this->db, 'db_debug') ? $this->db->db_debug : null;
            if ($prevDebug !== null) {
                $this->db->db_debug = FALSE;
            }

            try {
                $sql = 'INSERT INTO integration_nonces (integration_key, nonce, expires_at, created_at) VALUES (?, ?, ?, ?)';
                $result = $this->db->query($sql, array($integrationKey, $nonce, $expiresAt, $now));

                if ($result === FALSE) {
                    $error = method_exists($this->db, 'error') ? $this->db->error() : array();
                    $code = isset($error['code']) ? (int) $error['code'] : 0;
                    $message = isset($error['message']) ? strtolower((string) $error['message']) : '';
                    if (in_array($code, array(1062, 19, 1555, 2067), true) || strpos($message, 'unique') !== false || strpos($message, 'duplicate') !== false) {
                        return false;
                    }
                    throw new RuntimeException('Failed to insert integration nonce: ' . ($error['message'] ?? 'unknown error'));
                }

                return true;
            } catch (Throwable $e) {
                if ((int) $e->getCode() === 1062 || (int) $e->getCode() === 19 || strpos(strtolower($e->getMessage()), 'unique') !== false || strpos(strtolower($e->getMessage()), 'duplicate') !== false) {
                    return false;
                }
                throw $e;
            } finally {
                if ($prevDebug !== null) {
                    $this->db->db_debug = $prevDebug;
                }
            }
        }

        throw new RuntimeException('Unsupported database adapter on Integration_client.');
    }
}
