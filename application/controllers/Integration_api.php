<?php

if (PHP_SAPI !== 'cli' && ! defined('BASEPATH')) {
    exit('No direct script access allowed');
}

if (! class_exists('CI_Controller', false)) {
    if (defined('BASEPATH') && is_file(BASEPATH . 'core/Controller.php')) {
        require_once BASEPATH . 'core/Controller.php';
    } else {
        class CI_Controller
        {
            /** @var mixed */
            public $load;
            /** @var mixed */
            public $db;
            /** @var mixed */
            public $config;
            /** @var mixed */
            public $input;
            /** @var mixed */
            public $output;
        }
    }
}

class Integration_api extends CI_Controller
{
    /** @var Integration_client */
    protected $integrationClient;

    /** @var Integration_model */
    protected $integrationModel;

    /** @var bool */
    protected $testMode = false;

    /** @var array<string, mixed>|null */
    protected $requestServer = null;

    /** @var string|null */
    protected $requestRawBody = null;

    /** @var array<string, string>|null */
    protected $requestHeaders = null;

    /** @var array{status:int, headers:array<string, string>, body:string, json:?array<string, mixed>}|null */
    protected $lastResponse = null;

    /**
     * @param array<string, mixed> $options
     */
    public function __construct(array $options = array())
    {
        $hasDbOption = array_key_exists('db', $options);
        if (! $hasDbOption && is_callable(array(get_parent_class($this), '__construct'))) {
            parent::__construct();
        }

        $appDir = defined('APPPATH') ? rtrim(APPPATH, '/\\') . DIRECTORY_SEPARATOR : dirname(__DIR__) . DIRECTORY_SEPARATOR;

        if (! class_exists('Integration_client', false)) {
            require_once $appDir . 'libraries' . DIRECTORY_SEPARATOR . 'Integration_client.php';
        }
        if (! class_exists('Integration_model', false)) {
            require_once $appDir . 'models' . DIRECTORY_SEPARATOR . 'Integration_model.php';
        }

        $this->testMode = (bool) ($options['test_mode'] ?? $hasDbOption);

        if ($hasDbOption) {
            $dbConn = $options['db'];
            $this->integrationModel = new Integration_model($dbConn);
            $this->integrationClient = new Integration_client(array(
                'db' => $dbConn,
                'config' => isset($options['config']) && is_array($options['config']) ? $options['config'] : array(),
                'http_transport' => isset($options['http_transport']) && is_callable($options['http_transport']) ? $options['http_transport'] : null,
            ));
        } else {
            if (isset($this->load) && is_object($this->load) && method_exists($this->load, 'model')) {
                $this->load->model('Integration_model');
            }
            if (isset($this->Integration_model) && $this->Integration_model instanceof Integration_model) {
                $this->integrationModel = $this->Integration_model;
            } else {
                $this->integrationModel = new Integration_model(isset($this->db) ? $this->db : null);
            }

            $this->integrationClient = new Integration_client(array(
                'db' => isset($this->db) ? $this->db : null,
                'config' => isset($options['config']) && is_array($options['config']) ? $options['config'] : array(),
                'http_transport' => isset($options['http_transport']) && is_callable($options['http_transport']) ? $options['http_transport'] : null,
            ));
        }
    }

    /**
     * @param array<string, mixed> $server
     * @param array<string, string>|null $headers
     * @return $this
     */
    public function setRequestContext(array $server, string $rawBody = '', ?array $headers = null)
    {
        $this->requestServer = $server;
        $this->requestRawBody = $rawBody;
        $this->requestHeaders = $headers;

        return $this;
    }

    /**
     * @return array{status:int, headers:array<string, string>, body:string, json:?array<string, mixed>}|null
     */
    public function getLastResponse()
    {
        return $this->lastResponse;
    }

