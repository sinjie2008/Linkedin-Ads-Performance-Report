<?php

require_once __DIR__ . '/../../backend/CsvRepository.php';

function get_csv_repository(): CsvRepository
{
    static $repo = null;
    if ($repo === null) {
        $repo = new CsvRepository(__DIR__ . '/../../storage/csv');
    }
    return $repo;
}
