<?php

const APP_LOG_LEVELS = [
    'DEBUG' => 10,
    'INFO' => 20,
    'WARN' => 30,
    'ERROR' => 40,
    'FATAL' => 50,
];

function app_env(): string
{
    $env = getenv('APP_ENV');
    if ($env !== false && $env !== '') {
        return strtolower(trim($env));
    }

    if (!empty($_SERVER['APP_ENV'])) {
        return strtolower(trim((string) $_SERVER['APP_ENV']));
    }

    $host = (string) ($_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? '');
    $host = strtolower($host);
    if ($host === 'localhost' || $host === '127.0.0.1' || strpos($host, 'localhost:') === 0) {
        return 'development';
    }

    return 'production';
}

function app_log_level_label(int $level): string
{
    foreach (APP_LOG_LEVELS as $label => $value) {
        if ($value === $level) {
            return $label;
        }
    }

    return 'INFO';
}

function app_log_threshold(): int
{
    $level = getenv('LOG_LEVEL');
    if ($level === false || $level === '') {
        $level = $_SERVER['LOG_LEVEL'] ?? '';
    }

    $level = strtoupper(trim((string) $level));
    if ($level !== '' && isset(APP_LOG_LEVELS[$level])) {
        return APP_LOG_LEVELS[$level];
    }

    return app_env() === 'development' ? APP_LOG_LEVELS['DEBUG'] : APP_LOG_LEVELS['INFO'];
}

function app_log_parse_bool($value): ?bool
{
    if ($value === null) {
        return null;
    }

    $value = trim((string) $value);
    if ($value === '') {
        return null;
    }

    return filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
}

function app_log_env_flag(string $name): ?bool
{
    $value = getenv($name);
    if ($value === false || $value === '') {
        $value = $_SERVER[$name] ?? '';
    }

    return app_log_parse_bool($value);
}

function app_log_request_flag(string $name): ?bool
{
    if (!isset($_SERVER[$name])) {
        return null;
    }

    return app_log_parse_bool($_SERVER[$name]);
}

function app_log_cookie_flag(string $name): ?bool
{
    if (!isset($_COOKIE[$name])) {
        return null;
    }

    return app_log_parse_bool($_COOKIE[$name]);
}

function app_log_disabled(): bool
{
    $disabled = app_log_env_flag('LOG_DISABLED');
    if ($disabled === true) {
        return true;
    }

    $enabled = app_log_env_flag('LOG_ENABLED');
    if ($enabled === false) {
        return true;
    }

    $requestFlag = app_log_request_flag('HTTP_X_DISABLE_LOGGING');
    if ($requestFlag === true) {
        return true;
    }

    $requestFlag = app_log_request_flag('HTTP_X_LOGGING_DISABLED');
    if ($requestFlag === true) {
        return true;
    }

    $cookieFlag = app_log_cookie_flag('disable_tracking_logs');
    if ($cookieFlag === true) {
        return true;
    }

    return false;
}

function app_log_should_log(string $level): bool
{
    $level = strtoupper($level);
    if (!isset(APP_LOG_LEVELS[$level])) {
        return false;
    }

    if (app_log_disabled()) {
        return false;
    }

    return APP_LOG_LEVELS[$level] >= app_log_threshold();
}

function app_log_directory(): string
{
    $dir = getenv('LOG_DIR');
    if ($dir === false || $dir === '') {
        $dir = $_SERVER['LOG_DIR'] ?? '';
    }

    $dir = trim((string) $dir);
    if ($dir !== '') {
        return $dir;
    }

    return __DIR__ . '/../../storage/log';
}

