<?php
/**
 * CareerBridge - Phase D Student / Job Seeker Test Suite
 * Run via PHP CLI:
 *   php tests/phase_d_test.php
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

use CareerBridge\Middleware\RoleMiddleware;
use CareerBridge\Routes\Router;
use CareerBridge\Services\ApplicationService;
use CareerBridge\Services\ResumeService;
use CareerBridge\Services\StudentService;
use CareerBridge\Validators\StudentValidator;

$results = [];
$record = static function (string $name, string $status, string $detail = '') use (&$results): void {
    $results[] = ['name' => $name, 'status' => $status, 'detail' => $detail];
    echo sprintf("[%s] %s%s\n", $status, $name, $detail !== '' ? ' - ' . $detail : '');
};

// 1. Routes registered
$router = new Router();
$regStudent = require CB_BASE_PATH . '/api/v1/routes/student.php';
$regStudent($router);
$routesOk = $router->resolve('GET', '/student/dashboard')['status'] === 200
    && $router->resolve('GET', '/student/profile')['status'] === 200
    && $router->resolve('PUT', '/student/profile')['status'] === 200
    && $router->resolve('POST', '/student/resume')['status'] === 200
    && $router->resolve('GET', '/student/resumes')['status'] === 200
    && $router->resolve('GET', '/student/resume/9/download')['status'] === 200
    && $router->resolve('DELETE', '/student/resume/9')['status'] === 200
    && $router->resolve('POST', '/jobs/5/apply')['status'] === 200
    && $router->resolve('GET', '/student/applications')['status'] === 200
    && $router->resolve('GET', '/student/applications/5')['status'] === 200
    && $router->resolve('GET', '/student/saved-jobs')['status'] === 200
    && $router->resolve('POST', '/jobs/5/save')['status'] === 200
    && $router->resolve('DELETE', '/jobs/5/save')['status'] === 200;
$record('1. Student routes registered', $routesOk ? 'PASS' : 'FAIL');

// 2. Role restriction check (employer/admin/guest rejected)
$roleOk = RoleMiddleware::evaluateAccess(null, ['student'])['status'] === 401
    && RoleMiddleware::evaluateAccess(['id' => 2, 'role' => 'employer'], ['student'])['status'] === 403
    && RoleMiddleware::evaluateAccess(['id' => 3, 'role' => 'admin'], ['student'])['status'] === 403
    && RoleMiddleware::evaluateAccess(['id' => 1, 'role' => 'student'], ['student'])['allowed'] === true;
$record('2. Student role restrictions (401/403)', $roleOk ? 'PASS' : 'FAIL');

// 3. Invalid resume file rejection (executable / spoofed MIME / oversized / double extension)
$tmpBad = tempnam(sys_get_temp_dir(), 'cb_bad_');
file_put_contents($tmpBad, "<?php echo 'evil'; ?>");
$badExt = StudentValidator::validateResumeFile('shell.php', $tmpBad, filesize($tmpBad), UPLOAD_ERR_OK);
$doubleExt = StudentValidator::validateResumeFile('resume.php.pdf', $tmpBad, filesize($tmpBad), UPLOAD_ERR_OK);
$spoofedPdf = StudentValidator::validateResumeFile('fake.pdf', $tmpBad, filesize($tmpBad), UPLOAD_ERR_OK);
$oversized = StudentValidator::validateResumeFile('huge.pdf', $tmpBad, StudentValidator::MAX_RESUME_BYTES + 1, UPLOAD_ERR_OK);
@unlink($tmpBad);

$invalidFilesOk = !$badExt['valid'] && !$doubleExt['valid'] && !$spoofedPdf['valid'] && !$oversized['valid'];
$record('3. Invalid & executable resume file rejection', $invalidFilesOk ? 'PASS' : 'FAIL');

// 4. Valid PDF signature acceptance check
$tmpPdf = tempnam(sys_get_temp_dir(), 'cb_pdf_');
file_put_contents($tmpPdf, "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF");
$validPdf = StudentValidator::validateResumeFile('my_resume.pdf', $tmpPdf, filesize($tmpPdf), UPLOAD_ERR_OK);
@unlink($tmpPdf);
$record('4. Valid PDF resume validation', $validPdf['valid'] ? 'PASS' : 'FAIL');

// --- Live MySQL 8 Integration Tests ---
$pdo = null;
try {
    $pdo = cb_db();
} catch (Throwable $e) {
    $blocked = [
        '5. Student profile creation & updates',
        '6. Private resume upload, listing & unauthorized access rejection',
        '7. Internal employer job application & duplicate prevention',
        '8. External job internal-apply rejection (Jooble/Adzuna)',
        '9. Application retrieval & ownership isolation',
        '10. Saved jobs, duplicate prevention, unsave & dashboard stats',
    ];
    foreach ($blocked as $case) {
        $record($case, 'BLOCKED', 'MySQL 8 not reachable: ' . $e->getMessage());
    }
    exit(0);
}

$tag = bin2hex(random_bytes(4));
$userIds = [];
$jobIds = [];
$tmpPdfUpload = null;

try {
    $hash = password_hash('TestPass!123', PASSWORD_DEFAULT);
    $uStmt = $pdo->prepare('INSERT INTO users (name, email, password_hash, role, is_active) VALUES (?, ?, ?, ?, 1)');

    $uStmt->execute(["Stu One {$tag}", "stu1_{$tag}@test.local", $hash, 'student']);
    $student1 = (int) $pdo->lastInsertId();
    $userIds[] = $student1;

    $uStmt->execute(["Stu Two {$tag}", "stu2_{$tag}@test.local", $hash, 'student']);
    $student2 = (int) $pdo->lastInsertId();
    $userIds[] = $student2;

    $uStmt->execute(["Emp {$tag}", "emp_{$tag}@test.local", $hash, 'employer']);
    $empUser = (int) $pdo->lastInsertId();
    $userIds[] = $empUser;

    $epStmt = $pdo->prepare('INSERT INTO employer_profiles (user_id, company_name, company_slug) VALUES (?, ?, ?)');
    $epStmt->execute([$empUser, "EmpCo {$tag}", "empco-{$tag}"]);
    $epId = (int) $pdo->lastInsertId();

    $jStmt = $pdo->prepare(
        "INSERT INTO jobs (employer_id, source, external_id, title, company_name, description, apply_url, moderation_status, availability_status)
         VALUES (?, ?, ?, ?, ?, 'Desc', ?, 'approved', 'open_confirmed')"
    );
    $jStmt->execute([$epId, 'employer', null, "Backend Role {$tag}", "EmpCo {$tag}", null]);
    $empJobId = (int) $pdo->lastInsertId();
    $jobIds[] = $empJobId;

    $jStmt->execute([null, 'jooble', "jbl-{$tag}", "External Role {$tag}", "ExtCo {$tag}", "https://in.jooble.org/desc/{$tag}"]);
    $extJobId = (int) $pdo->lastInsertId();
    $jobIds[] = $extJobId;

    // 5. Profile creation & update
    $studentSvc = new StudentService($pdo);
    $pVal = StudentValidator::validateProfileUpdate([
        'name' => "Updated Stu {$tag}",
        'headline' => 'MCA Developer',
        'phone' => '+91 9876543210',
        'location' => 'Pune',
        'bio' => 'Backend engineer',
        'experience_years' => 1.5,
        'skills' => ['PHP', 'MySQL'],
        'preferred_job_types' => ['full-time', 'internship'],
        'education' => [['degree' => 'MCA', 'institution' => 'Test Univ', 'graduation_year' => '2026']],
    ]);
    $updatedProfile = $studentSvc->updateProfile($student1, $pVal['data']);
    $record(
        '5. Student profile creation & updates',
        ($updatedProfile['name'] === "Updated Stu {$tag}" && $updatedProfile['skills'] === ['PHP', 'MySQL']) ? 'PASS' : 'FAIL'
    );

    // 6. Resume upload & unauthorized access check
    $resumeSvc = new ResumeService($pdo);
    $tmpPdfUpload = tempnam(sys_get_temp_dir(), 'cb_up_');
    file_put_contents($tmpPdfUpload, "%PDF-1.4\n1 0 obj\n<<>>\nendobj\n%%EOF");
    $upRes = $resumeSvc->upload($student1, [
        'name' => 'cv.pdf',
        'tmp_name' => $tmpPdfUpload,
        'size' => filesize($tmpPdfUpload),
        'error' => UPLOAD_ERR_OK,
    ], true, false);
    $resumeId = (int) ($upRes['data']['id'] ?? 0);
    $ownedFile = $resumeSvc->getOwnedResumeFile($student1, $resumeId);
    $unownedFile = $resumeSvc->getOwnedResumeFile($student2, $resumeId);
    $record(
        '6. Private resume upload, listing & unauthorized access rejection',
        ($upRes['ok'] && $ownedFile !== null && $unownedFile === null) ? 'PASS' : 'FAIL'
    );

    // 7. Job application & duplicate rejection
    $appSvc = new ApplicationService($pdo);
    $app1 = $appSvc->applyToJob($student1, $empJobId, $resumeId, 'Interested in role');
    $dupApp = $appSvc->applyToJob($student1, $empJobId, $resumeId, 'Duplicate try');
    $appId = (int) ($app1['data']['id'] ?? 0);
    $record(
        '7. Internal employer job application & duplicate prevention',
        ($app1['ok'] && $app1['status'] === 201 && !$dupApp['ok'] && $dupApp['status'] === 409) ? 'PASS' : 'FAIL'
    );

    // 8. External job internal apply rejection
    $extApply = $appSvc->applyToJob($student1, $extJobId, $resumeId, null);
    $record(
        '8. External job internal-apply rejection (Jooble/Adzuna)',
        (!$extApply['ok'] && $extApply['status'] === 422) ? 'PASS' : 'FAIL'
    );

    // 9. Application retrieval & ownership isolation
    $ownDetail = $appSvc->getStudentApplicationById($student1, $appId);
    $otherDetail = $appSvc->getStudentApplicationById($student2, $appId);
    $record(
        '9. Application retrieval & ownership isolation',
        ($ownDetail !== null && $ownDetail['status'] === 'submitted' && $otherDetail === null) ? 'PASS' : 'FAIL'
    );

    // 10. Saved jobs, unsave & dashboard stats
    $saveOk = $studentSvc->saveJob($student1, $empJobId);
    $saveDup = $studentSvc->saveJob($student1, $empJobId);
    $dash = $studentSvc->getDashboard($student1);
    $unsaveOk = $studentSvc->unsaveJob($student1, $empJobId);
    $record(
        '10. Saved jobs, duplicate prevention, unsave & dashboard stats',
        ($saveOk['ok'] && !$saveDup['ok'] && $dash['stats']['total_applications'] === 1 && $dash['stats']['saved_jobs'] === 1 && $unsaveOk) ? 'PASS' : 'FAIL'
    );

    // Cleanup uploaded resume physical file
    if ($resumeId > 0) {
        $resumeSvc->deleteOwned($student1, $resumeId);
    }
} finally {
    if ($tmpPdfUpload && is_file($tmpPdfUpload)) {
        @unlink($tmpPdfUpload);
    }
    if ($jobIds !== []) {
        $ph = implode(',', array_fill(0, count($jobIds), '?'));
        $pdo->prepare("DELETE FROM jobs WHERE id IN ({$ph})")->execute($jobIds);
    }
    if ($userIds !== []) {
        $ph = implode(',', array_fill(0, count($userIds), '?'));
        $pdo->prepare("DELETE FROM users WHERE id IN ({$ph})")->execute($userIds);
    }
}

$failed = count(array_filter($results, static fn (array $r): bool => $r['status'] === 'FAIL'));
$blocked = count(array_filter($results, static fn (array $r): bool => $r['status'] === 'BLOCKED'));
$passed = count(array_filter($results, static fn (array $r): bool => $r['status'] === 'PASS'));

echo "\nSummary: {$passed} passed, {$failed} failed, {$blocked} blocked.\n";
exit($failed > 0 ? 1 : 0);
