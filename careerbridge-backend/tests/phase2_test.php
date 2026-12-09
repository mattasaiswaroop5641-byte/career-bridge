<?php
/**
 * CareerBridge - Phase 2 Automated Verification Script
 * Run via PHP CLI:
 *   php tests/phase2_test.php
 *
 * Tests unit/foundation behavior and reports live MySQL PDO connectivity honestly
 * (marks PDO test as BLOCKED if MySQL server is unreachable).
 */

declare(strict_types=1);

ob_start();

require_once dirname(__DIR__) . '/includes/bootstrap.php';

use CareerBridge\Middleware\CorsMiddleware;
use CareerBridge\Middleware\CsrfMiddleware;
use CareerBridge\Responses\JsonResponse;
use CareerBridge\Routes\Router;

$results = [];

$record = static function (string $name, string $status, string $detail = '') use (&$results): void {
    $results[] = ['name' => $name, 'status' => $status, 'detail' => $detail];
    echo sprintf("[%s] %s%s\n", $status, $name, $detail !== '' ? ' - ' . $detail : '');
};

// 1. Autoloading check
try {
    $autoloadOk = class_exists(JsonResponse::class)
        && class_exists(CorsMiddleware::class)
        && class_exists(CsrfMiddleware::class)
        && class_exists(Router::class);
    $record('1. PSR-4 / Autoloading', $autoloadOk ? 'PASS' : 'FAIL');
} catch (Throwable $e) {
    $record('1. PSR-4 / Autoloading', 'FAIL', $e->getMessage());
}

// 2. Database & app configuration loading
$dbConfigPath = CB_BASE_PATH . '/config/database.php';
$appConfigPath = CB_BASE_PATH . '/config/app.php';
$dbConfig = file_exists($dbConfigPath) ? require $dbConfigPath : null;
$appConfig = file_exists($appConfigPath) ? require $appConfigPath : null;
$configOk = is_array($dbConfig) && isset($dbConfig['driver'], $dbConfig['database'], $dbConfig['options'])
    && is_array($appConfig) && isset($appConfig['cors']['allowed_origins']);
$record('2. Configuration loading', $configOk ? 'PASS' : 'FAIL');

// 3. PDO live connection check (honest BLOCKED reporting if MySQL unavailable)
try {
    $pdo = cb_db();
    $val = $pdo->query('SELECT 1')->fetchColumn();
    $record('3. Live MySQL PDO connection', ((int) $val === 1) ? 'PASS' : 'FAIL');
} catch (RuntimeException $e) {
    $record('3. Live MySQL PDO connection', 'BLOCKED', 'MySQL server not available/configured: ' . $e->getMessage());
}

// 4. JSON success response builder
$successPayload = JsonResponse::buildSuccess(['ping' => 'pong'], 'OK');
$successJson = json_encode($successPayload);
$emptySuccessJson = json_encode(JsonResponse::buildSuccess(null, 'Empty'));
$successOk = $successPayload['success'] === true
    && $successPayload['message'] === 'OK'
    && $successJson === '{"success":true,"message":"OK","data":{"ping":"pong"}}'
    && $emptySuccessJson === '{"success":true,"message":"Empty","data":{}}';
$record('4. JSON success response contract', $successOk ? 'PASS' : 'FAIL');

// 5. JSON error & paginated response builders
$errorJson = json_encode(JsonResponse::buildError('Validation failed', ['email' => ['Required']]));
$emptyErrorJson = json_encode(JsonResponse::buildError('Request failed'));
$paginatedPayload = JsonResponse::buildPaginated([], 1, 10, 0, 'Jobs retrieved successfully');
$errorOk = $errorJson === '{"success":false,"message":"Validation failed","errors":{"email":["Required"]}}'
    && $emptyErrorJson === '{"success":false,"message":"Request failed","errors":{}}'
    && $paginatedPayload['data']['pagination']['total_pages'] === 0;
$record('5. JSON error & paginated contracts', $errorOk ? 'PASS' : 'FAIL');

// 6. Router: valid route, invalid route (404), unsupported method (405)
$router = new Router();
$router->get('/health', static function (): void {});
$validRes = $router->resolve('GET', Router::normalizePath('/careerbridge-backend/api/v1/health'));
$notFoundRes = $router->resolve('GET', Router::normalizePath('/careerbridge-backend/api/v1/does-not-exist'));
$methodRes = $router->resolve('POST', Router::normalizePath('/careerbridge-backend/api/v1/health'));
$routerOk = $validRes['status'] === 200
    && $notFoundRes['status'] === 404
    && $methodRes['status'] === 405
    && in_array('GET', $methodRes['allowed_methods'] ?? [], true);
$record('6. Router matching, 404, and 405', $routerOk ? 'PASS' : 'FAIL');

// 7. Malformed JSON parser
$malformedCaught = false;
try {
    cb_parse_json_body('{"broken": ');
} catch (InvalidArgumentException $e) {
    $malformedCaught = $e->getCode() === 400;
}
$validParsed = cb_parse_json_body('{"hello":"world"}');
$record('7. Malformed JSON detection', ($malformedCaught && ($validParsed['hello'] ?? '') === 'world') ? 'PASS' : 'FAIL');

// 8. CORS exact-origin evaluation
$allowedEval = CorsMiddleware::evaluateOrigin('http://localhost:5173', ['http://localhost:5173']);
$rejectedEval = CorsMiddleware::evaluateOrigin('http://evil.example.com', ['http://localhost:5173']);
$wildcardRejected = CorsMiddleware::evaluateOrigin('*', ['http://localhost:5173']);
$corsOk = $allowedEval['allowed'] === true
    && $rejectedEval['allowed'] === false
    && $wildcardRejected['allowed'] === false;
$record('8. CORS exact origin allow & reject', $corsOk ? 'PASS' : 'FAIL');

// 9. CSRF token generation & validation
$csrfToken = CsrfMiddleware::generateToken();
$csrfOk = strlen($csrfToken) === 64
    && CsrfMiddleware::validateToken($csrfToken) === true
    && CsrfMiddleware::validateToken('invalid-token') === false;
$record('9. CSRF token generation & validation', $csrfOk ? 'PASS' : 'FAIL');

$failed = count(array_filter($results, static fn (array $r): bool => $r['status'] === 'FAIL'));
$blocked = count(array_filter($results, static fn (array $r): bool => $r['status'] === 'BLOCKED'));
$passed = count(array_filter($results, static fn (array $r): bool => $r['status'] === 'PASS'));

echo "\nSummary: {$passed} passed, {$failed} failed, {$blocked} blocked.\n";
exit($failed > 0 ? 1 : 0);
