<?php

require_once __DIR__ . '/../utils/bootstrap.php';

$repo = get_csv_repository();
if (!$repo->hasCsv('campaign')) {
    app_log_warn('API', 'ReportsCampaign', 'DataUnavailable', 'Campaign CSV not available.');
    json_response([
        'success' => true,
        'data' => [
            'available' => false,
            'message' => 'No active CSV bundle uploaded yet.',
            'summary' => null,
            'rows' => [],
            'trend' => [
                'labels' => [],
                'spend' => [],
                'impressions' => [],
                'clicks' => [],
                'ctr' => [],
                'leads' => [],
                'cpl' => [],
                'conversion_rate' => [],
                'roi' => [],
            ],
            'objectives' => ['labels' => [], 'values' => []],
            'date_range' => ['min' => null, 'max' => null],
        ],
    ]);
}

$rows = $repo->loadCampaign();
$service = new CampaignService();
$report = $service->buildReport($rows);
$dateRangeService = new DateRangeService();
$dateRange = $dateRangeService->detectRange($rows, [
    'Start Date (in UTC)',
    'Campaign Start Date',
    'Start Date',
]);

app_log_info('API', 'ReportsCampaign', 'ReportReady', 'Campaign report generated.', [
    'rows' => count($rows),
]);

json_response([
    'success' => true,
    'data' => [
        'available' => true,
        'summary' => $report['summary'],
        'rows' => $report['rows'],
        'trend' => $report['trend'],
        'objectives' => $report['objectives'],
        'date_range' => ['min' => $dateRange['min'], 'max' => $dateRange['max']],
    ],
]);
