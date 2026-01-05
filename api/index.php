<?php

require_once __DIR__ . '/utils/bootstrap.php';

json_response([
    'success' => true,
    'message' => 'LinkedIn Executive Dashboard API',
    'endpoints' => [
        'uploads' => [
            'campaign' => '/api/uploads/upload_campaign.php',
            'creative' => '/api/uploads/upload_creative.php',
            'demographics' => '/api/uploads/upload_demographics.php',
        ],
        'reports' => [
            'overview' => '/api/reports/overview.php',
            'campaign' => '/api/reports/campaign.php',
            'creative' => '/api/reports/creative.php',
            'demographics' => '/api/reports/demographics.php',
            'executive_insight' => '/api/reports/executive_insight.php',
            'status' => '/api/reports/status.php',
        ],
        'settings' => [
            'save_gemini_key' => '/api/settings/save_gemini_key.php',
            'status' => '/api/settings/status.php',
        ],
        'logs' => [
            'frontend' => '/api/logs/frontend.php',
        ],
    ],
]);
