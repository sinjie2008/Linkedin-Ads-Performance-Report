<?php

require_once __DIR__ . '/../utils/bootstrap.php';

$repo = get_csv_repository();
if (!$repo->hasCsv('demographics')) {
    app_log_warn('API', 'ReportsDemographics', 'DataUnavailable', 'Demographics CSV not available.');
    json_response([
        'success' => true,
        'data' => [
            'available' => false,
            'message' => 'No active CSV bundle uploaded yet.',
            'sections' => [],
        ],
    ]);
}

$meta = $repo->getMeta('demographics');
$raw = $repo->loadDemographicsRaw();
if ($raw === '') {
    app_log_warn('API', 'ReportsDemographics', 'DataReadFailed', 'Demographics CSV could not be read.');
    json_response([
        'success' => true,
        'data' => [
            'available' => false,
            'message' => 'Demographics CSV could not be read from the active bundle.',
            'sections' => [],
            'meta' => $meta,
        ],
    ]);
}

$rows = $repo->loadDemographics();
$service = new DemographicService();
$report = $service->buildReport($rows);

app_log_info('API', 'ReportsDemographics', 'ReportReady', 'Demographics report generated.', [
    'rows' => count($rows),
]);

json_response([
    'success' => true,
    'data' => [
        'available' => true,
        'sections' => $report['sections'],
        'raw' => $raw,
        'meta' => $meta,
    ],
]);
