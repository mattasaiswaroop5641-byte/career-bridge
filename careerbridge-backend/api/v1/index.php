<?php
/**
 * CareerBridge - REST API v1 Front Controller
 * Phase 2: Bootstraps environment, handles CORS & preflight, registers foundation routes, and dispatches.
 */

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';

cb_register_api_error_handlers();

use CareerBridge\Middleware\CorsMiddleware;
use CareerBridge\Responses\JsonResponse;
use CareerBridge\Routes\Router;

// Enforce exact-origin CORS policy and handle OPTIONS preflight
CorsMiddleware::handle();

$router = new Router();

// API v1 root status
$router->get('/', static function (): never {
    JsonResponse::success([
        'service' => (string) cb_config('app_name', 'CareerBridge API'),
        'version' => 'v1',
        'status' => 'operational',
    ], 'CareerBridge API v1 is running');
});

// Health & PDO readiness check (never leaks SQL errors or credentials)
$router->get('/health', static function (): never {
    $dbStatus = 'unavailable';
    try {
        $pdo = cb_db();
        $stmt = $pdo->query('SELECT 1');
        if ($stmt !== false) {
            $dbStatus = 'connected';
        }
    } catch (Throwable) {
        $dbStatus = 'unavailable';
    }

    JsonResponse::success([
        'api' => 'ok',
        'version' => 'v1',
        'database' => $dbStatus,
        'timestamp_utc' => gmdate('Y-m-d\TH:i:s\Z'),
    ], 'Health check completed');
});

// Register Phase 3 Authentication & Session Routes
$registerAuthRoutes = require __DIR__ . '/routes/auth.php';
$registerAuthRoutes($router);

// Register Public Platform Statistics Route (GET /stats)
$registerStatsRoutes = require __DIR__ . '/routes/stats.php';
$registerStatsRoutes($router);

// Register Phase C Public Job & Category Routes
$registerJobRoutes = require __DIR__ . '/routes/jobs.php';
$registerJobRoutes($router);

$registerCategoryRoutes = require __DIR__ . '/routes/categories.php';
$registerCategoryRoutes($router);

// Register Phase D Student / Job Seeker Routes
$registerStudentRoutes = require __DIR__ . '/routes/student.php';
$registerStudentRoutes($router);

// Register Employer Job Management Routes
$registerEmployerRoutes = require __DIR__ . '/routes/employer.php';
$registerEmployerRoutes($router);

// Register Administrator Moderation Routes
$registerAdminRoutes = require __DIR__ . '/routes/admin.php';
$registerAdminRoutes($router);

$router->dispatch();
