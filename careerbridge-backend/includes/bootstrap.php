<?php
/**
 * CareerBridge - Backend Bootstrap
 * Phase 2: Paths, autoloading, safe error handling, timezone, and session defaults.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'success' => false,
        'message' => 'Direct access forbidden',
        'errors' => new stdClass(),
    ]);
    exit;
}

if (!defined('CB_BASE_PATH')) {
    define('CB_BASE_PATH', dirname(__DIR__));
}

if (!defined('CB_STORAGE_PATH')) {
    define('CB_STORAGE_PATH', CB_BASE_PATH . '/storage');
}

if (!defined('CB_UNSTRUCTURED_DB_PATH')) {
    define('CB_UNSTRUCTURED_DB_PATH', CB_BASE_PATH . '/unstructured db');
}

// 1. Composer Autoloader (with PSR-4 fallback if vendor/ has not been generated yet)
$composerAutoload = CB_BASE_PATH . '/vendor/autoload.php';
if (file_exists($composerAutoload)) {
    require_once $composerAutoload;
} else {
    spl_autoload_register(static function (string $class): void {
        $prefixes = [
            'CareerBridge\\Controllers\\' => CB_BASE_PATH . '/api/v1/controllers/',
            'CareerBridge\\Middleware\\'  => CB_BASE_PATH . '/api/v1/middleware/',
            'CareerBridge\\Services\\'    => CB_BASE_PATH . '/api/v1/services/',
            'CareerBridge\\Validators\\'  => CB_BASE_PATH . '/api/v1/validators/',
            'CareerBridge\\Responses\\'   => CB_BASE_PATH . '/api/v1/responses/',
            'CareerBridge\\Routes\\'      => CB_BASE_PATH . '/api/v1/routes/',
        ];

        foreach ($prefixes as $prefix => $baseDir) {
            if (strncmp($class, $prefix, strlen($prefix)) === 0) {
                $relative = substr($class, strlen($prefix));
                $file = $baseDir . str_replace('\\', '/', $relative) . '.php';
                if (is_file($file)) {
                    require_once $file;
                }
                return;
            }
        }
    });
}

// 2. Load core helper functions
require_once CB_BASE_PATH . '/includes/helpers.php';

// 3. Configure PHP runtime defaults safely
date_default_timezone_set((string) cb_config('timezone', 'UTC'));

if (PHP_SAPI !== 'cli') {
    ini_set('display_errors', '0');
    ini_set('display_startup_errors', '0');
    ini_set('log_errors', '1');
    ini_set('error_log', CB_STORAGE_PATH . '/logs/php_errors.log');
}

/**
 * Register global JSON exception and fatal error handlers for HTTP API requests.
 */
function cb_register_api_error_handlers(): void
{
    set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
        if (!(error_reporting() & $severity)) {
            return false;
        }
        throw new ErrorException($message, 0, $severity, $file, $line);
    });

    set_exception_handler(static function (Throwable $e): void {
        cb_log_error('uncaught_exception', $e->getMessage(), [
            'type' => get_class($e),
            'file' => basename($e->getFile()),
            'line' => $e->getLine(),
        ]);

        if (!headers_sent()) {
            http_response_code(500);
            header('Content-Type: application/json; charset=utf-8');
        }

        echo json_encode([
            'success' => false,
            'message' => 'Internal server error',
            'errors' => new stdClass(),
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        exit;
    });
}
