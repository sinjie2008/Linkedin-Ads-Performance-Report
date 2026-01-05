<?php

require_once __DIR__ . '/../utils/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    error_response('Invalid request method.', 405);
}

$raw = file_get_contents('php://input');
$payload = json_decode($raw, true);
if (!is_array($payload)) {
    error_response('Invalid log payload.', 400);
}

$level = strtoupper(trim((string) ($payload['level'] ?? 'INFO')));
if (!isset(APP_LOG_LEVELS[$level])) {
    $level = 'INFO';
}

$module = trim((string) ($payload['module'] ?? 'Frontend'));
$action = trim((string) ($payload['action'] ?? 'Event'));
$message = trim((string) ($payload['message'] ?? ''));
if ($message === '') {
    $message = 'Client log event.';
}

$context = [];
if (isset($payload['context']) && is_array($payload['context'])) {
    $context = $payload['context'];
}

$clientTimestamp = trim((string) ($payload['timestamp'] ?? ''));
if ($clientTimestamp !== '') {
    $context['client_ts'] = $clientTimestamp;
}

if (isset($payload['env'])) {
    $context['env'] = (string) $payload['env'];
}

if (isset($payload['page'])) {
    $context['page'] = (string) $payload['page'];
}

if (isset($payload['request_id'])) {
    $context['request_id'] = (string) $payload['request_id'];
}

if (isset($payload['correlation_id'])) {
    $context['correlation_id'] = (string) $payload['correlation_id'];
}

app_log($level, 'FRONTEND', $module, $action, app_log_trim($message, 500), $context);

json_response(['success' => true]);
