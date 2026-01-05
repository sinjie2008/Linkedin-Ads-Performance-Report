<?php

require_once __DIR__ . '/../utils/bootstrap.php';

$settingsRepo = new SettingsRepository(__DIR__ . '/../../storage/settings');
$settings = $settingsRepo->getGeminiSettings();

json_response([
    'success' => true,
    'data' => [
        'enabled' => $settings['enabled'],
        'has_key' => $settings['api_key'] !== '',
    ],
]);
