<?php
/**
 * CareerBridge - External Job API Configuration Template
 * Copy this file to config/api_config.php and insert private credentials.
 * Never commit config/api_config.php or expose API keys to frontend JavaScript.
 */

declare(strict_types=1);

return [
    'jooble' => [
        'enabled' => false,
        'country' => 'in',
        'endpoint_base' => 'https://in.jooble.org/api',
        'api_key' => getenv('CB_JOOBLE_API_KEY') ?: 'YOUR_JOOBLE_INDIA_API_KEY',
        'timeout_seconds' => 10,
        'default_results_per_page' => 20,
    ],

    'adzuna' => [
        'enabled' => false,
        'country' => 'in',
        'endpoint_base' => 'https://api.adzuna.com/v1/api/jobs/in/search',
        'app_id' => getenv('CB_ADZUNA_APP_ID') ?: 'YOUR_ADZUNA_APP_ID',
        'app_key' => getenv('CB_ADZUNA_APP_KEY') ?: 'YOUR_ADZUNA_APP_KEY',
        'timeout_seconds' => 10,
        'default_results_per_page' => 20,
    ],
];
