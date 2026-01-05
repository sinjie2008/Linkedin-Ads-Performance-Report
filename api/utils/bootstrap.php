<?php

require_once __DIR__ . '/logger.php';
require_once __DIR__ . '/response.php';
require_once __DIR__ . '/csv_loader.php';
require_once __DIR__ . '/calculator.php';
require_once __DIR__ . '/../../backend/CampaignService.php';
require_once __DIR__ . '/../../backend/CreativeService.php';
require_once __DIR__ . '/../../backend/DemographicService.php';
require_once __DIR__ . '/../../backend/DateRangeService.php';
require_once __DIR__ . '/../../backend/SettingsRepository.php';
require_once __DIR__ . '/../../backend/AiInsightService.php';

$requestContext = app_request_context();
app_register_shutdown_logger();
app_log_info('API', 'Bootstrap', 'RequestReceived', 'Incoming request.', [
    'method' => $requestContext['method'],
    'path' => $requestContext['path'],
    'ip' => $requestContext['ip'],
]);
app_log_debug('API', 'Bootstrap', 'EnvironmentDetected', 'Environment detected.', [
    'env' => app_env(),
    'log_level' => app_log_level_label(app_log_threshold()),
]);
