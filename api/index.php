<?php

require_once __DIR__ . '/utils/bootstrap.php';

json_response([
    'success' => true,
    'message' => 'LinkedIn Executive Dashboard API',
    'endpoints' => [
        'bundles' => [
            'upload' => '/api/bundles/upload',
            'list' => '/api/bundles/list',
            'delete' => '/api/bundles/delete',
            'restore' => '/api/bundles/restore',
        ],
        'reports' => [
            'overview' => '/api/reports/overview.php',
            'campaign' => '/api/reports/campaign.php',
            'creative' => '/api/reports/creative.php',
            'demographics' => '/api/reports/demographics.php',
            'executive_insight' => '/api/reports/executive_insight.php',
            'status' => '/api/reports/status.php',
            'download' => '/api/reports/download.php',
        ],
        'settings' => [
            'save_gemini_key' => '/api/settings/save_gemini_key.php',
            'status' => '/api/settings/status.php',
            'test_gemini' => '/api/settings/test_gemini.php',
        ],
        'logs' => [
            'frontend' => '/api/logs/frontend.php',
        ],
    ],
]);
