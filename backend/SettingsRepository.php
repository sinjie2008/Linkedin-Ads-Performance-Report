<?php

class SettingsRepository
{
    private string $settingsPath;

    public function __construct(string $settingsPath)
    {
        $this->settingsPath = rtrim($settingsPath, DIRECTORY_SEPARATOR);
    }

    public function getGeminiSettings(): array
    {
        $path = $this->settingsPath . DIRECTORY_SEPARATOR . 'gemini.json';
        if (!is_file($path)) {
            app_log_info('BACKEND', 'SettingsRepository', 'SettingsMissing', 'Gemini settings file missing.', [
                'file' => basename($path),
            ]);
            return [
                'enabled' => false,
                'api_key' => '',
            ];
        }

        $raw = file_get_contents($path);
        if ($raw === false) {
            app_log_error('BACKEND', 'SettingsRepository', 'SettingsReadFailed', 'Failed to read Gemini settings file.', [
                'file' => basename($path),
            ]);
            return [
                'enabled' => false,
                'api_key' => '',
            ];
        }

        $data = json_decode($raw, true);
        if (!is_array($data)) {
            app_log_error('BACKEND', 'SettingsRepository', 'SettingsParseFailed', 'Failed to parse Gemini settings file.', [
                'file' => basename($path),
            ]);
            return [
                'enabled' => false,
                'api_key' => '',
            ];
        }

        $settings = [
            'enabled' => !empty($data['enabled']),
            'api_key' => isset($data['api_key']) ? (string) $data['api_key'] : '',
        ];

        app_log_debug('BACKEND', 'SettingsRepository', 'SettingsLoaded', 'Gemini settings loaded.', [
            'enabled' => $settings['enabled'],
            'has_key' => $settings['api_key'] !== '',
        ]);

        return $settings;
    }

    public function saveGeminiSettings(string $apiKey, bool $enabled): bool
    {
        $path = $this->settingsPath . DIRECTORY_SEPARATOR . 'gemini.json';
        app_log_info('BACKEND', 'SettingsRepository', 'SettingsSaveStart', 'Saving Gemini settings.', [
            'enabled' => $enabled,
            'has_key' => $apiKey !== '',
        ]);

        $payload = json_encode([
            'enabled' => $enabled,
            'api_key' => $apiKey,
            'updated_at' => date('Y-m-d H:i:s'),
        ], JSON_PRETTY_PRINT);

        if ($payload === false) {
            app_log_error('BACKEND', 'SettingsRepository', 'SettingsEncodeFailed', 'Failed to encode Gemini settings.', [
                'file' => basename($path),
            ]);
            return false;
        }

        $result = file_put_contents($path, $payload, LOCK_EX);
        if ($result === false) {
            app_log_error('BACKEND', 'SettingsRepository', 'SettingsWriteFailed', 'Failed to write Gemini settings file.', [
                'file' => basename($path),
            ]);
            return false;
        }

        $this->lockDownFile($path);
        app_log_info('BACKEND', 'SettingsRepository', 'SettingsSaved', 'Gemini settings saved.', [
            'file' => basename($path),
        ]);

        return true;
    }

    private function lockDownFile(string $path): void
    {
        if (DIRECTORY_SEPARATOR === '/') {
            @chmod($path, 0600);
        }
    }
}