function app_log_file_path(): string
{
    static $path = null;
    if ($path !== null) {
        return $path;
    }

    $file = getenv('LOG_FILE');
    if ($file === false || $file === '') {
        $file = $_SERVER['LOG_FILE'] ?? '';
    }

    $file = trim((string) $file);
    if ($file !== '') {
        $path = $file;
        return $path;
    }

    $path = rtrim(app_log_directory(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'app.log';
    return $path;
}

function app_log_write(string $line): void
{
    $path = app_log_file_path();
    $dir = dirname($path);
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }

    $payload = $line . PHP_EOL;
    $result = @file_put_contents($path, $payload, FILE_APPEND | LOCK_EX);
    if ($result === false) {
        error_log($line);
    }
}

function app_log_trim(string $value, int $max = 240): string
{
    $value = str_replace(["\r", "\n", "\t"], ' ', $value);
    if (strlen($value) <= $max) {
        return $value;
    }

    return substr($value, 0, $max - 3) . '...';
}

function app_log_format_value($value): string
{
    if (is_bool($value)) {
        return $value ? 'true' : 'false';
    }

    if (is_int($value) || is_float($value)) {
        return (string) $value;
    }

    if ($value === null) {
        return 'null';
    }

    if (is_array($value)) {
        $encoded = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($encoded === false) {
            return '[unserializable]';
        }
        return app_log_trim($encoded);
    }

    return app_log_trim((string) $value);
}

function app_log_sanitize_context(array $context): array
{
    $sanitized = [];
    $sensitive = ['password', 'passwd', 'token', 'secret', 'api_key', 'apikey', 'authorization'];

    foreach ($context as $key => $value) {
        $key = (string) $key;
        if ($value === null || $value === '') {
            continue;
        }

        $lower = strtolower($key);
        foreach ($sensitive as $needle) {
            if (strpos($lower, $needle) !== false) {
                $sanitized[$key] = '***';
                continue 2;
            }
        }

        $sanitized[$key] = app_log_format_value($value);
    }

    return $sanitized;
}

function app_log_format_context(array $context): string
{
    if (empty($context)) {
        return '';
    }

    $sanitized = app_log_sanitize_context($context);
    if (empty($sanitized)) {
        return '';
    }

    $parts = [];
    foreach ($sanitized as $key => $value) {
        $parts[] = $key . '=' . $value;
    }

    return implode(' ', $parts);
}

function app_log(string $level, string $layer, string $module, string $action, string $message, array $context = []): void
{
    $level = strtoupper($level);
    if (!app_log_should_log($level)) {
        return;
    }

    $layer = strtoupper($layer);
    $module = $module !== '' ? $module : 'App';
    $action = $action !== '' ? $action : 'Event';
    $timestamp = gmdate('Y-m-d\TH:i:s\Z');

    if (PHP_SAPI !== 'cli') {
        $request = app_request_context();
        if (!isset($context['correlation_id']) && isset($request['correlation_id'])) {
            $context['correlation_id'] = $request['correlation_id'];
        }
    }

    $contextText = app_log_format_context($context);
    $line = sprintf(
        '[%s] [%s] [%s] [%s] [%s] - %s',
        $timestamp,
        $level,
        $layer,
        $module,
        $action,
        $message
    );

    if ($contextText !== '') {
        $line .= ' | ' . $contextText;
    }

    app_log_write($line);
}

function app_log_debug(string $layer, string $module, string $action, string $message, array $context = []): void
{
    app_log('DEBUG', $layer, $module, $action, $message, $context);
}

function app_log_info(string $layer, string $module, string $action, string $message, array $context = []): void
{
    app_log('INFO', $layer, $module, $action, $message, $context);
}

function app_log_warn(string $layer, string $module, string $action, string $message, array $context = []): void
{
    app_log('WARN', $layer, $module, $action, $message, $context);
}

function app_log_error(string $layer, string $module, string $action, string $message, array $context = []): void
{
    app_log('ERROR', $layer, $module, $action, $message, $context);
}

function app_log_fatal(string $layer, string $module, string $action, string $message, array $context = []): void
{
    app_log('FATAL', $layer, $module, $action, $message, $context);
}

function app_generate_correlation_id(): string
{
    if (function_exists('random_bytes')) {
        try {
            return bin2hex(random_bytes(8));
        } catch (Exception $e) {
            // Fallback below.
        }
    }

    return uniqid('corr_', true);
}

function app_request_path(): string
{
    $uri = (string) ($_SERVER['REQUEST_URI'] ?? '');
    $path = parse_url($uri, PHP_URL_PATH);
    return $path !== null ? (string) $path : $uri;
}

function app_request_context(): array
{
    static $context = null;
    if ($context !== null) {
        return $context;
    }

    $incoming = (string) ($_SERVER['HTTP_X_CORRELATION_ID'] ?? $_SERVER['HTTP_X_REQUEST_ID'] ?? '');
    $incoming = preg_replace('/[^a-zA-Z0-9._-]/', '', $incoming);
    if ($incoming === '') {
        $incoming = app_generate_correlation_id();
    }

    $context = [
        'correlation_id' => $incoming,
        'start_time' => microtime(true),
        'method' => (string) ($_SERVER['REQUEST_METHOD'] ?? 'CLI'),
        'path' => app_request_path(),
        'ip' => (string) ($_SERVER['REMOTE_ADDR'] ?? ''),
        'user_agent' => substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 160),
    ];

    if (PHP_SAPI !== 'cli' && !headers_sent()) {
        header('X-Correlation-Id: ' . $incoming);
    }

    return $context;
}

function app_is_fatal_error(int $type): bool
{
    return in_array($type, [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR], true);
}

function app_register_shutdown_logger(): void
{
    static $registered = false;
    if ($registered || PHP_SAPI === 'cli') {
        return;
    }

    $registered = true;
    $context = app_request_context();

    register_shutdown_function(function () use ($context) {
        $durationMs = round((microtime(true) - $context['start_time']) * 1000, 2);
        $status = http_response_code();
        $error = error_get_last();

        if ($error && app_is_fatal_error($error['type'])) {
            app_log_fatal('API', 'Bootstrap', 'FatalError', 'Unhandled fatal error.', [
                'message' => $error['message'] ?? 'Fatal error',
                'file' => $error['file'] ?? '',
                'line' => $error['line'] ?? '',
                'status' => $status,
                'duration_ms' => $durationMs,
            ]);
        }

        if ($durationMs >= 2000) {
            app_log_warn('API', 'Bootstrap', 'SlowRequest', 'Request exceeded latency threshold.', [
                'status' => $status,
                'duration_ms' => $durationMs,
            ]);
        }

        app_log_info('API', 'Bootstrap', 'RequestComplete', 'Request completed.', [
            'status' => $status,
            'duration_ms' => $durationMs,
            'method' => $context['method'],
            'path' => $context['path'],
        ]);
    });
}
