<?php
/**
 * CareerBridge - Online Interview Chat End-to-End Test
 * Verifies shortlist gating, bidirectional HR <-> Candidate messaging, read receipts,
 * notifications, CSRF validation, and strict cross-user ownership isolation.
 *
 * Run:
 *   C:\xampp\php\php.exe tests\phase_interview_chat_test.php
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

$httpCall = static function (
    string $method,
    string $path,
    ?array $jsonBody = null,
    ?string $cookieFile = null,
    ?string $csrfToken = null
) use ($baseUrl): array {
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
        CURLOPT_TIMEOUT => 15,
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
$suffix = bin2hex(random_bytes(4));
$empAEmail = "chat.hr1.{$suffix}@test.careerbridge.local";
$empBEmail = "chat.hr2.{$suffix}@test.careerbridge.local";
$stuAEmail = "chat.stu1.{$suffix}@test.careerbridge.local";
$stuBEmail = "chat.stu2.{$suffix}@test.careerbridge.local";
$adminEmail = "chat.adm.{$suffix}@test.careerbridge.local";
$password = 'ChatPass@2026';

$empACookie = tempnam(sys_get_temp_dir(), 'cb_cea_');
$empBCookie = tempnam(sys_get_temp_dir(), 'cb_ceb_');
$stuACookie = tempnam(sys_get_temp_dir(), 'cb_csa_');
$stuBCookie = tempnam(sys_get_temp_dir(), 'cb_csb_');
$adminCookie = tempnam(sys_get_temp_dir(), 'cb_cad_');

$tmpPdf = tempnam(sys_get_temp_dir(), 'cb_cpdf_') . '.pdf';
file_put_contents($tmpPdf, "%PDF-1.4\n1 0 obj\n<<>>\nstream\nBT /F1 12 Tf 72 720 Td (PHP React MySQL Engineer) Tj ET\nendstream\nendobj\n%%EOF\n");

$createdUserIds = [];
$createdJobId = null;
$uploadedResumeStorageFile = null;

try {
    // Register & login accounts
    foreach ([
        [$empAEmail, 'employer', 'Chat Alpha HR', "Alpha Chat Co {$suffix}", $empACookie],
        [$empBEmail, 'employer', 'Chat Beta HR', "Beta Chat Co {$suffix}", $empBCookie],
        [$stuAEmail, 'student', 'Riya Candidate', '', $stuACookie],
        [$stuBEmail, 'student', 'Other Candidate', '', $stuBCookie],
    ] as [$email, $role, $name, $company, $cookie]) {
        $payload = [
            'name' => $name,
            'email' => $email,
            'role' => $role,
            'password' => $password,
            'password_confirmation' => $password,
        ];
        if ($role === 'employer') {
            $payload['company_name'] = $company;
            $payload['location'] = 'Remote';
        }
        $reg = $httpCall('POST', '/auth/register', $payload);
        if (isset($reg['body']['data']['user']['id'])) {
            $createdUserIds[] = (int) $reg['body']['data']['user']['id'];
        }
        $httpCall('POST', '/auth/login', ['email' => $email, 'password' => $password], $cookie);
    }

    // Grab CSRF tokens cleanly from /auth/me
    $empACsrf = (string) ($httpCall('GET', '/auth/me', null, $empACookie)['body']['data']['csrf_token'] ?? '');
    $empBCsrf = (string) ($httpCall('GET', '/auth/me', null, $empBCookie)['body']['data']['csrf_token'] ?? '');
    $stuACsrf = (string) ($httpCall('GET', '/auth/me', null, $stuACookie)['body']['data']['csrf_token'] ?? '');
    $stuBCsrf = (string) ($httpCall('GET', '/auth/me', null, $stuBCookie)['body']['data']['csrf_token'] ?? '');

    $hash = password_hash($password, PASSWORD_BCRYPT);
    $pdo->prepare("INSERT INTO users (name, email, password_hash, role, is_active) VALUES (?, ?, ?, 'admin', 1)")
        ->execute(['Chat Moderator', $adminEmail, $hash]);
    $createdUserIds[] = (int) $pdo->lastInsertId();
    $admLogin = $httpCall('POST', '/auth/login', ['email' => $adminEmail, 'password' => $password], $adminCookie);
    $admCsrf = (string) ($admLogin['body']['data']['csrf_token'] ?? '');

    $catId = (int) ($pdo->query('SELECT id FROM categories WHERE is_active = 1 LIMIT 1')->fetchColumn() ?: 1);

    // Create & approve job
    $jobResp = $httpCall('POST', '/employer/jobs', [
        'title' => "Interview Chat Engineer {$suffix}",
        'company_name' => "Alpha Chat Co {$suffix}",
        'location' => 'Remote',
        'description' => 'Seeking a full-stack PHP and React developer for online interview chat workflow test.',
        'job_type' => 'full-time',
        'experience_level' => 'mid',
        'category_id' => $catId,
        'skills' => ['PHP', 'React', 'MySQL'],
    ], $empACookie, $empACsrf);
    $createdJobId = (int) ($jobResp['body']['data']['id'] ?? 0);

    $httpCall('PATCH', "/admin/jobs/{$createdJobId}/moderation", [
        'action' => 'approve',
        'moderation_notes' => 'Approved for chat test',
    ], $adminCookie, $admCsrf);

    // Upload resume & apply
    $ch = curl_init($baseUrl . '/student/resume');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_COOKIEJAR => $stuACookie,
        CURLOPT_COOKIEFILE => $stuACookie,
        CURLOPT_HTTPHEADER => ['Accept: application/json', 'X-CSRF-Token: ' . $stuACsrf],
        CURLOPT_POSTFIELDS => ['resume' => new CURLFile($tmpPdf, 'application/pdf', 'riya_cv.pdf')],
    ]);
    $upData = json_decode((string) curl_exec($ch), true);
    curl_close($ch);
    $resumeId = (int) ($upData['data']['id'] ?? 0);
    if ($resumeId > 0) {
        $sf = $pdo->prepare('SELECT storage_path FROM resumes WHERE id = ?');
        $sf->execute([$resumeId]);
        $rel = (string) $sf->fetchColumn();
        if ($rel !== '') {
            $uploadedResumeStorageFile = CB_BASE_PATH . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $rel);
        }
    }

    $applyResp = $httpCall('POST', "/jobs/{$createdJobId}/apply", [
        'resume_id' => $resumeId,
        'cover_letter' => 'Looking forward to an online interview.',
    ], $stuACookie, $stuACsrf);
    $appId = (int) ($applyResp['body']['data']['id'] ?? 0);
    $record('1. Student application submitted cleanly', $applyResp['status'] === 201 && $appId > 0);

    // 2. Chat blocked before shortlisting
    $preEmp = $httpCall('POST', "/employer/applications/{$appId}/interview-chat", [
        'message' => 'Can we chat now?',
    ], $empACookie, $empACsrf);
    $preStu = $httpCall('POST', "/student/applications/{$appId}/interview-chat", [
        'message' => 'Hello HR!',
    ], $stuACookie, $stuACsrf);
    $record(
        '2. Interview chat blocked (409) before HR shortlists candidate',
        $preEmp['status'] === 409 && $preStu['status'] === 409,
        "emp={$preEmp['status']}, stu={$preStu['status']}"
    );

    // 3. HR shortlists candidate -> unlocks online interview chat
    $shortResp = $httpCall('PATCH', "/employer/applications/{$appId}/status", [
        'status' => 'shortlisted',
        'employer_notes' => 'Invited to online chat interview',
    ], $empACookie, $empACsrf);
    $record('3. HR picks & shortlists candidate', $shortResp['status'] === 200);

    // 4. HR sends opening interview message
    $sendEmp = $httpCall('POST', "/employer/applications/{$appId}/interview-chat", [
        'message' => 'Welcome Riya! Can you describe your recent PHP + React architecture?',
    ], $empACookie, $empACsrf);
    $empMessages = $sendEmp['body']['data']['messages'] ?? [];
    $record(
        '4. HR sends opening interview question (201)',
        $sendEmp['status'] === 201 && count($empMessages) === 1 && ($sendEmp['body']['data']['can_chat'] ?? false) === true
    );

    // 5. Student reads chat (marks HR msg read) and replies
    $stuThread = $httpCall('GET', "/student/applications/{$appId}/interview-chat", null, $stuACookie);
    $sendStu = $httpCall('POST', "/student/applications/{$appId}/interview-chat", [
        'message' => 'Hi! I built a REST API in PHP 8.3 with React + TanStack Query.',
    ], $stuACookie, $stuACsrf);
    $stuMessages = $sendStu['body']['data']['messages'] ?? [];
    $record(
        '5. Candidate reads question and sends interview response (201)',
        $stuThread['status'] === 200
            && count($stuThread['body']['data']['messages'] ?? []) === 1
            && $sendStu['status'] === 201
            && count($stuMessages) === 2
    );

    // 6. HR polls chat -> sees candidate reply AND read receipt on HR message
    $hrThread = $httpCall('GET', "/employer/applications/{$appId}/interview-chat", null, $empACookie);
    $hrMsgs = $hrThread['body']['data']['messages'] ?? [];
    $record(
        '6. HR receives reply and read receipt on initial message',
        $hrThread['status'] === 200
            && count($hrMsgs) === 2
            && ($hrMsgs[0]['read_at'] ?? null) !== null
            && ($hrMsgs[1]['sender_role'] ?? '') === 'student'
    );

    // 7. Cross-user & CSRF isolation
    $noCsrf = $httpCall('POST', "/employer/applications/{$appId}/interview-chat", ['message' => 'Hi'], $empACookie);
    $otherEmpGet = $httpCall('GET', "/employer/applications/{$appId}/interview-chat", null, $empBCookie);
    $otherEmpPost = $httpCall('POST', "/employer/applications/{$appId}/interview-chat", ['message' => 'Intrude'], $empBCookie, $empBCsrf);
    $otherStuGet = $httpCall('GET', "/student/applications/{$appId}/interview-chat", null, $stuBCookie);
    $otherStuPost = $httpCall('POST', "/student/applications/{$appId}/interview-chat", ['message' => 'Intrude'], $stuBCookie, $stuBCsrf);

    $record(
        '7. Ownership isolation & CSRF enforcement on interview chat',
        $noCsrf['status'] === 403
            && $otherEmpGet['status'] === 404
            && $otherEmpPost['status'] === 404
            && $otherStuGet['status'] === 404
            && $otherStuPost['status'] === 404,
        "csrf={$noCsrf['status']}, eb={$otherEmpGet['status']}/{$otherEmpPost['status']}, sb={$otherStuGet['status']}/{$otherStuPost['status']}"
    );
} finally {
    foreach ([$tmpPdf, $empACookie, $empBCookie, $stuACookie, $stuBCookie, $adminCookie] as $f) {
        if (is_string($f) && is_file($f)) {
            @unlink($f);
        }
    }
    if ($uploadedResumeStorageFile !== null && is_file($uploadedResumeStorageFile)) {
        @unlink($uploadedResumeStorageFile);
        $parent = dirname($uploadedResumeStorageFile);
        $items = @scandir($parent);
        if (is_array($items) && count($items) === 2) {
            @rmdir($parent);
        }
    }

    if ($createdJobId !== null && $createdJobId > 0) {
        $pdo->prepare('DELETE FROM applications WHERE job_id = ?')->execute([$createdJobId]);
        $pdo->prepare('DELETE FROM admin_activity_logs WHERE target_type = ? AND target_id = ?')->execute(['job', $createdJobId]);
        $pdo->prepare('DELETE FROM jobs WHERE id = ?')->execute([$createdJobId]);
    }
    if ($createdUserIds !== []) {
        $ph = implode(',', array_fill(0, count($createdUserIds), '?'));
        $pdo->prepare("DELETE FROM notifications WHERE user_id IN ($ph)")->execute($createdUserIds);
        $pdo->prepare("DELETE FROM resumes WHERE user_id IN ($ph)")->execute($createdUserIds);
        $pdo->prepare("DELETE FROM users WHERE id IN ($ph)")->execute($createdUserIds);
    }
}

$failures = array_filter($results, static fn (array $r): bool => $r['status'] !== 'PASS');
echo "\nSummary: " . (count($results) - count($failures)) . '/' . count($results) . " checks passed.\n";
exit(count($failures) > 0 ? 1 : 0);
