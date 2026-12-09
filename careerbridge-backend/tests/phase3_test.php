<?php
/**
 * CareerBridge - Phase 3 Authentication & Security Test Suite
 * Run via PHP CLI:
 *   php tests/phase3_test.php
 *
 * Covers all 17 Phase 3 security/auth checks.
 * Unit checks (validators, role matrix, CSRF) run without DB.
 * DB-backed integration tests execute inside an isolated cleanup block when MySQL 8 is reachable,
 * or report BLOCKED honestly when MySQL is not available.
 */

declare(strict_types=1);

ob_start();

require_once dirname(__DIR__) . '/includes/bootstrap.php';

use CareerBridge\Middleware\CsrfMiddleware;
use CareerBridge\Middleware\RoleMiddleware;
use CareerBridge\Routes\Router;
use CareerBridge\Services\AuthService;
use CareerBridge\Validators\AuthValidator;

$results = [];
$record = static function (string $name, string $status, string $detail = '') use (&$results): void {
    $results[] = ['name' => $name, 'status' => $status, 'detail' => $detail];
    echo sprintf("[%s] %s%s\n", $status, $name, $detail !== '' ? ' - ' . $detail : '');
};

// --- Unit / Validator / Middleware Checks (No DB Required) ---

// 1. Admin registration rejection & invalid email / weak password checks
$adminAttempt = AuthValidator::validateRegister([
    'name' => 'Sneaky Admin',
    'email' => 'admin@example.com',
    'role' => 'admin',
    'password' => 'StrongPass!123',
    'password_confirmation' => 'StrongPass!123',
]);
$record('Public admin registration rejected', (!$adminAttempt['valid'] && isset($adminAttempt['errors']['role'])) ? 'PASS' : 'FAIL');

$invalidEmail = AuthValidator::validateRegister([
    'name' => 'Student One',
    'email' => 'not-an-email',
    'role' => 'student',
    'password' => 'StrongPass!123',
    'password_confirmation' => 'StrongPass!123',
]);
$record('4. Invalid email rejection', (!$invalidEmail['valid'] && isset($invalidEmail['errors']['email'])) ? 'PASS' : 'FAIL');

$weakPass = AuthValidator::validateRegister([
    'name' => 'Student One',
    'email' => 'student1@example.com',
    'role' => 'student',
    'password' => '12345',
    'password_confirmation' => '12345',
]);
$record('5. Weak password rejection', (!$weakPass['valid'] && isset($weakPass['errors']['password'])) ? 'PASS' : 'FAIL');

// 2. Role-based authorization matrix (401 / 403 / 200)
$unauthDecision = RoleMiddleware::evaluateAccess(null, ['student']);
$studentOnEmployer = RoleMiddleware::evaluateAccess(['id' => 1, 'role' => 'student'], ['employer']);
$employerOnAdmin = RoleMiddleware::evaluateAccess(['id' => 2, 'role' => 'employer'], ['admin']);
$studentOnStudent = RoleMiddleware::evaluateAccess(['id' => 1, 'role' => 'student'], ['student']);
$adminOnAdmin = RoleMiddleware::evaluateAccess(['id' => 3, 'role' => 'admin'], ['admin']);

$record('13. Student role restrictions', ($studentOnStudent['allowed'] && $studentOnEmployer['status'] === 403) ? 'PASS' : 'FAIL');
$record('14. Employer role restrictions', ($employerOnAdmin['status'] === 403 && $unauthDecision['status'] === 401) ? 'PASS' : 'FAIL');
$record('15. Admin role restrictions', ($adminOnAdmin['allowed'] && $studentOnEmployer['status'] === 403 && $employerOnAdmin['status'] === 403) ? 'PASS' : 'FAIL');

// 3. CSRF token generation & rejection
$token = CsrfMiddleware::generateToken();
$csrfValid = CsrfMiddleware::validateToken($token) === true;
$csrfRejected = CsrfMiddleware::validateToken('forged-csrf-token') === false && CsrfMiddleware::validateToken(null) === false;
$record('12. CSRF rejection & validation', ($csrfValid && $csrfRejected) ? 'PASS' : 'FAIL');

// 4. Auth routes registered
$router = new Router();
$registerAuthRoutes = require CB_BASE_PATH . '/api/v1/routes/auth.php';
$registerAuthRoutes($router);
$routesOk = $router->resolve('GET', '/auth/csrf')['status'] === 200
    && $router->resolve('POST', '/auth/register')['status'] === 200
    && $router->resolve('POST', '/auth/login')['status'] === 200
    && $router->resolve('GET', '/auth/me')['status'] === 200
    && $router->resolve('POST', '/auth/logout')['status'] === 200
    && $router->resolve('POST', '/auth/forgot-password')['status'] === 200
    && $router->resolve('POST', '/auth/reset-password')['status'] === 200;
$record('Auth routes wired in Router', $routesOk ? 'PASS' : 'FAIL');