    /**
     * POST /integration_api/sync_event
     *
     * @return array{status:int, headers:array<string, string>, body:string, json:?array<string, mixed>}|null
     */
    public function sync_event()
    {
        $authError = $this->authenticateIncomingRequest();
        if ($authError !== null) {
            return $authError;
        }

        $server = $this->resolveServer();
        $method = strtoupper((string) ($server['REQUEST_METHOD'] ?? 'POST'));
        if ($method !== 'POST') {
            return $this->jsonResponse(array(
                'status' => 'error',
                'code' => 'method_not_allowed',
                'message' => 'Only POST method is allowed for sync_event.',
            ), 405);
        }

        $rawBody = $this->resolveRawBody();
        $payload = json_decode($rawBody, true);
        if (! is_array($payload)) {
            return $this->jsonResponse(array(
                'status' => 'error',
                'code' => 'invalid_json',
                'message' => 'Request body must be a valid JSON object.',
            ), 422);
        }

        $allowlistError = $this->validateStage1Allowlist($payload);
        if ($allowlistError !== null) {
            return $this->jsonResponse($allowlistError, 422);
        }

        try {
            @set_time_limit(120);
            $result = $this->integrationModel->syncEvent($payload, $this->integrationClient->getConfig());

            return $this->jsonResponse($result, 200);
        } catch (IntegrationValidationException $e) {
            $body = array_merge(array(
                'status' => 'error',
                'code' => $e->getErrorCode(),
                'message' => $e->getMessage(),
            ), $e->getContext());

            return $this->jsonResponse($body, $e->getHttpStatus());
        } catch (Throwable $e) {
            return $this->jsonResponse(array(
                'status' => 'error',
                'code' => 'sync_internal_error',
                'message' => $e->getMessage(),
            ), 500);
        }
    }

    /**
     * POST /integration_api/sync_master
     *
     * Layer 1: Synchronize active term master data (classes, subjects, teachers, active students).
     *
     * @return array{status:int, headers:array<string, string>, body:string, json:?array<string, mixed>}|null
     */
    public function sync_master()
    {
        $authError = $this->authenticateIncomingRequest();
        if ($authError !== null) {
            return $authError;
        }

        $server = $this->resolveServer();
        $method = strtoupper((string) ($server['REQUEST_METHOD'] ?? 'POST'));
        if ($method !== 'POST') {
            return $this->jsonResponse(array(
                'status' => 'error',
                'code' => 'method_not_allowed',
                'message' => 'Only POST method is allowed for sync_master.',
            ), 405);
        }

        $rawBody = $this->resolveRawBody();
        $payload = json_decode($rawBody, true);
        if (! is_array($payload)) {
            return $this->jsonResponse(array(
                'status' => 'error',
                'code' => 'invalid_json',
                'message' => 'Request body must be a valid JSON object.',
            ), 422);
        }

        $students = $payload['students'] ?? array();
        if (is_array($students)) {
            foreach ($students as $student) {
                if (! is_array($student)) {
                    continue;
                }
                $participantType = trim((string) ($student['participant_type'] ?? 'student'));
                if ($participantType !== 'student') {
                    return $this->jsonResponse(array(
                        'status' => 'error',
                        'code' => 'unsupported_participant_type',
                        'message' => "Participant type '{$participantType}' is not allowed in sync_master.",
                    ), 422);
                }
            }
        }

        try {
            @set_time_limit(120);
            $result = $this->integrationModel->syncMaster($payload);

            return $this->jsonResponse($result, 200);
        } catch (IntegrationValidationException $e) {
            $body = array_merge(array(
                'status' => 'error',
                'code' => $e->getErrorCode(),
                'message' => $e->getMessage(),
            ), $e->getContext());

            return $this->jsonResponse($body, $e->getHttpStatus());
        } catch (Throwable $e) {
            return $this->jsonResponse(array(
                'status' => 'error',
                'code' => 'sync_master_internal_error',
                'message' => $e->getMessage(),
            ), 500);
        }
    }

