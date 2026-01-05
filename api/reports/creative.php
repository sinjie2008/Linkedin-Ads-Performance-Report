<?php

require_once __DIR__ . '/../utils/bootstrap.php';

$repo = get_csv_repository();
if (!$repo->hasCsv('creative')) {
    app_log_warn('API', 'ReportsCreative', 'DataUnavailable', 'Creative CSV not available.');
    json_response([
        'success' => true,
        'data' => [
            'available' => false,
            'message' => 'Creative CSV not uploaded yet.',
            'summary' => null,
            'rows' => [],
        ],
    ]);
}

$rows = $repo->loadCreative();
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
