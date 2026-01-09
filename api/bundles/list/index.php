<?php

require_once __DIR__ . '/../../utils/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    error_response('Invalid request method.', 405);
}

$bundleRepo = get_bundle_repository();
$bundles = $bundleRepo->listBundles(true);
$latestActive = $bundleRepo->getLatestActiveBundle();
$bundleCount = count($bundles);
$latestActiveId = $latestActive['bundle_id'] ?? null;

app_log_info('API', 'Bundles', 'ListReady', 'Bundle list loaded.', [
    'count' => $bundleCount,
    'latest_active_bundle_id' => $latestActiveId,
]);

json_response([
    'success' => true,
    'data' => [
        'bundles' => $bundles,
        'count' => $bundleCount,
        'latest_active_bundle_id' => $latestActiveId,
    ],
]);
