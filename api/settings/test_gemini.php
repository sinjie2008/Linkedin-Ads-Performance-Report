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

$inputKey = isset($payload['api_key']) ? trim((string) $payload['api_key']) : '';

$settingsRepo = new SettingsRepository(__DIR__ . '/../../storage/settings');
$settings = $settingsRepo->getGeminiSettings();
$apiKey = $inputKey !== '' ? $inputKey : $settings['api_key'];
$usedSavedKey = $inputKey === '';

if ($apiKey === '') {
    error_response('Gemini API key is missing.', 400);
}

app_log_info('API', 'Settings', 'TestRequested', 'Gemini API test requested.', [
    'enabled' => $settings['enabled'],
    'use_saved_key' => $usedSavedKey,
    'has_input_key' => $inputKey !== '',
]);

$aiService = new AiInsightService($settingsRepo);
$start = microtime(true);
$result = $aiService->testGemini($apiKey);
$durationMs = round((microtime(true) - $start) * 1000, 2);

if (!($result['ok'] ?? false)) {
    $errorMessage = isset($result['error']) ? (string) $result['error'] : 'Unknown error.';
    app_log_warn('API', 'Settings', 'TestFailed', 'Gemini API test failed.', [
        'duration_ms' => $durationMs,
        'error' => $errorMessage,
    ]);
    error_response('Gemini API test failed.', 502, ['error' => $errorMessage]);
}

$responseText = isset($result['text']) ? trim((string) $result['text']) : '';
if (strlen($responseText) > 160) {
    $responseText = substr($responseText, 0, 157) . '...';
}

app_log_info('API', 'Settings', 'TestComplete', 'Gemini API test succeeded.', [
    'duration_ms' => $durationMs,
    'use_saved_key' => $usedSavedKey,
]);

json_response([
    'success' => true,
    'message' => 'Gemini API test succeeded.',
    'data' => [
        'enabled' => $settings['enabled'],
        'used_saved_key' => $usedSavedKey,
        'duration_ms' => $durationMs,
        'response_excerpt' => $responseText,
    ],
]);
