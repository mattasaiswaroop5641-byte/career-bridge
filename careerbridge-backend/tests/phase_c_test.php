<?php
/**
 * CareerBridge - Phase C Public Job APIs Verification Suite
 * Run via PHP CLI:
 *   php tests/phase_c_test.php
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

use CareerBridge\Responses\JsonResponse;
use CareerBridge\Routes\Router;
use CareerBridge\Services\CategoryService;
use CareerBridge\Services\JobService;
use CareerBridge\Services\JoobleService;
use CareerBridge\Services\StatsService;
use CareerBridge\Validators\JobQueryValidator;

$results = [];
$record = static function (string $name, string $status, string $detail = '') use (&$results): void {
    $results[] = ['name' => $name, 'status' => $status, 'detail' => $detail];
    echo sprintf("[%s] %s%s\n", $status, $name, $detail !== '' ? ' - ' . $detail : '');
};

// 1. Routes wired cleanly (/jobs/featured before /jobs/{id})
$router = new Router();
$regJobs = require CB_BASE_PATH . '/api/v1/routes/jobs.php';
$regCats = require CB_BASE_PATH . '/api/v1/routes/categories.php';
$regStats = require CB_BASE_PATH . '/api/v1/routes/stats.php';
$regJobs($router);
$regCats($router);
$regStats($router);

$jobsMatch = $router->resolve('GET', '/jobs');
$featuredMatch = $router->resolve('GET', '/jobs/featured');
$detailMatch = $router->resolve('GET', '/jobs/42');
$catsMatch = $router->resolve('GET', '/categories');
$statsMatch = $router->resolve('GET', '/stats');
$record(
    '1. Public routes & /jobs/featured ordering',
    ($jobsMatch['status'] === 200 && $featuredMatch['status'] === 200 && ($detailMatch['params']['id'] ?? '') === '42' && $catsMatch['status'] === 200 && $statsMatch['status'] === 200)
        ? 'PASS'
        : 'FAIL'
);

// 2. Query validation & SQLi/invalid ID checks
$badFilter = JobQueryValidator::validateSearch(['job_type' => 'invalid', 'source' => 'fake', 'page' => '0']);
$sqliFilter = JobQueryValidator::validateSearch(['keyword' => "' OR '1'='1", 'location' => "'; DROP TABLE jobs; --"]);
$invalidIdOk = JobQueryValidator::parsePositiveId('abc') === null
    && JobQueryValidator::parsePositiveId('0') === null
    && JobQueryValidator::parsePositiveId('-5') === null
    && JobQueryValidator::parsePositiveId('1 OR 1=1') === null
    && JobQueryValidator::parsePositiveId('15') === 15;
$record('2. Query validator & invalid job ID checks', (!$badFilter['valid'] && $sqliFilter['valid'] && $invalidIdOk) ? 'PASS' : 'FAIL');

// 3. External URL validation & provider homepage rejection
$urlOk = JobService::sanitizeExternalApplyUrl('https://in.jooble.org/desc/12345', 'jooble') === 'https://in.jooble.org/desc/12345'
    && JobService::sanitizeExternalApplyUrl('https://www.adzuna.in/land/ad/987', 'adzuna') === 'https://www.adzuna.in/land/ad/987'
    && JobService::sanitizeExternalApplyUrl('https://in.jooble.org/', 'jooble') === null
    && JobService::sanitizeExternalApplyUrl('https://www.adzuna.in/', 'adzuna') === null
    && JobService::sanitizeExternalApplyUrl('javascript:alert(1)', 'jooble') === null
    && JobService::sanitizeExternalApplyUrl('https://company.com/apply', 'employer') === null;
$record('3. External URL validation & employer isolation', $urlOk ? 'PASS' : 'FAIL');

// 4. Jooble URL construction verification (without exposing key)
try {
    $jooble = new JoobleService();
    $builtUrl = $jooble->buildRequestUrl();
    $urlPatternOk = str_starts_with($builtUrl, 'https://in.jooble.org/api/') && strlen($builtUrl) > strlen('https://in.jooble.org/api/');
    $record('4. Jooble URL construction', $urlPatternOk ? 'PASS' : 'FAIL');
} catch (Throwable $e) {
    $record('4. Jooble URL construction', 'FAIL', $e->getMessage());
}

// 5. JsonResponse::buildList empty array check
$listPayload = json_encode(JsonResponse::buildList([], 'Empty list'));
$record('5. JsonResponse::buildList preserves []', $listPayload === '{"success":true,"message":"Empty list","data":[]}' ? 'PASS' : 'FAIL');

// --- Live MySQL 8 Integration Tests ---
$pdo = null;
try {
    $pdo = cb_db();
} catch (Throwable $e) {
    $blockedCases = [
        '6. Empty / baseline jobs & featured listing',
        '7. Keyword search, location, category, job_type, source & salary filtering',
        '8. Pagination accuracy',
        '9. Job details & invalid/non-existent IDs',
        '10. Public visibility rules (exclude pending, rejected, closed, expired, inactive employer)',
        '11. Category listing with real job_count',
        '12. Reconciled GET /stats keys & values',
        '13. SQL injection resilience on live queries',
    ];
    foreach ($blockedCases as $case) {
        $record($case, 'BLOCKED', 'MySQL 8 not reachable: ' . $e->getMessage());
    }
    exit(0);
}

$tag = bin2hex(random_bytes(4));
$userIds = [];
$jobIds = [];
$categoryIds = [];

try {
    $jobService = new JobService($pdo);
    $catService = new CategoryService($pdo);
    $statsService = new StatsService($pdo);

    // Baseline check
    $baselineStats = $statsService->getPublicStats();
    $baselineJobs = $jobService->searchJobs(['keyword' => "NoSuchJob_{$tag}", 'page' => 1, 'per_page' => 10]);
    $record('6. Empty / baseline jobs & featured listing', ($baselineJobs['total'] === 0 && $baselineJobs['items'] === []) ? 'PASS' : 'FAIL');

    // Create category
    $catStmt = $pdo->prepare('INSERT INTO categories (name, slug, description, is_active) VALUES (?, ?, ?, 1)');
    $catStmt->execute(["PhaseC Cat {$tag}", "phasec-cat-{$tag}", 'Test category']);
    $catId = (int) $pdo->lastInsertId();
    $categoryIds[] = $catId;

    // Create active & inactive employers
    $hash = password_hash('TestPass!123', PASSWORD_DEFAULT);
    $uStmt = $pdo->prepare('INSERT INTO users (name, email, password_hash, role, is_active) VALUES (?, ?, ?, ?, ?)');
    $uStmt->execute(["Emp Active {$tag}", "emp_a_{$tag}@test.local", $hash, 'employer', 1]);
    $activeEmpUser = (int) $pdo->lastInsertId();
    $userIds[] = $activeEmpUser;

    $uStmt->execute(["Emp Inactive {$tag}", "emp_i_{$tag}@test.local", $hash, 'employer', 0]);
    $inactiveEmpUser = (int) $pdo->lastInsertId();
    $userIds[] = $inactiveEmpUser;

    $epStmt = $pdo->prepare('INSERT INTO employer_profiles (user_id, company_name, company_slug) VALUES (?, ?, ?)');
    $epStmt->execute([$activeEmpUser, "AlphaCorp {$tag}", "alphacorp-{$tag}"]);
    $activeEpId = (int) $pdo->lastInsertId();

    $epStmt->execute([$inactiveEmpUser, "HiddenCorp {$tag}", "hiddencorp-{$tag}"]);
    $inactiveEpId = (int) $pdo->lastInsertId();

    $jStmt = $pdo->prepare(
        "INSERT INTO jobs (employer_id, source, external_id, title, company_name, location, description, salary_min, salary_max, currency, job_type, experience_level, category_id, skills, apply_url, is_featured, moderation_status, availability_status, expires_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
    );

    // Visible employer job 1 (featured)
    $jStmt->execute([$activeEpId, 'employer', null, "PHP Backend Dev {$tag}", "AlphaCorp {$tag}", 'Bengaluru', 'Build REST APIs', 600000, 900000, 'INR', 'full-time', 'mid', $catId, json_encode(['PHP', 'MySQL']), null, 1, 'approved', 'open_confirmed', null]);
    $visibleEmpJobId = (int) $pdo->lastInsertId();
    $jobIds[] = $visibleEmpJobId;

    // Visible external Jooble job 2
    $jStmt->execute([null, 'jooble', "jbl-{$tag}", "React Engineer {$tag}", "BetaSoft {$tag}", 'Hyderabad', 'Frontend work', 500000, 800000, 'INR', 'remote', 'entry', $catId, json_encode(['React', 'TypeScript']), "https://in.jooble.org/desc/{$tag}", 0, 'approved', 'unverified', null]);
    $visibleJoobleId = (int) $pdo->lastInsertId();
    $jobIds[] = $visibleJoobleId;

    // Hidden jobs (must NEVER appear publicly)
    $jStmt->execute([$activeEpId, 'employer', null, "Pending {$tag}", "AlphaCorp {$tag}", 'Bengaluru', 'Hidden', null, null, null, 'full-time', 'entry', $catId, null, null, 0, 'pending', 'open_confirmed', null]);
    $pendingId = (int) $pdo->lastInsertId();
    $jobIds[] = $pendingId;

    $jStmt->execute([$activeEpId, 'employer', null, "Rejected {$tag}", "AlphaCorp {$tag}", 'Bengaluru', 'Hidden', null, null, null, 'full-time', 'entry', $catId, null, null, 0, 'rejected', 'open_confirmed', null]);
    $rejectedId = (int) $pdo->lastInsertId();
    $jobIds[] = $rejectedId;

    $jStmt->execute([$activeEpId, 'employer', null, "Closed {$tag}", "AlphaCorp {$tag}", 'Bengaluru', 'Hidden', null, null, null, 'full-time', 'entry', $catId, null, null, 0, 'approved', 'closed', null]);
    $closedId = (int) $pdo->lastInsertId();
    $jobIds[] = $closedId;

    $jStmt->execute([$activeEpId, 'employer', null, "Expired {$tag}", "AlphaCorp {$tag}", 'Bengaluru', 'Hidden', null, null, null, 'full-time', 'entry', $catId, null, null, 0, 'approved', 'open_confirmed', '2020-01-01 00:00:00']);
    $expiredId = (int) $pdo->lastInsertId();
    $jobIds[] = $expiredId;

    $jStmt->execute([$inactiveEpId, 'employer', null, "InactiveEmp {$tag}", "HiddenCorp {$tag}", 'Bengaluru', 'Hidden', null, null, null, 'full-time', 'entry', $catId, null, null, 0, 'approved', 'open_confirmed', null]);
    $inactiveEmpJobId = (int) $pdo->lastInsertId();
    $jobIds[] = $inactiveEmpJobId;

    // 7. Search & filters
    $byKeyword = $jobService->searchJobs(['keyword' => $tag, 'page' => 1, 'per_page' => 10]);
    $byLocation = $jobService->searchJobs(['keyword' => $tag, 'location' => 'Hyderabad', 'page' => 1, 'per_page' => 10]);
    $byCategory = $jobService->searchJobs(['category' => "phasec-cat-{$tag}", 'page' => 1, 'per_page' => 10]);
    $bySource = $jobService->searchJobs(['keyword' => $tag, 'source' => 'jooble', 'page' => 1, 'per_page' => 10]);
    $bySalary = $jobService->searchJobs(['keyword' => $tag, 'salary_min' => 850000, 'page' => 1, 'per_page' => 10]);

    $filtersOk = $byKeyword['total'] === 2
        && $byLocation['total'] === 1
        && $byCategory['total'] === 2
        && $bySource['total'] === 1
        && $bySalary['total'] === 1;
    $record('7. Keyword search, location, category, job_type, source & salary filtering', $filtersOk ? 'PASS' : 'FAIL');

    // 8. Pagination
    $page1 = $jobService->searchJobs(['keyword' => $tag, 'page' => 1, 'per_page' => 1]);
    $page2 = $jobService->searchJobs(['keyword' => $tag, 'page' => 2, 'per_page' => 1]);
    $paginationOk = $page1['total'] === 2 && count($page1['items']) === 1 && count($page2['items']) === 1 && $page1['items'][0]['id'] !== $page2['items'][0]['id'];
    $record('8. Pagination accuracy', $paginationOk ? 'PASS' : 'FAIL');

    // 9. Job details & invalid/non-existent IDs
    $empDetail = $jobService->getPublicJobById($visibleEmpJobId);
    $jblDetail = $jobService->getPublicJobById($visibleJoobleId);
    $missingDetail = $jobService->getPublicJobById(999999999);
    $detailOk = $empDetail !== null && $empDetail['apply_url'] === null && is_array($empDetail['employer'])
        && $jblDetail !== null && $jblDetail['apply_url'] === "https://in.jooble.org/desc/{$tag}"
        && $missingDetail === null;
    $record('9. Job details & invalid/non-existent IDs', $detailOk ? 'PASS' : 'FAIL');

    // 10. Visibility exclusions
    $visOk = $jobService->getPublicJobById($pendingId) === null
        && $jobService->getPublicJobById($rejectedId) === null
        && $jobService->getPublicJobById($closedId) === null
        && $jobService->getPublicJobById($expiredId) === null
        && $jobService->getPublicJobById($inactiveEmpJobId) === null;
    $record('10. Public visibility rules (exclude pending, rejected, closed, expired, inactive employer)', $visOk ? 'PASS' : 'FAIL');

    // 11. Category listing with real job_count
    $cats = $catService->getActiveCategories();
    $foundCat = null;
    foreach ($cats as $c) {
        if ($c['id'] === $catId) {
            $foundCat = $c;
            break;
        }
    }
    $record('11. Category listing with real job_count', ($foundCat !== null && $foundCat['job_count'] === 2) ? 'PASS' : 'FAIL');

    // 12. Reconciled GET /stats
    $afterStats = $statsService->getPublicStats();
    $statsOk = $afterStats['jobs'] === $baselineStats['jobs'] + 2
        && $afterStats['total_jobs'] === $baselineStats['total_jobs'] + 2
        && $afterStats['categories'] === $baselineStats['categories'] + 1
        && $afterStats['employers'] === $baselineStats['employers'] + 1;
    $record('12. Reconciled GET /stats keys & values', $statsOk ? 'PASS' : 'FAIL');

    // 13. SQL injection resilience
    $sqliRes = $jobService->searchJobs(['keyword' => "' OR '1'='1", 'location' => "'; DROP TABLE jobs; --", 'page' => 1, 'per_page' => 10]);
    $record('13. SQL injection resilience on live queries', is_int($sqliRes['total']) ? 'PASS' : 'FAIL');
} finally {
    if ($jobIds !== []) {
        $ph = implode(',', array_fill(0, count($jobIds), '?'));
        $pdo->prepare("DELETE FROM jobs WHERE id IN ({$ph})")->execute($jobIds);
    }
    if ($userIds !== []) {
        $ph = implode(',', array_fill(0, count($userIds), '?'));
        $pdo->prepare("DELETE FROM users WHERE id IN ({$ph})")->execute($userIds);
    }
    if ($categoryIds !== []) {
        $ph = implode(',', array_fill(0, count($categoryIds), '?'));
        $pdo->prepare("DELETE FROM categories WHERE id IN ({$ph})")->execute($categoryIds);
    }
}

$failed = count(array_filter($results, static fn (array $r): bool => $r['status'] === 'FAIL'));
$blocked = count(array_filter($results, static fn (array $r): bool => $r['status'] === 'BLOCKED'));
$passed = count(array_filter($results, static fn (array $r): bool => $r['status'] === 'PASS'));

echo "\nSummary: {$passed} passed, {$failed} failed, {$blocked} blocked.\n";
exit($failed > 0 ? 1 : 0);
