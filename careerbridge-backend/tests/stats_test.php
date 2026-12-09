<?php
/**
 * CareerBridge - Public Statistics Endpoint Tests (GET /stats)
 * Run via PHP CLI:
 *   php tests/stats_test.php
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

use CareerBridge\Routes\Router;
use CareerBridge\Services\StatsService;

$results = [];
$record = static function (string $name, string $status, string $detail = '') use (&$results): void {
    $results[] = ['name' => $name, 'status' => $status, 'detail' => $detail];
    echo sprintf("[%s] %s%s\n", $status, $name, $detail !== '' ? ' - ' . $detail : '');
};

// 1. Route registration & method enforcement
$router = new Router();
$registerStatsRoutes = require CB_BASE_PATH . '/api/v1/routes/stats.php';
$registerStatsRoutes($router);
$getRes = $router->resolve('GET', '/stats');
$postRes = $router->resolve('POST', '/stats');
$record('1. GET /stats route & 405 enforcement', ($getRes['status'] === 200 && $postRes['status'] === 405) ? 'PASS' : 'FAIL');

// 2. Database failure handling safety (simulate failing PDO query)
try {
    $badConfig = [
        'driver' => 'mysql',
        'host' => '127.0.0.1',
        'port' => 65432,
        'database' => 'nonexistent_db',
        'username' => 'invalid_user',
        'password' => 'invalid_pass',
    ];
    $safeErrorThrown = false;
    try {
        $badPdo = cb_db($badConfig);
        $svc = new StatsService($badPdo);
        $svc->getPublicStats();
    } catch (RuntimeException $e) {
        // Ensure internal credentials/host/SQL are not leaked in the thrown message
        $msg = $e->getMessage();
        $safeErrorThrown = !str_contains($msg, 'invalid_user')
            && !str_contains($msg, 'invalid_pass')
            && !str_contains($msg, 'SQLSTATE');
    }
    $record('2. Safe DB failure handling without secret leakage', $safeErrorThrown ? 'PASS' : 'FAIL');
} catch (Throwable $e) {
    $record('2. Safe DB failure handling without secret leakage', 'FAIL', $e->getMessage());
}

// 3. Live MySQL aggregate accuracy test
$pdo = null;
try {
    $pdo = cb_db();
} catch (Throwable $e) {
    $record('3. Live MySQL GET /stats accuracy & exclusion rules', 'BLOCKED', 'MySQL 8 not reachable: ' . $e->getMessage());
    exit(0);
}

$tag = bin2hex(random_bytes(4));
$createdUserIds = [];
$createdJobIds = [];

try {
    $service = new StatsService($pdo);
    $baseline = $service->getPublicStats();

    $hash = password_hash('TestPass!123', PASSWORD_DEFAULT);

    // Insert 1 active employer + 1 inactive employer
    $uStmt = $pdo->prepare('INSERT INTO users (name, email, password_hash, role, is_active) VALUES (?, ?, ?, ?, ?)');
    $uStmt->execute(["Active Emp {$tag}", "emp_active_{$tag}@test.local", $hash, 'employer', 1]);
    $activeEmpUserId = (int) $pdo->lastInsertId();
    $createdUserIds[] = $activeEmpUserId;

    $uStmt->execute(["Inactive Emp {$tag}", "emp_inactive_{$tag}@test.local", $hash, 'employer', 0]);
    $inactiveEmpUserId = (int) $pdo->lastInsertId();
    $createdUserIds[] = $inactiveEmpUserId;

    $epStmt = $pdo->prepare('INSERT INTO employer_profiles (user_id, company_name, company_slug) VALUES (?, ?, ?)');
    $epStmt->execute([$activeEmpUserId, "Active Co {$tag}", "active-co-{$tag}"]);
    $activeEmpProfileId = (int) $pdo->lastInsertId();

    $epStmt->execute([$inactiveEmpUserId, "Inactive Co {$tag}", "inactive-co-{$tag}"]);
    $inactiveEmpProfileId = (int) $pdo->lastInsertId();

    // Insert 1 active student + 1 inactive student
    $uStmt->execute(["Active Student {$tag}", "stu_active_{$tag}@test.local", $hash, 'student', 1]);
    $activeStuUserId = (int) $pdo->lastInsertId();
    $createdUserIds[] = $activeStuUserId;

    $uStmt->execute(["Inactive Student {$tag}", "stu_inactive_{$tag}@test.local", $hash, 'student', 0]);
    $inactiveStuUserId = (int) $pdo->lastInsertId();
    $createdUserIds[] = $inactiveStuUserId;

    $spStmt = $pdo->prepare('INSERT INTO job_seeker_profiles (user_id) VALUES (?)');
    $spStmt->execute([$activeStuUserId]);
    $spStmt->execute([$inactiveStuUserId]);

    // Insert 5 jobs: only 1 should count publicly
    $jStmt = $pdo->prepare(
        "INSERT INTO jobs (employer_id, source, title, company_name, description, moderation_status, availability_status, expires_at)
         VALUES (?, 'employer', ?, ?, 'Test description', ?, ?, ?)"
    );

    // Counted: approved + open_confirmed + active employer
    $jStmt->execute([$activeEmpProfileId, "Public Job {$tag}", "Active Co {$tag}", 'approved', 'open_confirmed', null]);
    $publicJobId = (int) $pdo->lastInsertId();
    $createdJobIds[] = $publicJobId;

    // Excluded: pending moderation
    $jStmt->execute([$activeEmpProfileId, "Pending Job {$tag}", "Active Co {$tag}", 'pending', 'open_confirmed', null]);
    $createdJobIds[] = (int) $pdo->lastInsertId();

    // Excluded: rejected moderation
    $jStmt->execute([$activeEmpProfileId, "Rejected Job {$tag}", "Active Co {$tag}", 'rejected', 'open_confirmed', null]);
    $rejectedJobId = (int) $pdo->lastInsertId();
    $createdJobIds[] = $rejectedJobId;

    // Excluded: closed availability
    $jStmt->execute([$activeEmpProfileId, "Closed Job {$tag}", "Active Co {$tag}", 'approved', 'closed', null]);
    $createdJobIds[] = (int) $pdo->lastInsertId();

    // Excluded: inactive employer
    $jStmt->execute([$inactiveEmpProfileId, "Hidden Emp Job {$tag}", "Inactive Co {$tag}", 'approved', 'open_confirmed', null]);
    $createdJobIds[] = (int) $pdo->lastInsertId();

    // Insert applications: 1 counted (submitted on approved job by active student), 1 withdrawn (excluded), 1 on rejected job (excluded)
    $aStmt = $pdo->prepare('INSERT INTO applications (job_id, student_id, status) VALUES (?, ?, ?)');
    $aStmt->execute([$publicJobId, $activeStuUserId, 'submitted']);
    $aStmt->execute([$publicJobId, $inactiveStuUserId, 'submitted']); // excluded: inactive student
    $aStmt->execute([$rejectedJobId, $activeStuUserId, 'submitted']); // excluded: rejected job

    $after = $service->getPublicStats();
    $ok = ($after['total_jobs'] === $baseline['total_jobs'] + 1)
        && ($after['total_employers'] === $baseline['total_employers'] + 1)
        && ($after['total_job_seekers'] === $baseline['total_job_seekers'] + 1)
        && ($after['total_applications'] === $baseline['total_applications'] + 1);

    $record('3. Live MySQL GET /stats accuracy & exclusion rules', $ok ? 'PASS' : 'FAIL');
} finally {
    if ($createdJobIds !== []) {
        $placeholders = implode(',', array_fill(0, count($createdJobIds), '?'));
        $pdo->prepare("DELETE FROM jobs WHERE id IN ({$placeholders})")->execute($createdJobIds);
    }
    if ($createdUserIds !== []) {
        $placeholders = implode(',', array_fill(0, count($createdUserIds), '?'));
        $pdo->prepare("DELETE FROM users WHERE id IN ({$placeholders})")->execute($createdUserIds);
    }
}

$failed = count(array_filter($results, static fn (array $r): bool => $r['status'] === 'FAIL'));
$blocked = count(array_filter($results, static fn (array $r): bool => $r['status'] === 'BLOCKED'));
$passed = count(array_filter($results, static fn (array $r): bool => $r['status'] === 'PASS'));

echo "\nSummary: {$passed} passed, {$failed} failed, {$blocked} blocked.\n";
exit($failed > 0 ? 1 : 0);