    /**
     * POST /integration_api/rename_class
     *
     * Rename a class in-place on GarudaCBT active term (or non-destructively merge into existing target).
     *
     * @return array{status:int, headers:array<string, string>, body:string, json:?array<string, mixed>}|null
     */
    public function rename_class()
    {
        $authError = $this->authenticateIncomingRequest();
        if ($authError !== null) {
            return $authError;
        }

        $server = $this->resolveServer();
        $method = strtoupper((string) ($server['REQUEST_METHOD'] ?? 'POST'));
        if ($method !== 'POST') {
            return $this->jsonResponse(array(
                'status' => 'error',
                'code' => 'method_not_allowed',
                'message' => 'Only POST method is allowed for rename_class.',
            ), 405);
        }

        $rawBody = $this->resolveRawBody();
        $payload = json_decode($rawBody, true);
        if (! is_array($payload)) {
            return $this->jsonResponse(array(
                'status' => 'error',
                'code' => 'invalid_json',
                'message' => 'Request body must be a valid JSON object.',
            ), 422);
        }

        try {
            $result = $this->integrationModel->renameClass($payload);

            return $this->jsonResponse($result, 200);
        } catch (IntegrationValidationException $e) {
            $body = array_merge(array(
                'status' => 'error',
                'code' => $e->getErrorCode(),
                'message' => $e->getMessage(),
            ), $e->getContext());

            return $this->jsonResponse($body, $e->getHttpStatus());
        } catch (Throwable $e) {
            return $this->jsonResponse(array(
                'status' => 'error',
                'code' => 'rename_class_internal_error',
                'message' => $e->getMessage(),
            ), 500);
        }
    }

    /**
     * POST /integration_api/deactivate_event
     *
     * Non-destructively deactivate synced exam schedules and banks when removed from Workspace.
     *
     * @return array{status:int, headers:array<string, string>, body:string, json:?array<string, mixed>}|null
     */
    public function deactivate_event()
    {
        $authError = $this->authenticateIncomingRequest();
        if ($authError !== null) {
            return $authError;
        }

        $server = $this->resolveServer();
        $method = strtoupper((string) ($server['REQUEST_METHOD'] ?? 'POST'));
        if ($method !== 'POST') {
            return $this->jsonResponse(array(
                'status' => 'error',
                'code' => 'method_not_allowed',
                'message' => 'Only POST method is allowed for deactivate_event.',
            ), 405);
        }

        $rawBody = $this->resolveRawBody();
        $payload = json_decode($rawBody, true);
        if (! is_array($payload)) {
            return $this->jsonResponse(array(
                'status' => 'error',
                'code' => 'invalid_json',
                'message' => 'Request body must be a valid JSON object.',
            ), 422);
        }

        $config = $this->integrationClient->getConfig();
        $enabledEventSources = is_array($config['enabled_event_sources'] ?? null)
            ? $config['enabled_event_sources']
            : array('exam_schedule', 'competition_event', 'ppdb_selection');
        $eventSource = trim((string) ($payload['event_source'] ?? 'exam_schedule'));
        if (! in_array($eventSource, $enabledEventSources, true)) {
            return $this->jsonResponse(array(
                'status' => 'error',
                'code' => 'unsupported_event_source',
                'message' => "Event source '{$eventSource}' is not enabled.",
            ), 422);
        }

        try {
            $result = $this->integrationModel->deactivateEvent($payload, $config);

            return $this->jsonResponse($result, 200);
        } catch (IntegrationValidationException $e) {
            $body = array_merge(array(
                'status' => 'error',
                'code' => $e->getErrorCode(),
                'message' => $e->getMessage(),
            ), $e->getContext());

            return $this->jsonResponse($body, $e->getHttpStatus());
        } catch (Throwable $e) {
            return $this->jsonResponse(array(
                'status' => 'error',
                'code' => 'deactivate_event_internal_error',
                'message' => $e->getMessage(),
            ), 500);
        }
    }

