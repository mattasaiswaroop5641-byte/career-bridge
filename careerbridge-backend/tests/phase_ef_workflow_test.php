<?php
/**
 * CareerBridge - End-to-End Employer & Admin Moderation HTTP + DB Workflow Test
 * Tests all 14 requirements from Section 8 against the live Apache/PHP HTTP server
 * and MySQL/MariaDB database using real session cookies and X-CSRF-Token headers.
 *
 * Run:
 *   C:\xampp\php\php.exe tests\phase_ef_workflow_test.php
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

$baseUrl = 'http://localhost/careerbridge-backend/api/v1';
$results = [];

$record = static function (string $name, bool $pass, string $detail = '') use (&$results): void {
    $status = $pass ? 'PASS' : 'FAIL';
    $results[] = ['name' => $name, 'status' => $status, 'detail' => $detail];
    echo sprintf("[%s] %s%s\n", $status, $name, $detail !== '' ? ' - ' . $detail : '');
};

/**
 * Simple cURL HTTP client supporting persistent cookie jars per user session.
 *
 * @return array{status: int, body: array<string, mixed>, raw: string}
 */
$httpCall = static function (string $method, string $path, ?array $jsonBody = null, ?string $cookieFile = null, ?string $csrfToken = null) use ($baseUrl): array {
    $ch = curl_init($baseUrl . $path);
    $headers = ['Accept: application/json'];
    if ($jsonBody !== null) {
        $headers[] = 'Content-Type: application/json';
    }
    if ($csrfToken !== null && $csrfToken !== '') {
        $headers[] = 'X-CSRF-Token: ' . $csrfToken;
    }

    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_TIMEOUT => 10,
    ]);

    if ($cookieFile !== null) {
        curl_setopt($ch, CURLOPT_COOKIEJAR, $cookieFile);
        curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieFile);
    }

    if ($jsonBody !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($jsonBody));
    }

    $raw = (string) curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $decoded = json_decode($raw, true);
    return [
        'status' => $status,
        'body' => is_array($decoded) ? $decoded : [],
        'raw' => $raw,
    ];
};

$pdo = cb_db();
$tag = bin2hex(random_bytes(4));

$emp1Email = "e2e_emp1_{$tag}@test.local";
$emp2Email = "e2e_emp2_{$tag}@test.local";
$adminEmail = "e2e_admin_{$tag}@test.local";
$studentEmail = "e2e_stu_{$tag}@test.local";
$password = 'WorkflowPass!123';

$emp1Cookie = tempnam(sys_get_temp_dir(), 'cb_emp1_');
$emp2Cookie = tempnam(sys_get_temp_dir(), 'cb_emp2_');
$adminCookie = tempnam(sys_get_temp_dir(), 'cb_admin_');
$stuCookie = tempnam(sys_get_temp_dir(), 'cb_stu_');

$createdJobIds = [];

