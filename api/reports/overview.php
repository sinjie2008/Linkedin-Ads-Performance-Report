<?php

require_once __DIR__ . '/../utils/bootstrap.php';

$repo = get_csv_repository();
$meta = [
    'campaign' => $repo->getMeta('campaign'),
    'creative' => $repo->getMeta('creative'),
    'demographics' => $repo->getMeta('demographics'),
];

app_log_info('API', 'ReportsOverview', 'ReportRequested', 'Overview report requested.', [
    'campaign_available' => $meta['campaign']['available'],
    'creative_available' => $meta['creative']['available'],
    'demographics_available' => $meta['demographics']['available'],
]);

if (!$meta['campaign']['available']) {
    app_log_warn('API', 'ReportsOverview', 'DataUnavailable', 'Campaign CSV not available.', [
        'campaign_available' => $meta['campaign']['available'],
    ]);
    json_response([
        'success' => true,
        'data' => [
            'available' => false,
            'message' => 'No active CSV bundle uploaded yet. Upload a bundle to unlock KPIs and charts.',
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
            'status' => $meta,
        ],
    ]);
}

$rows = $repo->loadCampaign();
$service = new CampaignService();
$report = $service->buildReport($rows);
$dateRangeService = new DateRangeService();
$dataRange = $dateRangeService->detectRange($rows, [
    'Start Date (in UTC)',
    'Campaign Start Date',
    'Start Date',
]);
$reportRange = $dateRangeService->detectReportRangeFromRaw($repo->loadRaw('campaign'));
$reportStart = $dataRange['min'] ?? $reportRange['min'];
$reportEnd = $reportRange['max'] ?? $dataRange['max'];
if ($reportEnd !== null && $dataRange['max'] !== null && $reportEnd < $dataRange['max']) {
    $reportEnd = $dataRange['max'];
}
$campaignCount = count($report['rows']);
$creativeCount = null;
if ($meta['creative']['available']) {
    $creativeRows = $repo->loadCreative();
    $creativeService = new CreativeService();
    $creativeReport = $creativeService->buildReport($creativeRows);
    $creativeCount = count($creativeReport['rows']);
}

app_log_info('API', 'ReportsOverview', 'ReportReady', 'Overview report generated.', [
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
        'date_range' => ['min' => $reportStart, 'max' => $reportEnd],
        'counts' => [
            'campaigns' => $campaignCount,
            'creatives' => $creativeCount,
        ],
        'status' => $meta,
    ],
]);