    /**
     * GET /integration_api/health
     *
     * @return array{status:int, headers:array<string, string>, body:string, json:?array<string, mixed>}|null
     */
    public function health()
    {
        $authError = $this->authenticateIncomingRequest();
        if ($authError !== null) {
            return $authError;
        }

        try {
            $activeTerm = $this->integrationModel->getActiveTerm();
            $outboxStats = $this->integrationModel->getOutboxStats();
            $appVersion = defined('APP_VERSION') ? (string) constant('APP_VERSION') : '1.5.3';

            return $this->jsonResponse(array(
                'status' => 'ok',
                'php_version' => PHP_VERSION,
                'app_version' => $appVersion,
                'active_term' => $activeTerm,
                'outbox_pending' => $outboxStats['pending'],
                'outbox_failed' => $outboxStats['failed'],
                'outbox_permanent_failed' => $outboxStats['permanent_failed'],
                'outbox_sent' => $outboxStats['sent'],
                'server_time_utc' => gmdate('c'),
            ), 200);
        } catch (Throwable $e) {
            return $this->jsonResponse(array(
                'status' => 'error',
                'code' => 'health_check_error',
                'message' => $e->getMessage(),
            ), 500);
        }
    }

    /**
     * POST /integration_api/retry_outbox
     *
     * @return array{status:int, headers:array<string, string>, body:string, json:?array<string, mixed>}|null
     */
    public function retry_outbox()
    {
        $authError = $this->authenticateIncomingRequest();
        if ($authError !== null) {
            return $authError;
        }

        $server = $this->resolveServer();
        $method = strtoupper((string) ($server['REQUEST_METHOD'] ?? 'POST'));
        if ($method !== 'POST') {
            return $this->jsonResponse(array(
                'status' => 'error',
                'code' => 'method_not_allowed',
                'message' => 'Only POST method is allowed for retry_outbox.',
            ), 405);
        }

        $rawBody = trim($this->resolveRawBody());
        $body = $rawBody !== '' ? json_decode($rawBody, true) : array();
        if ($rawBody !== '' && ! is_array($body)) {
            return $this->jsonResponse(array(
                'status' => 'error',
                'code' => 'invalid_json',
                'message' => 'Request body must be valid JSON.',
            ), 422);
        }

        $force = array_key_exists('force', $body) ? (bool) $body['force'] : true;
        $attemptId = isset($body['attempt_id']) && is_string($body['attempt_id']) && trim($body['attempt_id']) !== ''
            ? trim($body['attempt_id'])
            : null;
        $limit = isset($body['limit']) ? max(1, min(500, (int) $body['limit'])) : 50;

        try {
            $dueRows = $this->integrationModel->getDueOutbox($limit, $attemptId, $force);
            $sent = 0;
            $failed = 0;
            $permanentFailed = 0;

            foreach ($dueRows as $row) {
                $payload = json_decode((string) ($row['payload_json'] ?? ''), true);
                if (! is_array($payload)) {
                    $this->integrationModel->markOutboxFailed(
                        (int) $row['id'],
                        'Invalid outbox payload_json.',
                        (int) ($row['attempts'] ?? 0),
                        true
                    );
                    $failed++;
                    $permanentFailed++;
                    continue;
                }

                $resp = $this->integrationClient->sendResult($payload, null);
                if (! empty($resp['ok'])) {
                    $this->integrationModel->markOutboxSent((int) $row['id']);
                    $sent++;
                } else {
                    $httpStatus = (int) ($resp['status'] ?? 0);
                    $errorParts = array();
                    $rawError = trim((string) ($resp['error'] ?? ''));
                    if ($rawError !== '') {
                        $errorParts[] = $rawError;
                    }
                    if (is_array($resp['json'] ?? null)) {
                        $jsonCode = trim((string) ($resp['json']['code'] ?? ''));
                        $jsonMessage = trim((string) ($resp['json']['message'] ?? ''));
                        if ($jsonCode !== '') {
                            $errorParts[] = $jsonCode;
                        }
                        if ($jsonMessage !== '') {
                            $errorParts[] = $jsonMessage;
                        }
                    }
                    $errorDetail = $errorParts !== array()
                        ? implode(': ', array_values(array_unique($errorParts)))
                        : ('HTTP ' . $httpStatus);
                    $permanent = ($httpStatus === 422);

                    $this->integrationModel->markOutboxFailed(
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

            return $this->jsonResponse(array(
                'status' => 'ok',
                'processed' => count($dueRows),
                'sent' => $sent,
                'failed' => $failed,
                'permanent_failed' => $permanentFailed,
            ), 200);
        } catch (Throwable $e) {
            return $this->jsonResponse(array(
                'status' => 'error',
                'code' => 'retry_outbox_error',
                'message' => $e->getMessage(),
            ), 500);
        }
    }

    /**
     * @return array{status:int, headers:array<string, string>, body:string, json:?array<string, mixed>}|null
     */
    protected function authenticateIncomingRequest()
    {
        $server = $this->resolveServer();
        $rawBody = $this->resolveRawBody();
        $verification = $this->integrationClient->verifyIncomingRequest($server, $rawBody, $this->requestHeaders);

        if (empty($verification['ok'])) {
            $status = (int) ($verification['status'] ?? 401);

            return $this->jsonResponse(array(
                'status' => 'error',
                'code' => (string) ($verification['code'] ?? 'unauthorized'),
                'message' => (string) ($verification['message'] ?? 'HMAC authentication failed.'),
            ), $status);
        }

        return null;
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>|null
     */
    protected function validateStage1Allowlist(array $payload)
    {
        $config = $this->integrationClient->getConfig();
        $enabledEventSources = is_array($config['enabled_event_sources'] ?? null)
            ? $config['enabled_event_sources']
            : array('exam_schedule', 'competition_event', 'ppdb_selection');
        $enabledAudienceTypes = is_array($config['enabled_audience_types'] ?? null)
            ? $config['enabled_audience_types']
            : array('internal_student', 'external_participant');
        $enabledParticipantTypes = is_array($config['enabled_participant_types'] ?? null)
            ? $config['enabled_participant_types']
            : array('student', 'competition_participant', 'ppdb_applicant');

        $eventSource = trim((string) ($payload['event_source'] ?? ''));
        if (! in_array($eventSource, $enabledEventSources, true)) {
            return array(
                'status' => 'error',
                'code' => 'unsupported_event_source',
                'message' => "Event source '{$eventSource}' is not enabled.",
            );
        }

        $audienceType = trim((string) ($payload['audience_type'] ?? ''));
        if (! in_array($audienceType, $enabledAudienceTypes, true)) {
            return array(
                'status' => 'error',
                'code' => 'unsupported_audience_type',
                'message' => "Audience type '{$audienceType}' is not enabled.",
            );
        }

        $participants = $payload['participants'] ?? array();
        if (is_array($participants)) {
            foreach ($participants as $participant) {
                if (! is_array($participant)) {
                    continue;
                }
                $participantType = trim((string) ($participant['participant_type'] ?? ''));
                if (! in_array($participantType, $enabledParticipantTypes, true)) {
                    return array(
                        'status' => 'error',
                        'code' => 'unsupported_participant_type',
                        'message' => "Participant type '{$participantType}' is not enabled.",
                    );
                }
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    protected function resolveServer()
    {
        return $this->requestServer !== null ? $this->requestServer : $_SERVER;
    }

    /**
     * @return string
     */
    protected function resolveRawBody()
    {
        if ($this->requestRawBody !== null) {
            return $this->requestRawBody;
        }

        $body = file_get_contents('php://input');

        return $body !== false ? $body : '';
    }

    /**
     * @param array<string, mixed> $data
     * @return array{status:int, headers:array<string, string>, body:string, json:?array<string, mixed>}|null
     */
    protected function jsonResponse(array $data, int $status)
    {
        $encoded = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $body = $encoded !== false ? $encoded : '{"status":"error","code":"json_encode_failed"}';
        $headers = array(
            'Content-Type' => 'application/json; charset=utf-8',
            'Cache-Control' => 'private, no-store, max-age=0',
        );

        $this->lastResponse = array(
            'status' => $status,
            'headers' => $headers,
            'body' => $body,
            'json' => $data,
        );

        if ($this->testMode) {
            return $this->lastResponse;
        }

        if (! headers_sent()) {
            http_response_code($status);
            foreach ($headers as $name => $value) {
                header($name . ': ' . $value);
            }
        }

        echo $body;

        return null;
    }
}
