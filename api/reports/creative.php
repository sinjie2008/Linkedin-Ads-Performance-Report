<?php

require_once __DIR__ . '/../utils/bootstrap.php';

$repo = get_csv_repository();
if (!$repo->hasCsv('creative')) {
    app_log_warn('API', 'ReportsCreative', 'DataUnavailable', 'Creative CSV not available.');
    json_response([
        'success' => true,
        'data' => [
            'available' => false,
            'message' => 'No active CSV bundle uploaded yet.',
            'summary' => null,
            'rows' => [],
        ],
    ]);
}

$rows = $repo->loadCreative();
$campaignId = '';
if (isset($_GET['campaign_id'])) {
    $campaignId = trim((string) $_GET['campaign_id']);
} elseif (isset($_GET['campaignId'])) {
    $campaignId = trim((string) $_GET['campaignId']);
}

if ($campaignId !== '') {
    $rows = array_values(array_filter($rows, function ($row) use ($campaignId) {
        $value = '';
        if (isset($row['Campaign ID'])) {
            $value = $row['Campaign ID'];
        } elseif (isset($row['Campaign Id'])) {
            $value = $row['Campaign Id'];
        }
        return trim((string) $value) === $campaignId;
    }));

    app_log_debug('API', 'ReportsCreative', 'FilterApplied', 'Creative rows filtered by campaign ID.', [
        'campaign_id' => $campaignId,
        'rows' => count($rows),
    ]);
}
$service = new CreativeService();
$report = $service->buildReport($rows);

app_log_info('API', 'ReportsCreative', 'ReportReady', 'Creative report generated.', [
    'rows' => count($rows),
]);

json_response([
    'success' => true,
    'data' => [
        'available' => true,
        'summary' => $report['summary'],
        'rows' => $report['rows'],
    ],
]);