try {
    // Prepare test admin & student accounts directly in DB (admin cannot register publicly)
    $hash = password_hash($password, PASSWORD_DEFAULT);
    $insUser = $pdo->prepare('INSERT INTO users (name, email, password_hash, role, is_active) VALUES (?, ?, ?, ?, 1)');
    $insUser->execute(["E2E Admin {$tag}", $adminEmail, $hash, 'admin']);
    $adminUserId = (int) $pdo->lastInsertId();

    $insUser->execute(["E2E Student {$tag}", $studentEmail, $hash, 'student']);
    $studentUserId = (int) $pdo->lastInsertId();
    $pdo->prepare('INSERT INTO job_seeker_profiles (user_id) VALUES (?)')->execute([$studentUserId]);

    $catId = (int) $pdo->query("SELECT id FROM categories WHERE is_active = 1 ORDER BY id ASC LIMIT 1")->fetchColumn();

    // 1. Register employer 1 & employer 2
    $reg1 = $httpCall('POST', '/auth/register', [
        'name' => "Employer One {$tag}",
        'email' => $emp1Email,
        'role' => 'employer',
        'company_name' => "Workflow Labs {$tag}",
        'location' => 'Bengaluru',
        'password' => $password,
        'password_confirmation' => $password,
    ]);
    $reg2 = $httpCall('POST', '/auth/register', [
        'name' => "Employer Two {$tag}",
        'email' => $emp2Email,
        'role' => 'employer',
        'company_name' => "Other Co {$tag}",
        'location' => 'Pune',
        'password' => $password,
        'password_confirmation' => $password,
    ]);
    $record('1. Register an employer', $reg1['status'] === 201 && $reg2['status'] === 201, "HTTP {$reg1['status']}");

    // 2. Log in as employer 1
    $login1 = $httpCall('POST', '/auth/login', ['email' => $emp1Email, 'password' => $password], $emp1Cookie);
    $emp1Csrf = (string) ($login1['body']['data']['csrf_token'] ?? '');
    $record('2. Log in as employer', $login1['status'] === 200 && $emp1Csrf !== '');

    // 3. Create job 1 & job 2 (job 2 will be rejected in step 14)
    $jobTitle = "E2E PHP Engineer {$tag}";
    $create1 = $httpCall('POST', '/employer/jobs', [
        'title' => $jobTitle,
        'location' => 'Bengaluru',
        'description' => 'End-to-end tested job description with at least twenty characters.',
        'salary_min' => 500000,
        'salary_max' => 800000,
        'currency' => 'INR',
        'job_type' => 'full-time',
        'experience_level' => 'entry',
        'category_id' => $catId,
        'skills' => ['PHP', 'MySQL'],
        'requirements' => ['MCA degree'],
        'benefits' => ['Hybrid work'],
    ], $emp1Cookie, $emp1Csrf);
    $job1Id = (int) ($create1['body']['data']['id'] ?? 0);
    if ($job1Id > 0) $createdJobIds[] = $job1Id;

    $create2 = $httpCall('POST', '/employer/jobs', [
        'title' => "Reject Candidate {$tag}",
        'location' => 'Delhi',
        'description' => 'Second job listing created to test admin rejection workflow cleanly.',
        'job_type' => 'contract',
        'category_id' => $catId,
        'skills' => ['Testing'],
    ], $emp1Cookie, $emp1Csrf);
    $job2Id = (int) ($create2['body']['data']['id'] ?? 0);
    if ($job2Id > 0) $createdJobIds[] = $job2Id;

    $record('3. Create a job as employer', $create1['status'] === 201 && $job1Id > 0);

    // 4. Verify new job is pending & unverified
    $empShow = $httpCall('GET', "/employer/jobs/{$job1Id}", null, $emp1Cookie);
    $record(
        '4. Verify new job defaults to pending & unverified',
        ($empShow['body']['data']['moderation_status'] ?? '') === 'pending'
            && ($empShow['body']['data']['availability_status'] ?? '') === 'unverified'
    );

    // 5. Verify pending job is NOT publicly visible
    $pubSearchPending = $httpCall('GET', '/jobs?keyword=' . urlencode($jobTitle));
    $pubDetailPending = $httpCall('GET', "/jobs/{$job1Id}");
    $record(
        '5. Verify pending job is hidden from public /jobs and /jobs/{id}',
        ($pubSearchPending['body']['data']['pagination']['total'] ?? -1) === 0 && $pubDetailPending['status'] === 404
    );

    // 6. Log in as admin
    $loginAdmin = $httpCall('POST', '/auth/login', ['email' => $adminEmail, 'password' => $password], $adminCookie);
    $adminCsrf = (string) ($loginAdmin['body']['data']['csrf_token'] ?? '');
    $record('6. Log in as admin', $loginAdmin['status'] === 200 && $adminCsrf !== '');

    // 7. Approve job 1 as admin
    $approveRes = $httpCall('PATCH', "/admin/jobs/{$job1Id}/moderation", [
        'action' => 'approve',
        'moderation_notes' => 'Looks good for publication.',
    ], $adminCookie, $adminCsrf);
    $record(
        '7. Admin approves the job (stays unverified availability)',
        $approveRes['status'] === 200
            && ($approveRes['body']['data']['moderation_status'] ?? '') === 'approved'
            && ($approveRes['body']['data']['availability_status'] ?? '') === 'unverified'
    );

    // 8 & 9 & 10. Verify publicly visible, search works, details load
    $pubSearchApproved = $httpCall('GET', '/jobs?keyword=' . urlencode($jobTitle) . '&location=Bengaluru&job_type=full-time');
    $pubItems = $pubSearchApproved['body']['data']['items'] ?? [];
    $pubDetailApproved = $httpCall('GET', "/jobs/{$job1Id}");
    $record('8. Approved job becomes publicly visible', count($pubItems) === 1 && (int) ($pubItems[0]['id'] ?? 0) === $job1Id);
    $record('9. Search/filter finds approved job', ($pubSearchApproved['body']['data']['pagination']['total'] ?? 0) === 1);
    $record('10. Public job details page loads real record', $pubDetailApproved['status'] === 200 && ($pubDetailApproved['body']['data']['title'] ?? '') === $jobTitle);

    // 11. Edit job as owner
    $editedTitle = "E2E PHP Engineer Updated {$tag}";
    $editRes = $httpCall('PUT', "/employer/jobs/{$job1Id}", [
        'title' => $editedTitle,
        'location' => 'Bengaluru',
        'description' => 'Updated job description still exceeding twenty characters easily.',
        'salary_min' => 550000,
        'salary_max' => 850000,
        'currency' => 'INR',
        'job_type' => 'full-time',
        'category_id' => $catId,
        'skills' => ['PHP', 'MySQL', 'React'],
    ], $emp1Cookie, $emp1Csrf);
    $record('11. Owner edits own job', $editRes['status'] === 200 && ($editRes['body']['data']['title'] ?? '') === $editedTitle);

    // 12. Verify another employer cannot modify it
    $login2 = $httpCall('POST', '/auth/login', ['email' => $emp2Email, 'password' => $password], $emp2Cookie);
    $emp2Csrf = (string) ($login2['body']['data']['csrf_token'] ?? '');
    $otherEdit = $httpCall('PUT', "/employer/jobs/{$job1Id}", [
        'title' => 'Hijacked Job Title',
        'location' => 'Mumbai',
        'description' => 'Attempted unauthorized cross-employer edit.',
        'job_type' => 'full-time',
        'category_id' => $catId,
    ], $emp2Cookie, $emp2Csrf);
    $record('12. Another employer cannot modify listing (404)', $otherEdit['status'] === 404);

    // 13. Verify student cannot create or moderate jobs
    $loginStu = $httpCall('POST', '/auth/login', ['email' => $studentEmail, 'password' => $password], $stuCookie);
    $stuCsrf = (string) ($loginStu['body']['data']['csrf_token'] ?? '');
    $stuCreate = $httpCall('POST', '/employer/jobs', ['title' => 'Nope'], $stuCookie, $stuCsrf);
    $stuModerate = $httpCall('PATCH', "/admin/jobs/{$job1Id}/moderation", ['action' => 'approve'], $stuCookie, $stuCsrf);
    $record('13. Student blocked from creating or moderating jobs (403)', $stuCreate['status'] === 403 && $stuModerate['status'] === 403);

    // 14. Reject job 2 and verify hidden publicly + audit log written
    $rejectRes = $httpCall('PATCH', "/admin/jobs/{$job2Id}/moderation", [
        'action' => 'reject',
        'moderation_notes' => 'Insufficient role details.',
    ], $adminCookie, $adminCsrf);
    $rejectedPub = $httpCall('GET', "/jobs/{$job2Id}");
    $logCountStmt = $pdo->prepare("SELECT COUNT(*) FROM admin_activity_logs WHERE admin_id = ? AND target_type = 'job' AND target_id IN (?, ?)");
    $logCountStmt->execute([$adminUserId, $job1Id, $job2Id]);
    $auditCount = (int) $logCountStmt->fetchColumn();
    $record(
        '14. Rejected job stays hidden publicly & admin_activity_logs recorded',
        $rejectRes['status'] === 200
            && ($rejectRes['body']['data']['moderation_status'] ?? '') === 'rejected'
            && $rejectedPub['status'] === 404
            && $auditCount === 2
    );
} finally {
    foreach ([$emp1Cookie, $emp2Cookie, $adminCookie, $stuCookie] as $cf) {
        if ($cf && is_file($cf)) @unlink($cf);
    }
    if ($createdJobIds !== []) {
        $ph = implode(',', array_fill(0, count($createdJobIds), '?'));
        $pdo->prepare("DELETE FROM jobs WHERE id IN ({$ph})")->execute($createdJobIds);
    }
    $pdo->prepare('DELETE FROM admin_activity_logs WHERE admin_id = (SELECT id FROM users WHERE email = ?)')->execute([$adminEmail]);
    $pdo->prepare('DELETE FROM login_attempts WHERE email IN (?, ?, ?, ?)')->execute([$emp1Email, $emp2Email, $adminEmail, $studentEmail]);
    $pdo->prepare('DELETE FROM users WHERE email IN (?, ?, ?, ?)')->execute([$emp1Email, $emp2Email, $adminEmail, $studentEmail]);
}

$failed = count(array_filter($results, static fn (array $r): bool => $r['status'] === 'FAIL'));
$passed = count(array_filter($results, static fn (array $r): bool => $r['status'] === 'PASS'));
echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
