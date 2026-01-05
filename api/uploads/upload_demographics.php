<?php

require_once __DIR__ . '/../utils/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    error_response('Invalid request method.', 405);
}

if (!isset($_FILES['file'])) {
    error_response('No file uploaded.', 400);
}

$file = $_FILES['file'];
if ($file['error'] !== UPLOAD_ERR_OK) {
    error_response('Upload failed.', 400, ['code' => $file['error']]);
}

$extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
if ($extension !== 'csv') {
    error_response('Only CSV files are allowed.', 400);
}

$repo = get_csv_repository();
$destination = $repo->getPath('demographics');

if (!move_uploaded_file($file['tmp_name'], $destination)) {
    error_response('Failed to store uploaded file.', 500);
}

app_log_info('API', 'Uploads', 'UploadComplete', 'Demographics CSV uploaded.', [
    'type' => 'demographics',
    'file_size' => isset($file['size']) ? (int) $file['size'] : 0,
]);

json_response([
    'success' => true,
    'message' => 'Demographics CSV uploaded successfully.',
]);
