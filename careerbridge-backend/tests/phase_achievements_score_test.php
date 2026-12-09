<?php
/**
 * CareerBridge - Achievements, Resume Parsing, Match Score & HR Review End-to-End Test
 * Run:
 *   C:\xampp\php\php.exe tests\phase_achievements_score_test.php
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

use CareerBridge\Services\ResumeMatchService;

$baseUrl = 'http://localhost/careerbridge-backend/api/v1';
$results = [];

$record = static function (string $name, bool $pass, string $detail = '') use (&$results): void {
    $status = $pass ? 'PASS' : 'FAIL';
    $results[] = ['name' => $name, 'status' => $status, 'detail' => $detail];
    echo sprintf("[%s] %s%s\n", $status, $name, $detail !== '' ? ' - ' . $detail : '');
};

/**
 * Build a minimal valid uncompressed ZIP/DOCX binary containing word/document.xml.
 */
$buildDocxBytes = static function (string $plainText): string {
    $escapedXml = htmlspecialchars($plainText, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    $docXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">'
        . '<w:body><w:p><w:r><w:t>' . $escapedXml . '</w:t></w:r></w:p></w:body></w:document>';

    $name = 'word/document.xml';
    $crc = crc32($docXml) & 0xffffffff;
    $size = strlen($docXml);

    $localHeader = pack(
        'VvvvvvVVVvv',
        0x04034b50, // local header sig
        20,         // version needed
        0,          // flag
        0,          // method = stored (0)
        0,          // mtime
        0,          // mdate
        $crc,
        $size,
        $size,
        strlen($name),
        0
    ) . $name . $docXml;

    $cdOffset = strlen($localHeader);
    $centralDir = pack(
        'VvvvvvvVVVvvvvvVV',
        0x02014b50, // central header sig
        20,
        20,
        0,
        0,
        0,
        0,
        $crc,
        $size,
        $size,
        strlen($name),
        0,
        0,
        0,
        0,
        0,
        0
    ) . $name;

    $eocd = pack(
        'VvvvvVVv',
        0x06054b50,
        0,
        0,
        1,
        1,
        strlen($centralDir),
        $cdOffset,
        0
    );

    return $localHeader . $centralDir . $eocd;
};

/**
 * Build a minimal valid PDF binary with a compressed text stream.
 */
$buildPdfBytes = static function (string $plainText): string {
    $escaped = strtr($plainText, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)']);
    $streamBody = "BT /F1 12 Tf 72 720 Td ({$escaped}) Tj ET";
    $compressed = gzcompress($streamBody);
    $stream = is_string($compressed) ? $compressed : $streamBody;
    return "%PDF-1.4\n1 0 obj\n<< /Length " . strlen($stream) . " >>\nstream\n"
        . $stream
        . "\nendstream\nendobj\n%%EOF\n";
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

$httpUpload = static function (
    string $path,
    string $filePath,
    string $mimeType,
    string $fileName,
    string $cookieFile,
    string $csrfToken,
    string $fieldName = 'resume'
) use ($baseUrl): array {
    $ch = curl_init($baseUrl . $path);
    $cfile = new CURLFile($filePath, $mimeType, $fileName);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_COOKIEJAR => $cookieFile,
        CURLOPT_COOKIEFILE => $cookieFile,
        CURLOPT_HTTPHEADER => [
            'Accept: application/json',
            'X-CSRF-Token: ' . $csrfToken,
        ],
        CURLOPT_POSTFIELDS => [$fieldName => $cfile],
        CURLOPT_TIMEOUT => 15,
    ]);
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

// ---------------------------------------------------------------------------
// 1. Unit Tests: DOCX & PDF extraction + Deterministic Scoring
// ---------------------------------------------------------------------------
$tmpDocx = tempnam(sys_get_temp_dir(), 'cb_docx_') . '.docx';
$tmpPdf = tempnam(sys_get_temp_dir(), 'cb_pdf_') . '.pdf';
file_put_contents($tmpDocx, $buildDocxBytes('Senior PHP MySQL React TypeScript REST API Developer'));
file_put_contents($tmpPdf, $buildPdfBytes('Python Data Analyst SQL Pandas Tableau'));

$matcher = new ResumeMatchService();
$docxText = $matcher->extractText($tmpDocx, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document');
$pdfText = $matcher->extractText($tmpPdf, 'application/pdf');

$record(
    'DOCX text extraction works cleanly without external binaries',
    str_contains($docxText, 'PHP') && str_contains($docxText, 'MySQL') && str_contains($docxText, 'React'),
    $docxText
);
$record(
    'PDF text extraction decompresses and extracts Tj text cleanly',
    str_contains($pdfText, 'Python') && str_contains($pdfText, 'Pandas'),
    $pdfText
);

$sampleJob = [
    'title' => 'Full Stack PHP React Engineer',
    'description' => 'Build REST API services using PHP, MySQL, React, TypeScript, and Docker.',
    'skills' => json_encode(['PHP', 'MySQL', 'React', 'Docker']),
    'requirements' => json_encode(['REST API architecture', 'TypeScript UI']),
    'experience_level' => 'mid',
];
$strongProfile = [
    'headline' => 'Full Stack Developer',
    'bio' => 'Built REST API platforms',
    'skills' => ['TypeScript'],
    'experience_years' => 3.0,
    'achievements' => [
        ['title' => 'PHP MySQL Hackathon Winner', 'issuer' => 'TechFest', 'year' => '2025', 'description' => 'Built scalable React and PHP backend'],
    ],
];
$weakProfile = [
    'headline' => 'Graphic Designer',
    'bio' => 'Illustration and print media',
    'skills' => ['Photoshop'],
    'experience_years' => 0.0,
    'achievements' => [],
];

$strongScore = $matcher->calculateMatch(
    $sampleJob,
    $strongProfile,
    $tmpDocx,
    'application/vnd.openxmlformats-officedocument.wordprocessingml.document'
);
$weakScore = $matcher->calculateMatch(
    $sampleJob,
    $weakProfile,
    $tmpPdf,
    'application/pdf'
);

$record(
    'Strong matching resume + achievements yields higher score than non-matching resume',
    $strongScore['match_score'] >= 70 && $weakScore['match_score'] <= 35 && $strongScore['match_score'] > $weakScore['match_score'],
    "strong={$strongScore['match_score']}%, weak={$weakScore['match_score']}%"
);
$record(
    'Match breakdown accurately tracks matched and missing skills',
    in_array('PHP', $strongScore['match_details']['matched_skills'], true)
        && in_array('MySQL', $strongScore['match_details']['matched_skills'], true)
        && in_array('React', $strongScore['match_details']['matched_skills'], true)
        && in_array('Docker', $strongScore['match_details']['missing_skills'], true)
        && ($strongScore['match_details']['achievements_count'] === 1),
    json_encode($strongScore['match_details'])
);

// ---------------------------------------------------------------------------
// 2. End-to-End HTTP + DB Workflow Test
// ---------------------------------------------------------------------------
$pdo = cb_db();
$suffix = bin2hex(random_bytes(4));
$empAEmail = "hr.alpha.{$suffix}@test.careerbridge.local";
$empBEmail = "hr.beta.{$suffix}@test.careerbridge.local";
$stuEmail = "candidate.{$suffix}@test.careerbridge.local";
$adminEmail = "admin.ach.{$suffix}@test.careerbridge.local";
$password = 'TestPass@2026';

$empACookie = tempnam(sys_get_temp_dir(), 'cb_ea_');
$empBCookie = tempnam(sys_get_temp_dir(), 'cb_eb_');
$stuCookie = tempnam(sys_get_temp_dir(), 'cb_st_');
$adminCookie = tempnam(sys_get_temp_dir(), 'cb_ad_');

$createdUserIds = [];
$createdJobId = null;
$uploadedResumeStorageFile = null;

try {
    // Register & login Employer A, Employer B, Student
    $regEA = $httpCall('POST', '/auth/register', [
        'name' => 'Alpha HR Lead',
        'email' => $empAEmail,
        'role' => 'employer',
        'company_name' => "Alpha Systems {$suffix}",
        'location' => 'Remote',
        'password' => $password,
        'password_confirmation' => $password,
    ]);
    if (isset($regEA['body']['data']['user']['id'])) {
        $createdUserIds[] = (int) $regEA['body']['data']['user']['id'];
    }
    $loginEA = $httpCall('POST', '/auth/login', ['email' => $empAEmail, 'password' => $password], $empACookie);
    $empACsrf = (string) ($loginEA['body']['data']['csrf_token'] ?? '');

    $regEB = $httpCall('POST', '/auth/register', [
        'name' => 'Beta HR Lead',
        'email' => $empBEmail,
        'role' => 'employer',
        'company_name' => "Beta Systems {$suffix}",
        'location' => 'Remote',
        'password' => $password,
        'password_confirmation' => $password,
    ]);
    if (isset($regEB['body']['data']['user']['id'])) {
        $createdUserIds[] = (int) $regEB['body']['data']['user']['id'];
    }
    $loginEB = $httpCall('POST', '/auth/login', ['email' => $empBEmail, 'password' => $password], $empBCookie);
    $empBCsrf = (string) ($loginEB['body']['data']['csrf_token'] ?? '');

    $regStu = $httpCall('POST', '/auth/register', [
        'name' => 'Asha Candidate',
        'email' => $stuEmail,
        'role' => 'student',
        'password' => $password,
        'password_confirmation' => $password,
    ]);
    if (isset($regStu['body']['data']['user']['id'])) {
        $createdUserIds[] = (int) $regStu['body']['data']['user']['id'];
    }
    $loginStu = $httpCall('POST', '/auth/login', ['email' => $stuEmail, 'password' => $password], $stuCookie);
    $stuCsrf = (string) ($loginStu['body']['data']['csrf_token'] ?? '');

    // Create temporary admin user
    $hash = password_hash($password, PASSWORD_BCRYPT);
    $admIns = $pdo->prepare("INSERT INTO users (name, email, password_hash, role, is_active) VALUES (?, ?, ?, 'admin', 1)");
    $admIns->execute(['Test Moderator', $adminEmail, $hash]);
    $createdUserIds[] = (int) $pdo->lastInsertId();

    $admLogin = $httpCall('POST', '/auth/login', ['email' => $adminEmail, 'password' => $password], $adminCookie);
    $admCsrf = (string) ($admLogin['body']['data']['csrf_token'] ?? '');

    $catId = (int) ($pdo->query('SELECT id FROM categories WHERE is_active = 1 LIMIT 1')->fetchColumn() ?: 1);

    // Employer A creates a job
    $jobResp = $httpCall('POST', '/employer/jobs', [
        'title' => "Backend PHP & React Engineer {$suffix}",
        'company_name' => "Alpha Systems {$suffix}",
        'location' => 'Remote',
        'description' => 'We are hiring a full-stack developer experienced in PHP, MySQL, React, TypeScript, REST APIs, and Docker.',
        'salary_min' => 80000,
        'salary_max' => 110000,
        'currency' => 'USD',
        'job_type' => 'full-time',
        'experience_level' => 'mid',
        'category_id' => $catId,
        'skills' => ['PHP', 'MySQL', 'React', 'Docker'],
        'requirements' => ['3+ years PHP and MySQL'],
        'benefits' => ['Remote flexibility'],
    ], $empACookie, $empACsrf);

    $createdJobId = isset($jobResp['body']['data']['id']) ? (int) $jobResp['body']['data']['id'] : null;
    $record('Employer A creates job listing', $jobResp['status'] === 201 && $createdJobId !== null);

    // Admin approves job
    $appJobResp = $httpCall('PATCH', "/admin/jobs/{$createdJobId}/moderation", [
        'action' => 'approve',
        'moderation_notes' => 'Approved for match score test',
    ], $adminCookie, $admCsrf);
    $record('Admin approves job listing', $appJobResp['status'] === 200);

    // Student uploads an achievement certificate file -> stored in unstructured db/achievements/<User Name>/
    $achCertResp = $httpUpload(
        '/student/achievements/file',
        $tmpPdf,
        'application/pdf',
        'hackathon_certificate.pdf',
        $stuCookie,
        $stuCsrf,
        'file'
    );
    $achStoredName = (string) ($achCertResp['body']['data']['attachment_stored_name'] ?? '');
    $achLocalDir = CB_UNSTRUCTURED_DB_PATH . DIRECTORY_SEPARATOR . 'achievements' . DIRECTORY_SEPARATOR . 'Asha Candidate';
    $achLocalFile = $achLocalDir . DIRECTORY_SEPARATOR . $achStoredName;
    $record(
        'Achievement certificate stored under unstructured db/achievements/<User Name>/',
        $achCertResp['status'] === 201 && $achStoredName !== '' && is_file($achLocalFile),
        $achLocalFile
    );

    // Student adds Achievements to profile (including attached certificate metadata)
    $profUpd = $httpCall('PUT', '/student/profile', [
        'name' => 'Asha Candidate',
        'headline' => 'Full Stack PHP & React Engineer',
        'location' => 'Bengaluru',
        'bio' => 'Built REST API services with PHP, MySQL, and TypeScript.',
        'experience_years' => 3.0,
        'skills' => ['PHP', 'MySQL', 'TypeScript'],
        'preferred_job_types' => ['full-time'],
        'education' => [
            ['degree' => 'B.Tech CSE', 'institution' => 'State Tech University', 'field' => 'CS', 'graduation_year' => '2023'],
        ],
        'achievements' => [
            [
                'title' => 'National Hackathon Winner',
                'issuer' => 'DevConf India',
                'year' => '2025',
                'description' => 'Built high-throughput PHP and React talent matching platform.',
                'attachment_filename' => 'hackathon_certificate.pdf',
                'attachment_stored_name' => $achStoredName,
                'attachment_mime' => 'application/pdf',
                'attachment_size' => (int) filesize($tmpPdf),
            ],
            [
                'title' => 'AWS Cloud Practitioner',
                'issuer' => 'Amazon Web Services',
                'year' => '2024',
                'description' => 'Certified in cloud fundamentals and security.',
            ],
        ],
    ], $stuCookie, $stuCsrf);

    $profGet = $httpCall('GET', '/student/profile', null, $stuCookie);
    $savedAchievements = $profGet['body']['data']['achievements'] ?? [];
    $achJsonSnapshot = $achLocalDir . DIRECTORY_SEPARATOR . 'achievements.json';
    $record(
        'Student saves profile achievements and syncs achievements.json in unstructured db',
        $profUpd['status'] === 200 && $profGet['status'] === 200 && count($savedAchievements) === 2
            && ($savedAchievements[0]['title'] ?? '') === 'National Hackathon Winner'
            && is_file($achJsonSnapshot),
        'count=' . count($savedAchievements)
    );

    // Student uploads DOCX resume -> stored in unstructured db/resume/<User Name>/
    $upResp = $httpUpload(
        '/student/resume',
        $tmpDocx,
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'asha_resume.docx',
        $stuCookie,
        $stuCsrf,
        'resume'
    );
    $resumeId = (int) ($upResp['body']['data']['id'] ?? 0);
    $resumeLocalDir = CB_UNSTRUCTURED_DB_PATH . DIRECTORY_SEPARATOR . 'resume' . DIRECTORY_SEPARATOR . 'Asha Candidate';
    $resumeStoredInPersonFolder = false;
    if ($resumeId > 0) {
        $sfStmt = $pdo->prepare('SELECT stored_filename, storage_path FROM resumes WHERE id = ? LIMIT 1');
        $sfStmt->execute([$resumeId]);
        $rRow = $sfStmt->fetch(PDO::FETCH_ASSOC);
        if ($rRow) {
            $uploadedResumeStorageFile = CB_BASE_PATH . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, (string) $rRow['storage_path']);
            $resumeStoredInPersonFolder = str_starts_with((string) $rRow['storage_path'], 'unstructured db/resume/Asha Candidate/')
                && is_file($uploadedResumeStorageFile);
        }
    }
    $record(
        'Student DOCX resume stored under unstructured db/resume/<User Name>/',
        $upResp['status'] === 201 && $resumeId > 0 && $resumeStoredInPersonFolder
    );

    // Student previews resume score (auto top matches + specific job_id) BEFORE applying
    $autoScoreResp = $httpCall('GET', "/student/resume/{$resumeId}/score", null, $stuCookie);
    $autoData = $autoScoreResp['body']['data'] ?? [];
    $topMatches = $autoData['top_job_matches'] ?? [];
    $record(
        'Student can preview resume word count and auto top job matches before applying',
        $autoScoreResp['status'] === 200
            && ($autoData['resume_text_extracted'] ?? false) === true
            && ((int) ($autoData['word_count'] ?? 0)) > 0
            && is_array($topMatches) && count($topMatches) >= 1,
        'words=' . ($autoData['word_count'] ?? 'n/a') . ', matches=' . count($topMatches)
    );

    $specificScoreResp = $httpCall('GET', "/student/resume/{$resumeId}/score?job_id={$createdJobId}", null, $stuCookie);
    $specData = $specificScoreResp['body']['data'] ?? [];
    $record(
        'Student can preview resume match score against a specific approved job',
        $specificScoreResp['status'] === 200
            && ((int) ($specData['job_id'] ?? 0)) === $createdJobId
            && is_int($specData['match_score'] ?? null)
            && ((int) $specData['match_score']) >= 70
            && in_array('PHP', $specData['match_details']['matched_skills'] ?? [], true),
        'preview_score=' . var_export($specData['match_score'] ?? null, true)
    );

    $empScoreForbidden = $httpCall('GET', "/student/resume/{$resumeId}/score", null, $empACookie);
    $record(
        'Employer cannot call student resume score preview endpoint (RBAC 403)',
        $empScoreForbidden['status'] === 403,
        'http=' . $empScoreForbidden['status']
    );

    // Student applies to approved job
    $applyResp = $httpCall('POST', "/jobs/{$createdJobId}/apply", [
        'resume_id' => $resumeId,
        'cover_letter' => 'Excited to contribute PHP, MySQL, and React expertise.',
    ], $stuCookie, $stuCsrf);

    $appData = $applyResp['body']['data'] ?? [];
    $appId = (int) ($appData['id'] ?? 0);
    $matchScore = $appData['match_score'] ?? null;
    $matchDetails = $appData['match_details'] ?? [];

    $record(
        'Applying to job computes and returns resume match score and breakdown for job seeker',
        $applyResp['status'] === 201
            && is_int($matchScore)
            && $matchScore >= 70
            && is_array($matchDetails)
            && ($matchDetails['resume_text_extracted'] ?? false) === true
            && in_array('PHP', $matchDetails['matched_skills'] ?? [], true)
            && in_array('Docker', $matchDetails['missing_skills'] ?? [], true),
        "appId={$appId}, score=" . var_export($matchScore, true)
    );

    // Student dashboard & applications list expose match_score
    $stuAppsResp = $httpCall('GET', '/student/applications', null, $stuCookie);
    $firstApp = $stuAppsResp['body']['data'][0] ?? [];
    $stuDashResp = $httpCall('GET', '/student/dashboard', null, $stuCookie);
    $dashRecent = $stuDashResp['body']['data']['recent_applications'][0] ?? [];

    $record(
        'Student applications list & dashboard expose match_score',
        $stuAppsResp['status'] === 200
            && ($firstApp['match_score'] ?? null) === $matchScore
            && ($dashRecent['match_score'] ?? null) === $matchScore
    );

    // Employer A inspects applicants -> sees match_score AND achievements
    $hrAppsResp = $httpCall('GET', "/employer/jobs/{$createdJobId}/applicants", null, $empACookie);
    $hrApp = $hrAppsResp['body']['data'][0] ?? [];
    $record(
        'HR/Employer sees applicant match score, breakdown, and achievements',
        $hrAppsResp['status'] === 200
            && ($hrApp['match_score'] ?? null) === $matchScore
            && is_array($hrApp['achievements'] ?? null)
            && count($hrApp['achievements']) === 2
            && ($hrApp['achievements'][0]['title'] ?? '') === 'National Hackathon Winner',
        'hr_score=' . var_export($hrApp['match_score'] ?? null, true)
    );

    // Employer A downloads candidate resume and achievement certificate via private routes
    $dlResp = $httpCall('GET', "/employer/applications/{$appId}/resume", null, $empACookie);
    $dlAchResp = $httpCall('GET', "/employer/applications/{$appId}/achievement-file/" . rawurlencode($achStoredName), null, $empACookie);
    $record(
        'Employer A can download applicant resume and achievement certificate safely',
        $dlResp['status'] === 200 && str_starts_with($dlResp['raw'], "PK\x03\x04")
            && $dlAchResp['status'] === 200 && str_starts_with($dlAchResp['raw'], '%PDF-'),
        'res_http=' . $dlResp['status'] . ', ach_http=' . $dlAchResp['status']
    );

    // Employer A shortlists candidate
    $shortResp = $httpCall('PATCH', "/employer/applications/{$appId}/status", [
        'status' => 'shortlisted',
        'employer_notes' => 'Strong PHP + Hackathon background',
    ], $empACookie, $empACsrf);
    $record(
        'Employer A can shortlist applicant with HR notes',
        $shortResp['status'] === 200 && ($shortResp['body']['data']['status'] ?? '') === 'shortlisted'
    );

    // Security isolation checks
    $empBApps = $httpCall('GET', "/employer/jobs/{$createdJobId}/applicants", null, $empBCookie);
    $empBResume = $httpCall('GET', "/employer/applications/{$appId}/resume", null, $empBCookie);
    $empBAch = $httpCall('GET', "/employer/applications/{$appId}/achievement-file/" . rawurlencode($achStoredName), null, $empBCookie);
    $empBShort = $httpCall('PATCH', "/employer/applications/{$appId}/status", ['status' => 'rejected'], $empBCookie, $empBCsrf);
    $stuAsHr = $httpCall('GET', "/employer/jobs/{$createdJobId}/applicants", null, $stuCookie);

    $record(
        'Cross-employer & student RBAC isolation enforced on applicant endpoints',
        $empBApps['status'] === 404
            && $empBResume['status'] === 404
            && $empBAch['status'] === 404
            && $empBShort['status'] === 404
            && $stuAsHr['status'] === 403,
        "eb_apps={$empBApps['status']}, eb_res={$empBResume['status']}, eb_ach={$empBAch['status']}, eb_upd={$empBShort['status']}, stu={$stuAsHr['status']}"
    );
} finally {
    foreach ([$tmpDocx, $tmpPdf, $empACookie, $empBCookie, $stuCookie, $adminCookie] as $f) {
        if (is_string($f) && is_file($f)) {
            @unlink($f);
        }
    }
    if ($uploadedResumeStorageFile !== null && is_file($uploadedResumeStorageFile)) {
        @unlink($uploadedResumeStorageFile);
    }
    foreach ([
        CB_UNSTRUCTURED_DB_PATH . DIRECTORY_SEPARATOR . 'resume' . DIRECTORY_SEPARATOR . 'Asha Candidate',
        CB_UNSTRUCTURED_DB_PATH . DIRECTORY_SEPARATOR . 'achievements' . DIRECTORY_SEPARATOR . 'Asha Candidate',
    ] as $testPersonDir) {
        if (is_dir($testPersonDir)) {
            foreach (glob($testPersonDir . DIRECTORY_SEPARATOR . '*') ?: [] as $fileInDir) {
                if (is_file($fileInDir)) {
                    @unlink($fileInDir);
                }
            }
            @rmdir($testPersonDir);
        }
    }

    if ($createdJobId !== null) {
        $pdo->prepare('DELETE FROM applications WHERE job_id = ?')->execute([$createdJobId]);
        $pdo->prepare('DELETE FROM admin_activity_logs WHERE target_type = ? AND target_id = ?')->execute(['job', $createdJobId]);
        $pdo->prepare('DELETE FROM jobs WHERE id = ?')->execute([$createdJobId]);
    }
    if ($createdUserIds !== []) {
        $placeholders = implode(',', array_fill(0, count($createdUserIds), '?'));
        $pdo->prepare("DELETE FROM notifications WHERE user_id IN ($placeholders)")->execute($createdUserIds);
        $pdo->prepare("DELETE FROM resumes WHERE user_id IN ($placeholders)")->execute($createdUserIds);
        $pdo->prepare("DELETE FROM users WHERE id IN ($placeholders)")->execute($createdUserIds);
    }
}

$failures = array_filter($results, static fn (array $r): bool => $r['status'] !== 'PASS');
echo "\nSummary: " . (count($results) - count($failures)) . '/' . count($results) . " checks passed.\n";
exit(count($failures) > 0 ? 1 : 0);