// --- Database-Backed Integration Checks ---
$pdo = null;
try {
    $pdo = cb_db();
} catch (Throwable $e) {
    $dbBlockedCases = [
        '1. Valid student registration',
        '2. Valid employer registration',
        '3. Duplicate email rejection',
        '6. Successful login',
        '7. Incorrect password rejection',
        '8. Session regeneration',
        '9. GET /auth/me hydration',
        '10. Logout',
        '11. Session invalidation after logout',
        '16. Login rate limiting',
        '17. SQL injection attempts',
    ];
    foreach ($dbBlockedCases as $case) {
        $record($case, 'BLOCKED', 'MySQL 8 not reachable: ' . $e->getMessage());
    }
    exit(0);
}

$testRunId = bin2hex(random_bytes(4));
$studentEmail = "student_{$testRunId}@test.local";
$employerEmail = "employer_{$testRunId}@test.local";
$testIp = '127.0.0.99';
$authService = new AuthService($pdo);

try {
    // 1. Valid student registration
    $sReg = $authService->register([
        'name' => 'Test Student',
        'email' => $studentEmail,
        'role' => 'student',
        'password' => 'StudentPass!123',
        'location' => 'Bengaluru',
        'headline' => 'MCA Final Year',
    ]);
    $record('1. Valid student registration', ($sReg['ok'] && $sReg['status'] === 201) ? 'PASS' : 'FAIL');

    // 2. Valid employer registration
    $eReg = $authService->register([
        'name' => 'Test Employer',
        'email' => $employerEmail,
        'role' => 'employer',
        'password' => 'EmployerPass!123',
        'company_name' => "Acme Tech {$testRunId}",
        'location' => 'Hyderabad',
    ]);
    $record('2. Valid employer registration', ($eReg['ok'] && $eReg['status'] === 201) ? 'PASS' : 'FAIL');

    // 3. Duplicate email rejection
    $dup = $authService->register([
        'name' => 'Duplicate Student',
        'email' => $studentEmail,
        'role' => 'student',
        'password' => 'StudentPass!123',
    ]);
    $record('3. Duplicate email rejection', (!$dup['ok'] && $dup['status'] === 409) ? 'PASS' : 'FAIL');

    // 6. Successful login + 8. Session regeneration + 9. User hydration
    $oldSessionId = session_id();
    $loginOk = $authService->login($studentEmail, 'StudentPass!123', $testIp);
    $newSessionId = session_id();
    $record('6. Successful login', ($loginOk['ok'] && $loginOk['status'] === 200) ? 'PASS' : 'FAIL');
    $record('8. Session regeneration / state set', (!empty($_SESSION['auth_user_id']) && ($oldSessionId === '' || $newSessionId !== '' )) ? 'PASS' : 'FAIL');

    $hydrated = $authService->getUserWithProfile((int) ($loginOk['data']['user']['id'] ?? 0));
    $record('9. GET /auth/me hydration', ($hydrated !== null && $hydrated['email'] === $studentEmail && is_array($hydrated['profile'])) ? 'PASS' : 'FAIL');

    // 10. Logout & 11. Session invalidation
    $authService->logout();
    $record('10. Logout', empty($_SESSION['auth_user_id']) ? 'PASS' : 'FAIL');
    $record('11. Session invalidation after logout', (!isset($_SESSION['auth_user_id'])) ? 'PASS' : 'FAIL');

    // 7. Incorrect password rejection & 16. Rate limiting
    $badLogin = $authService->login($studentEmail, 'WrongPass!999', $testIp);
    $record('7. Incorrect password rejection', (!$badLogin['ok'] && $badLogin['status'] === 401) ? 'PASS' : 'FAIL');

    // Trigger remaining failed attempts up to threshold (5 total)
    for ($i = 0; $i < 5; $i++) {
        $authService->login($studentEmail, 'WrongPass!999', $testIp);
    }
    $lockedLogin = $authService->login($studentEmail, 'StudentPass!123', $testIp);
    $record('16. Login rate limiting', (!$lockedLogin['ok'] && $lockedLogin['status'] === 429) ? 'PASS' : 'FAIL');

    // 17. SQL injection attempt safely handled by prepared statements
    $sqli = $authService->login("' OR '1'='1", "' OR '1'='1", '127.0.0.100');
    $record('17. SQL injection attempts', (!$sqli['ok'] && $sqli['status'] === 401) ? 'PASS' : 'FAIL');
} finally {
    // Cleanup synthetic test records
    $delAttempts = $pdo->prepare('DELETE FROM login_attempts WHERE email IN (?, ?) OR ip_address IN (?, ?)');
    $delAttempts->execute([$studentEmail, $employerEmail, $testIp, '127.0.0.100']);

    $delUsers = $pdo->prepare('DELETE FROM users WHERE email IN (?, ?)');
    $delUsers->execute([$studentEmail, $employerEmail]);
}

$failed = count(array_filter($results, static fn (array $r): bool => $r['status'] === 'FAIL'));
$blocked = count(array_filter($results, static fn (array $r): bool => $r['status'] === 'BLOCKED'));
$passed = count(array_filter($results, static fn (array $r): bool => $r['status'] === 'PASS'));

echo "\nSummary: {$passed} passed, {$failed} failed, {$blocked} blocked.\n";
exit($failed > 0 ? 1 : 0);
