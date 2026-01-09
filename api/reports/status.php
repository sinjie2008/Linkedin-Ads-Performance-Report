<?php

require_once __DIR__ . '/../utils/bootstrap.php';

$repo = get_csv_repository();
$campaignMeta = $repo->getMeta('campaign');
$creativeMeta = $repo->getMeta('creative');
$demographicsMeta = $repo->getMeta('demographics');

app_log_info('API', 'ReportsStatus', 'StatusReady', 'Report status loaded.', [
    'campaign_available' => $campaignMeta['available'] ?? false,
    'creative_available' => $creativeMeta['available'] ?? false,
    'demographics_available' => $demographicsMeta['available'] ?? false,
    'bundle_id' => $campaignMeta['bundle_id'] ?? null,
]);

json_response([
    'success' => true,
    'data' => [
        'campaign' => $campaignMeta,
        'creative' => $creativeMeta,
        'demographics' => $demographicsMeta,
    ],
]);
