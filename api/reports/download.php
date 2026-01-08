<?php

require_once __DIR__ . '/../utils/bootstrap.php';

$type = strtolower(trim((string) ($_GET['type'] ?? '')));
$allowed = [
    'campaign' => 'campaign.csv',
    'creative' => 'creative.csv',
    'demographics' => 'demographics.csv',
];

if ($type === '') {
    error_response('CSV type is required.', 400);
}

if (!isset($allowed[$type])) {
    error_response('Invalid CSV type.', 400);
}

$repo = get_csv_repository();
$bundle = $repo->getActiveBundle();
if (!$bundle || empty($bundle['bundle_id'])) {
    error_response('No active CSV bundle uploaded yet.', 404);
}

$path = $repo->getPath($type);
if ($path === '' || !is_file($path)) {
    error_response('CSV file not found.', 404);
}

$bundleId = (string) $bundle['bundle_id'];
$bundleRepo = get_bundle_repository();
$meta = $bundleRepo->readBundleMeta($bundleId);
$fallbackName = $allowed[$type];
$downloadName = $fallbackName;

if ($meta && isset($meta['files'][$type])) {
    $candidate = trim((string) $meta['files'][$type]);
    if ($candidate !== '') {
        $downloadName = $candidate;
    }
}

$downloadName = basename(str_replace('\\', '/', $downloadName));
if ($downloadName === '' || $downloadName === '.' || $downloadName === '..') {
    $downloadName = $fallbackName;
}

$asciiName = preg_replace('/[^A-Za-z0-9._-]/', '_', $downloadName);
if ($asciiName === '' || $asciiName === '.' || $asciiName === '..') {
    $asciiName = $fallbackName;
}

$handle = fopen($path, 'rb');
if ($handle === false) {
    error_response('Unable to read CSV file.', 500);
}

$stat = fstat($handle);
$size = is_array($stat) && isset($stat['size']) ? (int) $stat['size'] : null;

if (ob_get_level()) {
    ob_end_clean();
}

header('Content-Type: text/csv; charset=utf-8');
header('X-Content-Type-Options: nosniff');
if ($size !== null) {
    header('Content-Length: ' . $size);
}
header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: no-cache');
header(
    'Content-Disposition: attachment; filename="'
    . addcslashes($asciiName, "\"\\")
    . '"; filename*=UTF-8\'\''
    . rawurlencode($downloadName)
);

app_log_info('API', 'ReportsDownload', 'CsvDownload', 'CSV download started.', [
    'type' => $type,
    'bundle_id' => $bundleId,
    'filename' => $downloadName,
    'size' => $size,
]);

fpassthru($handle);
fclose($handle);
exit;
