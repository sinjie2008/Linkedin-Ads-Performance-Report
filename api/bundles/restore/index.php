<?php

require_once __DIR__ . '/../../utils/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    error_response('Invalid request method.', 405);
}

$payload = $_POST;
if (empty($payload)) {
    $raw = file_get_contents('php://input');
    $decoded = json_decode($raw, true);
    if (is_array($decoded)) {
        $payload = $decoded;
    }
}

$bundleId = isset($payload['bundle_id']) ? trim((string) $payload['bundle_id']) : '';
if ($bundleId === '') {
    error_response('bundle_id is required.', 400);
}

$bundleRepo = get_bundle_repository();
$updated = $bundleRepo->updateBundleStatus($bundleId, 'active');

if ($updated === null) {
    error_response('Bundle not found.', 404);
}

app_log_info('API', 'Bundles', 'RestoreComplete', 'Bundle restored.', [
    'bundle_id' => $bundleId,
]);

json_response([
    'success' => true,
    'message' => 'Bundle restored.',
    'data' => [
        'bundle' => $updated,
    ],
]);
