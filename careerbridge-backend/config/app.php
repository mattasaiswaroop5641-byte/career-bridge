<?php
/**
 * CareerBridge - Application Configuration Example
 * Copy or customize config/app.php for your environment.
 */

declare(strict_types=1);

return [
    'app_name' => 'CareerBridge API',
    'env' => getenv('CB_APP_ENV') ?: 'local',
    'debug' => false, // Keep false for API responses so internal paths/traces are never exposed
    'api_prefix' => '/api/v1',
    'timezone' => 'UTC',

    'cors' => [
        // Exact allowed origins only (never use '*' with credentials)
        'allowed_origins' => array_values(array_filter(array_map(
            'trim',
            explode(',', getenv('CB_ALLOWED_ORIGINS') ?: 'http://localhost:5173,http://localhost:3000')
        ))),
        'allowed_methods' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],
        'allowed_headers' => ['Content-Type', 'X-CSRF-Token', 'X-Requested-With', 'Accept'],
        'exposed_headers' => ['X-CSRF-Token'],
        'allow_credentials' => true,
        'max_age' => 86400,
    ],

    'session' => [
        'name' => 'CB_SESSION',
        'lifetime' => 7200,
        'path' => '/',
        'domain' => '',
        'secure' => filter_var(getenv('CB_SESSION_SECURE') ?: 'false', FILTER_VALIDATE_BOOLEAN),
        'httponly' => true,
        'samesite' => getenv('CB_SESSION_SAMESITE') ?: 'Lax',
    ],

    'csrf' => [
        'header_name' => 'X-CSRF-Token',
        'token_ttl' => 7200,
    ],

    'auth' => [
        'login_window_minutes' => 15,
        'max_failed_attempts_email' => 5,
        'max_failed_attempts_ip' => 15,
        'password_reset_ttl_minutes' => 30,
    ],
];
