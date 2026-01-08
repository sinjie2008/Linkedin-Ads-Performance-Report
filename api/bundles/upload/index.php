<?php

require_once __DIR__ . '/../../utils/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    error_response('Invalid request method.', 405);
}

$required = ['campaign', 'creative', 'demographics'];
$uploads = [];
$errors = [];
$missing = [];

foreach ($required as $key) {
    if (!isset($_FILES[$key])) {
        $missing[] = $key;
        continue;
    }

    $file = $_FILES[$key];
    if ($file['error'] !== UPLOAD_ERR_OK) {
        $errors[$key] = 'Upload failed.';
        continue;
    }

    $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if ($extension !== 'csv') {
        $errors[$key] = 'Only CSV files are allowed.';
        continue;
    }

    if (isset($file['size']) && (int) $file['size'] <= 0) {
        $errors[$key] = 'CSV file is empty.';
        continue;
    }

    $uploads[$key] = $file;
}

if (!empty($missing) || !empty($errors)) {
    error_response('Campaign, Creative, and Demographics CSV files are required.', 400, [
        'missing' => $missing,
        'errors' => $errors,
    ]);
}

$bundleRepo = get_bundle_repository();
$bundleId = $bundleRepo->generateBundleId();
$createdAt = gmdate('Y-m-d H:i:s');
$bundleDir = $bundleRepo->getBundlePath($bundleId);

if (!is_dir($bundleDir) && !@mkdir($bundleDir, 0775, true) && !is_dir($bundleDir)) {
    error_response('Failed to create bundle directory.', 500);
}

$targets = [
    'campaign' => $bundleDir . DIRECTORY_SEPARATOR . 'campaign.csv',
    'creative' => $bundleDir . DIRECTORY_SEPARATOR . 'creative.csv',
    'demographics' => $bundleDir . DIRECTORY_SEPARATOR . 'demographics.csv',
];

$stored = [];
foreach ($uploads as $key => $file) {
    $target = $targets[$key];
    if (!move_uploaded_file($file['tmp_name'], $target)) {
        foreach ($stored as $path) {
            @unlink($path);
        }
        @rmdir($bundleDir);
        error_response('Failed to store uploaded files.', 500);
    }
    $stored[] = $target;
}

$bundleRecord = [
    'bundle_id' => $bundleId,
    'created_at' => $createdAt,
    'status' => 'active',
    'files' => [
        'campaign' => $uploads['campaign']['name'] ?? 'campaign.csv',
        'creative' => $uploads['creative']['name'] ?? 'creative.csv',
        'demographics' => $uploads['demographics']['name'] ?? 'demographics.csv',
    ],
];

if (!$bundleRepo->writeBundleMeta($bundleId, $bundleRecord)) {
    foreach ($stored as $path) {
        @unlink($path);
    }
    @rmdir($bundleDir);
    error_response('Failed to write bundle metadata.', 500);
}

if (!$bundleRepo->appendBundle($bundleRecord)) {
    foreach ($stored as $path) {
        @unlink($path);
    }
    @unlink($bundleDir . DIRECTORY_SEPARATOR . 'meta.json');
    @rmdir($bundleDir);
    error_response('Failed to update bundle index.', 500);
}

if ($bundleRepo->updateBundleStatus($bundleId, 'active') === null) {
    error_response('Failed to activate uploaded bundle.', 500);
}

app_log_info('API', 'Bundles', 'UploadComplete', 'CSV bundle uploaded.', [
    'bundle_id' => $bundleId,
    'files' => array_map(function ($file) {
        return $file['name'] ?? '';
    }, $uploads),
]);

json_response([
    'success' => true,
    'message' => 'CSV bundle uploaded successfully.',
    'data' => [
        'bundle_id' => $bundleId,
        'created_at' => $createdAt,
        'status' => 'active',
        'files' => $bundleRecord['files'],
    ],
]);
