<?php

require_once __DIR__ . '/../utils/bootstrap.php';

$settingsRepo = new SettingsRepository(__DIR__ . '/../../storage/settings');
$settings = $settingsRepo->getGeminiSettings();
$enabled = $settings['enabled'];
$hasKey = $settings['api_key'] !== '';

app_log_info('API', 'Settings', 'StatusReady', 'Gemini settings status loaded.', [
    'enabled' => $enabled,
    'has_key' => $hasKey,
]);

json_response([
    'success' => true,
    'data' => [
        'enabled' => $enabled,
        'has_key' => $hasKey,
    ],
]);
