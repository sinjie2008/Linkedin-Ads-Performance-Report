<?php

require_once __DIR__ . '/../../backend/BundleRepository.php';
require_once __DIR__ . '/../../backend/CsvRepository.php';

function get_bundle_repository(): BundleRepository
{
    static $repo = null;
    if ($repo === null) {
        $repo = new BundleRepository(__DIR__ . '/../../storage/csv_bundles');
    }
    return $repo;
}

function get_csv_repository(): CsvRepository
{
    static $repo = null;
    if ($repo === null) {
        $repo = new CsvRepository(get_bundle_repository());
    }
    return $repo;
}
