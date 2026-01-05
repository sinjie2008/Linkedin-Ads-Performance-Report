<?php

require_once __DIR__ . '/../utils/bootstrap.php';

$repo = get_csv_repository();

json_response([
    'success' => true,
    'data' => [
        'campaign' => $repo->getMeta('campaign'),
        'creative' => $repo->getMeta('creative'),
        'demographics' => $repo->getMeta('demographics'),
    ],
]);
