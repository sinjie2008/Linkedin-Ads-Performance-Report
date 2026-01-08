<?php

require_once __DIR__ . '/../../utils/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    error_response('Invalid request method.', 405);
}

$bundleRepo = get_bundle_repository();
$bundles = $bundleRepo->listBundles(true);
$latestActive = $bundleRepo->getLatestActiveBundle();

json_response([
    'success' => true,
    'data' => [
        'bundles' => $bundles,
        'count' => count($bundles),
        'latest_active_bundle_id' => $latestActive['bundle_id'] ?? null,
    ],
]);
