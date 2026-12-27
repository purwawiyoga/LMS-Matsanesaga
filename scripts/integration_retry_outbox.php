<?php

declare(strict_types=1);

if (! defined('BASEPATH')) {
    define('BASEPATH', dirname(__DIR__) . DIRECTORY_SEPARATOR . 'system' . DIRECTORY_SEPARATOR);
}
if (! defined('APPPATH')) {
    define('APPPATH', dirname(__DIR__) . DIRECTORY_SEPARATOR . 'application' . DIRECTORY_SEPARATOR);
}

require_once APPPATH . 'models' . DIRECTORY_SEPARATOR . 'Integration_model.php';
require_once APPPATH . 'libraries' . DIRECTORY_SEPARATOR . 'Integration_client.php';

if (! function_exists('garuda_run_outbox_retry_and_cleanup')) {
    /**
     * Retry due integration_result_outbox entries and purge expired integration_nonces.
     *
     * @param PDO|mysqli $db
     * @return array{processed:int, sent:int, failed:int, purged_nonces:int}
     */
    function garuda_run_outbox_retry_and_cleanup(
        $db,
        Integration_client $client,
        int $limit = 50,
        ?string $attemptId = null,
        bool $force = false
    ): array {
        $model = new Integration_model($db);
        $dueRows = $model->getDueOutbox($limit, $attemptId, $force);

        $sent = 0;
        $failed = 0;
        $permanentFailed = 0;

        foreach ($dueRows as $row) {
            $payload = json_decode((string) ($row['payload_json'] ?? ''), true);
            if (! is_array($payload)) {
                $model->markOutboxFailed(
                    (int) $row['id'],
                    'Invalid outbox payload_json.',
                    (int) ($row['attempts'] ?? 0),
                    true
                );
                $failed++;
                $permanentFailed++;
                continue;
            }

            $response = $client->sendResult($payload, null);
            if (! empty($response['ok'])) {
                $model->markOutboxSent((int) $row['id']);
                $sent++;
            } else {
                $httpStatus = (int) ($response['status'] ?? 0);
                $errorParts = [];
                $rawError = trim((string) ($response['error'] ?? ''));
                if ($rawError !== '') {
                    $errorParts[] = $rawError;
                }
                if (is_array($response['json'] ?? null)) {
                    $jsonCode = trim((string) ($response['json']['code'] ?? ''));
                    $jsonMessage = trim((string) ($response['json']['message'] ?? ''));
                    if ($jsonCode !== '') {
                        $errorParts[] = $jsonCode;
                    }
                    if ($jsonMessage !== '') {
                        $errorParts[] = $jsonMessage;
                    }
                }
                $errorDetail = $errorParts !== []
                    ? implode(': ', array_values(array_unique($errorParts)))
                    : ('HTTP ' . $httpStatus);
                $permanent = ($httpStatus === 422);

                $model->markOutboxFailed(
                    (int) $row['id'],
                    $errorDetail,
                    (int) ($row['attempts'] ?? 0),
                    $permanent
                );
                $failed++;
                if ($permanent) {
                    $permanentFailed++;
                }
            }
        }

        $purgedNonces = $model->purgeExpiredNonces();

        return [
            'processed' => count($dueRows),
            'sent' => $sent,
            'failed' => $failed,
            'permanent_failed' => $permanentFailed,
            'purged_nonces' => $purgedNonces,
        ];
    }
}

if (! function_exists('garuda_open_mysqli_from_config')) {
    function garuda_open_mysqli_from_config(?string $databaseConfigPath = null): mysqli
    {
        $configPath = $databaseConfigPath ?? (APPPATH . 'config' . DIRECTORY_SEPARATOR . 'database.php');
        if (! is_file($configPath)) {
            throw new RuntimeException("Database configuration file not found: {$configPath}");
        }

        $db = [];
        require $configPath;
        $cfg = $db['default'] ?? null;
        if (! is_array($cfg)) {
            throw new RuntimeException('Default database configuration ($db[\'default\']) is missing.');
        }

        $host = (string) ($cfg['hostname'] ?? 'localhost');
        $user = (string) ($cfg['username'] ?? '');
        $pass = (string) ($cfg['password'] ?? '');
        $name = (string) ($cfg['database'] ?? '');
        $port = isset($cfg['port']) ? (int) $cfg['port'] : 3306;

        mysqli_report(MYSQLI_REPORT_OFF);
        $conn = @new mysqli($host, $user, $pass, $name, $port);
        if ($conn->connect_errno !== 0) {
            throw new RuntimeException('Failed to connect to MySQL: ' . $conn->connect_error);
        }

        $conn->set_charset('utf8mb4');

        return $conn;
    }
}

if (PHP_SAPI === 'cli' && isset($_SERVER['SCRIPT_FILENAME']) && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    $options = getopt('', ['limit:', 'attempt-id:', 'force']);
    $limit = isset($options['limit']) ? max(1, min(500, (int) $options['limit'])) : 50;
    $attemptId = isset($options['attempt-id']) && is_string($options['attempt-id']) && trim($options['attempt-id']) !== ''
        ? trim($options['attempt-id'])
        : null;
    $force = array_key_exists('force', $options);

    $conn = null;
    try {
        $conn = garuda_open_mysqli_from_config();
        $client = new Integration_client(['db' => $conn]);
        $summary = garuda_run_outbox_retry_and_cleanup($conn, $client, $limit, $attemptId, $force);

        echo json_encode(['status' => 'ok', ...$summary], JSON_UNESCAPED_SLASHES) . PHP_EOL;
        exit(0);
    } catch (Throwable $e) {
        fwrite(STDERR, json_encode([
            'status' => 'error',
            'message' => $e->getMessage(),
        ], JSON_UNESCAPED_SLASHES) . PHP_EOL);
        exit(1);
    } finally {
        if ($conn instanceof mysqli) {
            @$conn->close();
        }
    }
}
