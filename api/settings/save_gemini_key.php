<?php

require_once __DIR__ . '/../utils/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    error_response('Invalid request method.', 405);
}

$payload = $_POST;
if (empty($payload)) {
    $raw = file_get_contents('php://input');
    $decoded = json_decode($raw, true);
    if (is_array($decoded)) {
        $payload = $decoded;
    }
}

$apiKey = isset($payload['api_key']) ? trim((string) $payload['api_key']) : '';
$enabled = isset($payload['enabled']) ? filter_var($payload['enabled'], FILTER_VALIDATE_BOOLEAN) : false;

if ($apiKey === '') {
    $enabled = false;
}

app_log_info('API', 'Settings', 'SaveRequested', 'Gemini settings save requested.', [
    'enabled' => $enabled,
    'has_key' => $apiKey !== '',
]);

$settingsRepo = new SettingsRepository(__DIR__ . '/../../storage/settings');
$success = $settingsRepo->saveGeminiSettings($apiKey, $enabled);

if (!$success) {
    error_response('Failed to save Gemini settings.', 500);
}

app_log_info('API', 'Settings', 'SaveComplete', 'Gemini settings saved.', [
    'enabled' => $enabled,
    'has_key' => $apiKey !== '',
]);

json_response([
    'success' => true,
    'message' => 'Gemini settings saved.',
    'data' => [
        'enabled' => $enabled,
        'has_key' => $apiKey !== '',
    ],
]);
