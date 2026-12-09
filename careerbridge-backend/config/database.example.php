<?php
/**
 * CareerBridge - Database Configuration Template
 * Copy this file to config/database.php and configure environment variables
 * or local XAMPP MySQL 8 credentials. Never commit real credentials.
 */

declare(strict_types=1);

return [
    'driver' => 'mysql',
    'host' => getenv('CB_DB_HOST') ?: '127.0.0.1',
    'port' => (int) (getenv('CB_DB_PORT') ?: 3306),
    'database' => getenv('CB_DB_NAME') ?: 'careerbridge',
    'username' => getenv('CB_DB_USER') ?: 'your_db_username',
    'password' => getenv('CB_DB_PASS') !== false ? getenv('CB_DB_PASS') : 'your_db_password',
    'charset' => 'utf8mb4',
    'collation' => 'utf8mb4_unicode_ci',
    'options' => [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_STRINGIFY_FETCHES => false,
    ],
];
