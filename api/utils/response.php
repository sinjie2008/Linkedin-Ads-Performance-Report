<?php

require_once __DIR__ . '/logger.php';

function json_response(array $payload, int $status = 200): void
{
    app_request_context();
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function error_response(string $message, int $status = 400, array $details = []): void
{
    if ($status >= 500) {
        app_log_error('API', 'Response', 'ErrorResponse', 'Server error response.', [
            'status' => $status,
            'message' => $message,
            'details' => $details,
        ]);
    } else {
        app_log_warn('API', 'Response', 'ErrorResponse', 'Client error response.', [
            'status' => $status,
            'message' => $message,
            'details' => $details,
        ]);
    }

    $payload = [
        'success' => false,
        'message' => $message,
    ];

    if (!empty($details)) {
        $payload['details'] = $details;
    }

    json_response($payload, $status);
}
