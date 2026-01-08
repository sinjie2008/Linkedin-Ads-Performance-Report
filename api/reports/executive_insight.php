<?php

require_once __DIR__ . '/../utils/bootstrap.php';

$repo = get_csv_repository();
$summary = [
    'spend' => 0.0,
    'impressions' => 0,
    'clicks' => 0,
    'ctr' => 0.0,
    'cpc' => 0.0,
    'leads' => 0,
    'cpl' => null,
];
$notes = [];

if ($repo->hasCsv('campaign')) {
    $rows = $repo->loadCampaign();
    $service = new CampaignService();
    $report = $service->buildReport($rows);
    $summary = $report['summary'];
} else {
    app_log_warn('API', 'ReportsExecutiveInsight', 'DataUnavailable', 'Active CSV bundle not available for insight.');
    $notes[] = 'No active CSV bundle available.';
}

$settingsRepo = new SettingsRepository(__DIR__ . '/../../storage/settings');
$aiService = new AiInsightService($settingsRepo);
$insight = $aiService->buildInsight($summary, $notes);

app_log_info('API', 'ReportsExecutiveInsight', 'InsightReady', 'Executive insight generated.', [
    'source' => $insight['source'] ?? 'system',
]);

json_response([
    'success' => true,
    'data' => $insight,
]);
