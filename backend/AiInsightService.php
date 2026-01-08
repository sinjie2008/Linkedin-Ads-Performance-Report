<?php

class AiInsightService
{
    private SettingsRepository $settings;

    public function __construct(SettingsRepository $settings)
    {
        $this->settings = $settings;
    }

    public function buildInsight(array $summary, array $notes = []): array
    {
        $settings = $this->settings->getGeminiSettings();
        $enabled = $settings['enabled'];
        $apiKey = $settings['api_key'];

        app_log_info('BACKEND', 'AiInsightService', 'InsightRequested', 'Insight build requested.', [
            'enabled' => $enabled,
            'has_key' => $apiKey !== '',
            'notes' => count($notes),
        ]);

        if (!$enabled || $apiKey === '') {
            app_log_info('BACKEND', 'AiInsightService', 'InsightFallback', 'Using fallback insight.', [
                'reason' => $enabled ? 'missing_key' : 'disabled',
            ]);
            return [
                'source' => 'system',
                'insight' => $this->fallbackInsight($summary, $notes),
                'note' => $enabled ? 'Gemini API key missing.' : 'AI insight disabled.',
            ];
        }

        $prompt = $this->buildPrompt($summary, $notes);
        $result = $this->callGemini($apiKey, $prompt);

        if ($result['ok'] === false) {
            app_log_warn('BACKEND', 'AiInsightService', 'InsightFailed', 'AI insight failed; using fallback.', [
                'error' => $result['error'],
            ]);
            return [
                'source' => 'system',
                'insight' => $this->fallbackInsight($summary, $notes),
                'note' => $result['error'],
            ];
        }

        app_log_info('BACKEND', 'AiInsightService', 'InsightReady', 'AI insight generated.', [
            'source' => 'ai',
        ]);

        return [
            'source' => 'ai',
            'insight' => $result['text'],
            'note' => null,
        ];
    }

    public function testGemini(string $apiKey): array
    {
        if ($apiKey === '') {
            return ['ok' => false, 'error' => 'Gemini API key is missing.'];
        }

        $prompt = 'Reply with "OK".';
        return $this->callGemini($apiKey, $prompt);
    }

    private function buildPrompt(array $summary, array $notes): string
    {
        $lines = [];
        $lines[] = 'You are an executive reporting assistant for a CEO.';
        $lines[] = 'Summarize performance, highlight risks, and recommend next actions.';
        $lines[] = 'Use plain English, short paragraphs, no numbers you did not receive.';
        $lines[] = '';
        $lines[] = 'Performance summary:';
        $lines[] = '- Spend: ' . $summary['spend'];
        $lines[] = '- Impressions: ' . $summary['impressions'];
        $lines[] = '- Clicks: ' . $summary['clicks'];
        $lines[] = '- CTR (%): ' . $summary['ctr'];
        $lines[] = '- CPC: ' . $summary['cpc'];
        $lines[] = '- Leads: ' . $summary['leads'];
        $lines[] = '- CPL: ' . ($summary['cpl'] === null ? 'n/a' : $summary['cpl']);

        if (!empty($notes)) {
            $lines[] = '';
            $lines[] = 'Notes:';
            foreach ($notes as $note) {
                $lines[] = '- ' . $note;
            }
        }

        return implode("\n", $lines);
    }

    private function callGemini(string $apiKey, string $prompt): array
    {
        if (!function_exists('curl_init')) {
            app_log_error('BACKEND', 'AiInsightService', 'GeminiUnavailable', 'cURL extension is not available.');
            return ['ok' => false, 'error' => 'cURL extension is not available on the server.'];
        }

        $endpoint = 'https://generativelanguage.googleapis.com/v1beta/models/gemini-1.5-pro:generateContent';
        $payload = json_encode([
            'contents' => [
                [
                    'role' => 'user',
                    'parts' => [
                        ['text' => $prompt],
                    ],
                ],
            ],
        ]);

        if ($payload === false) {
            app_log_error('BACKEND', 'AiInsightService', 'GeminiPayloadError', 'Failed to encode AI request payload.', [
                'prompt_chars' => strlen($prompt),
            ]);
            return ['ok' => false, 'error' => 'AI prompt encoding failed.'];
        }

        $ch = curl_init();
        $start = microtime(true);
        curl_setopt($ch, CURLOPT_URL, $endpoint . '?key=' . urlencode($apiKey));
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
        curl_setopt($ch, CURLOPT_TIMEOUT, 15);

        $response = curl_exec($ch);
        $error = curl_error($ch);
        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $durationMs = round((microtime(true) - $start) * 1000, 2);

        if ($response === false) {
            app_log_error('BACKEND', 'AiInsightService', 'GeminiRequestFailed', 'AI request failed.', [
                'error' => $error,
                'status' => $status,
                'duration_ms' => $durationMs,
            ]);
            return ['ok' => false, 'error' => 'AI request failed: ' . $error];
        }

        if ($status < 200 || $status >= 300) {
            app_log_warn('BACKEND', 'AiInsightService', 'GeminiBadStatus', 'AI request returned non-2xx status.', [
                'status' => $status,
                'duration_ms' => $durationMs,
            ]);
            return ['ok' => false, 'error' => 'AI request returned status ' . $status . '.'];
        }

        $decoded = json_decode($response, true);
        if (!is_array($decoded)) {
            app_log_error('BACKEND', 'AiInsightService', 'GeminiParseError', 'Failed to parse AI response.', [
                'status' => $status,
                'duration_ms' => $durationMs,
            ]);
            return ['ok' => false, 'error' => 'AI response parsing failed.'];
        }

        $text = $decoded['candidates'][0]['content']['parts'][0]['text'] ?? '';
        $text = trim((string) $text);
        if ($text === '') {
            app_log_warn('BACKEND', 'AiInsightService', 'GeminiEmpty', 'AI returned empty insight.', [
                'status' => $status,
                'duration_ms' => $durationMs,
            ]);
            return ['ok' => false, 'error' => 'AI returned empty insight.'];
        }

        app_log_info('BACKEND', 'AiInsightService', 'GeminiSuccess', 'AI request completed.', [
            'status' => $status,
            'duration_ms' => $durationMs,
            'response_chars' => strlen($text),
        ]);

        return ['ok' => true, 'text' => $text];
    }

    private function fallbackInsight(array $summary, array $notes): string
    {
        $lines = [];
        if ($summary['spend'] <= 0) {
            $lines[] = 'No spend recorded yet. Upload campaign data to unlock performance insights.';
            return implode("\n", $lines);
        }

        $lines[] = 'Performance is stable with spend and engagement tracking available.';

        if ($summary['ctr'] < 0.5) {
            $lines[] = 'Engagement is low. Review targeting and refresh creative.';
        } elseif ($summary['ctr'] >= 1.0) {
            $lines[] = 'Engagement is healthy. Consider scaling top campaigns.';
        }

        if ($summary['leads'] <= 0) {
            $lines[] = 'Lead volume is not measurable yet. Confirm lead capture and optimize forms.';
        } elseif ($summary['cpl'] !== null && $summary['cpl'] <= 50) {
            $lines[] = 'Lead efficiency is strong. Protect budget on best performers.';
        }

        if (!empty($notes)) {
            $lines[] = 'Notes: ' . implode(' ', $notes);
        }

        return implode("\n", $lines);
    }
}
