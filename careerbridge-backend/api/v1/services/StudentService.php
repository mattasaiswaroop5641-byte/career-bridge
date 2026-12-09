<?php
/**
 * CareerBridge - Student Profile, Saved Jobs & Dashboard Service
 * Phase D: Profile management, wishlist operations, and live student dashboard metrics.
 */

declare(strict_types=1);

namespace CareerBridge\Services;

use PDO;
use PDOException;
use RuntimeException;

final class StudentService
{
    private PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? cb_db();
    }

    /**
     * Fetch student profile joined with users.name & email (ensuring profile row exists).
     *
     * @return array<string, mixed>|null
     */
    public function getProfile(int $userId): ?array
    {
        $uStmt = $this->pdo->prepare(
            "SELECT id, name, email, role FROM users WHERE id = ? AND role = 'student' AND is_active = 1 LIMIT 1"
        );
        $uStmt->bindValue(1, $userId, PDO::PARAM_INT);
        $uStmt->execute();
        $user = $uStmt->fetch(PDO::FETCH_ASSOC);

        if (!$user) {
            return null;
        }

        $pStmt = $this->pdo->prepare(
            'SELECT id, headline, phone, location, bio, education, achievements, experience_years,
                    skills, preferred_job_types, portfolio_url, linkedin_url, github_url,
                    created_at, updated_at
             FROM job_seeker_profiles
             WHERE user_id = ?
             LIMIT 1'
        );
        $pStmt->bindValue(1, $userId, PDO::PARAM_INT);
        $pStmt->execute();
        $profile = $pStmt->fetch(PDO::FETCH_ASSOC);

        if (!$profile) {
            $ins = $this->pdo->prepare('INSERT INTO job_seeker_profiles (user_id) VALUES (?)');
            $ins->bindValue(1, $userId, PDO::PARAM_INT);
            $ins->execute();

            $pStmt->execute();
            $profile = $pStmt->fetch(PDO::FETCH_ASSOC);
        }

        return [
            'user_id' => (int) $user['id'],
            'name' => (string) $user['name'],
            'email' => (string) $user['email'],
            'headline' => $profile['headline'] ?? null,
            'phone' => $profile['phone'] ?? null,
            'location' => $profile['location'] ?? null,
            'bio' => $profile['bio'] ?? null,
            'education' => $this->decodeJson($profile['education'] ?? null, []),
            'achievements' => $this->decodeJson($profile['achievements'] ?? null, []),
            'experience_years' => isset($profile['experience_years']) ? (float) $profile['experience_years'] : 0.0,
            'skills' => $this->decodeJson($profile['skills'] ?? null, []),
            'preferred_job_types' => $this->decodeJson($profile['preferred_job_types'] ?? null, []),
            'portfolio_url' => $profile['portfolio_url'] ?? null,
            'linkedin_url' => $profile['linkedin_url'] ?? null,
            'github_url' => $profile['github_url'] ?? null,
            'created_at' => $profile['created_at'] ?? null,
            'updated_at' => $profile['updated_at'] ?? null,
        ];
    }

    /**
     * Update users.name and job_seeker_profiles inside a transaction.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function updateProfile(int $userId, array $data): array
    {
        try {
            $this->pdo->beginTransaction();

            $uStmt = $this->pdo->prepare('UPDATE users SET name = ? WHERE id = ?');
            $uStmt->bindValue(1, (string) $data['name'], PDO::PARAM_STR);
            $uStmt->bindValue(2, $userId, PDO::PARAM_INT);
            $uStmt->execute();

            $check = $this->pdo->prepare('SELECT id FROM job_seeker_profiles WHERE user_id = ? LIMIT 1');
            $check->bindValue(1, $userId, PDO::PARAM_INT);
            $check->execute();

            $skillsJson = json_encode($data['skills'] ?? [], JSON_UNESCAPED_UNICODE);
            $prefTypesJson = json_encode($data['preferred_job_types'] ?? [], JSON_UNESCAPED_UNICODE);
            $educationJson = json_encode($data['education'] ?? [], JSON_UNESCAPED_UNICODE);
            $achievementsJson = json_encode($data['achievements'] ?? [], JSON_UNESCAPED_UNICODE);

            if ($check->fetchColumn() === false) {
                $ins = $this->pdo->prepare(
                    'INSERT INTO job_seeker_profiles
                        (user_id, headline, phone, location, bio, education, achievements, experience_years,
                         skills, preferred_job_types, portfolio_url, linkedin_url, github_url)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                );
                $ins->execute([
                    $userId,
                    $data['headline'],
                    $data['phone'],
                    $data['location'],
                    $data['bio'],
                    $educationJson,
                    $achievementsJson,
                    $data['experience_years'],
                    $skillsJson,
                    $prefTypesJson,
                    $data['portfolio_url'],
                    $data['linkedin_url'],
                    $data['github_url'],
                ]);
            } else {
                $upd = $this->pdo->prepare(
                    'UPDATE job_seeker_profiles
                     SET headline = ?, phone = ?, location = ?, bio = ?, education = ?, achievements = ?,
                         experience_years = ?, skills = ?, preferred_job_types = ?,
                         portfolio_url = ?, linkedin_url = ?, github_url = ?
                     WHERE user_id = ?'
                );
                $upd->execute([
                    $data['headline'],
                    $data['phone'],
                    $data['location'],
                    $data['bio'],
                    $educationJson,
                    $achievementsJson,
                    $data['experience_years'],
                    $skillsJson,
                    $prefTypesJson,
                    $data['portfolio_url'],
                    $data['linkedin_url'],
                    $data['github_url'],
                    $userId,
                ]);
            }

            $this->pdo->commit();

            // Sync structured achievements snapshot to local `unstructured db/achievements/<User Name>/`
            $unstructured = new UnstructuredStorageService();
            $unstructured->syncAchievementsRecord($this->pdo, $userId, $data['achievements'] ?? []);
        } catch (PDOException $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            cb_log_error('student_profile', 'Failed updating student profile', ['error' => $e->getMessage()]);
            throw new RuntimeException('Unable to update student profile at this time.', 0, $e);
        }

        return $this->getProfile($userId) ?? [];
    }

    /**
     * Compute real MySQL dashboard stats, recent applications, and profile completion.
     *
     * @return array<string, mixed>
     */
    public function getDashboard(int $userId): array
    {
        $countsStmt = $this->pdo->prepare(
            "SELECT
                COUNT(CASE WHEN status <> 'withdrawn' THEN 1 END) AS total_applications,
                COUNT(CASE WHEN status = 'submitted' THEN 1 END) AS pending_applications,
                COUNT(CASE WHEN status = 'reviewed' THEN 1 END) AS reviewing_applications,
                COUNT(CASE WHEN status = 'shortlisted' THEN 1 END) AS shortlisted_applications,
                COUNT(CASE WHEN status = 'rejected' THEN 1 END) AS rejected_applications
             FROM applications
             WHERE student_id = ?"
        );
        $countsStmt->bindValue(1, $userId, PDO::PARAM_INT);
        $countsStmt->execute();
        $appCounts = $countsStmt->fetch(PDO::FETCH_ASSOC) ?: [];

        $savedStmt = $this->pdo->prepare('SELECT COUNT(*) FROM saved_jobs WHERE user_id = ?');
        $savedStmt->bindValue(1, $userId, PDO::PARAM_INT);
        $savedStmt->execute();
        $savedCount = (int) $savedStmt->fetchColumn();

        $resumeStmt = $this->pdo->prepare('SELECT COUNT(*) FROM resumes WHERE user_id = ?');
        $resumeStmt->bindValue(1, $userId, PDO::PARAM_INT);
        $resumeStmt->execute();
        $resumesCount = (int) $resumeStmt->fetchColumn();

        $recentStmt = $this->pdo->prepare(
            "SELECT
                a.id, a.job_id, a.status, a.match_score, a.match_details, a.created_at, a.reviewed_at,
                j.title AS job_title, j.company_name, j.location, j.job_type
             FROM applications a
             INNER JOIN jobs j ON j.id = a.job_id
             WHERE a.student_id = ?
             ORDER BY a.created_at DESC, a.id DESC
             LIMIT 5"
        );
        $recentStmt->bindValue(1, $userId, PDO::PARAM_INT);
        $recentStmt->execute();
        $recentApps = array_map(fn (array $row): array => [
            'id' => (int) $row['id'],
            'job_id' => (int) $row['job_id'],
            'job_title' => (string) $row['job_title'],
            'company_name' => (string) $row['company_name'],
            'location' => $row['location'] ?? 'Location not specified',
            'job_type' => $row['job_type'] ?? 'not-specified',
            'status' => (string) $row['status'],
            'match_score' => $row['match_score'] !== null ? (int) $row['match_score'] : null,
            'match_details' => $this->decodeJson($row['match_details'] ?? null, null),
            'created_at' => $row['created_at'],
            'reviewed_at' => $row['reviewed_at'],
        ], $recentStmt->fetchAll(PDO::FETCH_ASSOC));

        $profile = $this->getProfile($userId);
        $completion = $this->calculateProfileCompletion($profile, $resumesCount);

        return [
            'stats' => [
                'total_applications' => (int) ($appCounts['total_applications'] ?? 0),
                'pending_applications' => (int) ($appCounts['pending_applications'] ?? 0),
                'reviewing_applications' => (int) ($appCounts['reviewing_applications'] ?? 0),
                'shortlisted_applications' => (int) ($appCounts['shortlisted_applications'] ?? 0),
                'rejected_applications' => (int) ($appCounts['rejected_applications'] ?? 0),
                'saved_jobs' => $savedCount,
                'resumes_count' => $resumesCount,
                'profile_completion' => $completion['percentage'],
            ],
            'profile_completion' => $completion,
            'recent_applications' => $recentApps,
        ];
    }

    /**
     * List saved jobs owned strictly by $userId, indicating if a listing is no longer available.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getSavedJobs(int $userId): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT
                s.id AS saved_id, s.created_at AS saved_at,
                j.id, j.source, j.title, j.company_name, j.location,
                j.salary_min, j.salary_max, j.currency, j.job_type,
                j.apply_url, j.moderation_status, j.availability_status, j.expires_at,
                c.name AS category_name,
                CASE
                    WHEN j.moderation_status = 'approved'
                     AND j.availability_status IN ('open_confirmed', 'unverified')
                     AND (j.expires_at IS NULL OR j.expires_at > NOW())
                     AND (j.source IN ('jooble', 'adzuna') OR (j.source = 'employer' AND ep.id IS NOT NULL AND eu.is_active = 1))
                    THEN 1 ELSE 0
                END AS is_available
             FROM saved_jobs s
             INNER JOIN jobs j ON j.id = s.job_id
             LEFT JOIN employer_profiles ep ON ep.id = j.employer_id
             LEFT JOIN users eu ON eu.id = ep.user_id
             LEFT JOIN categories c ON c.id = j.category_id AND c.is_active = 1
             WHERE s.user_id = ?
             ORDER BY s.created_at DESC, s.id DESC"
        );
        $stmt->bindValue(1, $userId, PDO::PARAM_INT);
        $stmt->execute();

        return array_map(static function (array $row): array {
            $source = (string) $row['source'];
            $applyUrl = JobService::sanitizeExternalApplyUrl(
                $row['apply_url'] !== null ? (string) $row['apply_url'] : null,
                $source
            );

            return [
                'saved_id' => (int) $row['saved_id'],
                'saved_at' => $row['saved_at'],
                'id' => (int) $row['id'],
                'title' => (string) $row['title'],
                'company' => (string) $row['company_name'],
                'company_name' => (string) $row['company_name'],
                'location' => $row['location'] ?? 'Location not specified',
                'job_type' => $row['job_type'] ?? 'not-specified',
                'category' => $row['category_name'],
                'source' => $source,
                'apply_url' => $applyUrl,
                'external_url' => $applyUrl,
                'availability_status' => (string) $row['availability_status'],
                'is_available' => (bool) $row['is_available'],
            ];
        }, $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /**
     * Save a publicly visible, non-expired job to the student's wishlist.
     *
     * @return array{ok: bool, status: int, message: string}
     */
    public function saveJob(int $userId, int $jobId): array
    {
        $jobStmt = $this->pdo->prepare(
            "SELECT j.id
             FROM jobs j
             LEFT JOIN employer_profiles ep ON ep.id = j.employer_id
             LEFT JOIN users eu ON eu.id = ep.user_id
             WHERE j.id = ?
               AND j.moderation_status = 'approved'
               AND j.availability_status IN ('open_confirmed', 'unverified')
               AND (j.expires_at IS NULL OR j.expires_at > NOW())
               AND (
                   j.source IN ('jooble', 'adzuna')
                   OR (j.source = 'employer' AND ep.id IS NOT NULL AND eu.is_active = 1)
               )
             LIMIT 1"
        );
        $jobStmt->bindValue(1, $jobId, PDO::PARAM_INT);
        $jobStmt->execute();
        if ($jobStmt->fetchColumn() === false) {
            return [
                'ok' => false,
                'status' => 404,
                'message' => 'Job not found or no longer available to save.',
            ];
        }

        $dupStmt = $this->pdo->prepare('SELECT id FROM saved_jobs WHERE user_id = ? AND job_id = ? LIMIT 1');
        $dupStmt->bindValue(1, $userId, PDO::PARAM_INT);
        $dupStmt->bindValue(2, $jobId, PDO::PARAM_INT);
        $dupStmt->execute();
        if ($dupStmt->fetchColumn() !== false) {
            return [
                'ok' => false,
                'status' => 409,
                'message' => 'Job is already in your saved list.',
            ];
        }

        $ins = $this->pdo->prepare('INSERT INTO saved_jobs (user_id, job_id) VALUES (?, ?)');
        $ins->bindValue(1, $userId, PDO::PARAM_INT);
        $ins->bindValue(2, $jobId, PDO::PARAM_INT);
        $ins->execute();

        return [
            'ok' => true,
            'status' => 201,
            'message' => 'Job saved to wishlist successfully',
        ];
    }

    /**
     * Remove a saved job strictly owned by $userId.
     */
    public function unsaveJob(int $userId, int $jobId): bool
    {
        $del = $this->pdo->prepare('DELETE FROM saved_jobs WHERE user_id = ? AND job_id = ?');
        $del->bindValue(1, $userId, PDO::PARAM_INT);
        $del->bindValue(2, $jobId, PDO::PARAM_INT);
        $del->execute();

        return $del->rowCount() > 0;
    }

    /**
     * @return array{percentage: int, missing: array<int, string>}
     */
    private function calculateProfileCompletion(?array $profile, int $resumesCount): array
    {
        if ($profile === null) {
            return ['percentage' => 0, 'missing' => ['Profile']];
        }

        $checks = [
            'Full name' => !empty($profile['name']),
            'Headline' => !empty($profile['headline']),
            'Phone number' => !empty($profile['phone']),
            'Location' => !empty($profile['location']),
            'Professional summary' => !empty($profile['bio']),
            'Education' => !empty($profile['education']),
            'Skills' => !empty($profile['skills']),
            'Preferred job types' => !empty($profile['preferred_job_types']),
            'Resume uploaded' => $resumesCount > 0,
        ];

        $completed = 0;
        $missing = [];
        foreach ($checks as $label => $passed) {
            if ($passed) {
                $completed++;
            } else {
                $missing[] = $label;
            }
        }

        $percentage = (int) round(($completed / count($checks)) * 100);
        return ['percentage' => $percentage, 'missing' => $missing];
    }

    /**
     * Store a candidate achievement certificate/proof file into `unstructured db/achievements/<User Name>/`.
     *
     * @param array<string, mixed> $fileEntry
     * @return array{ok: bool, status: int, message: string, errors?: array<string, array<int, string>>, data?: array<string, mixed>}
     */
    public function uploadAchievementFile(
        int $userId,
        array $fileEntry,
        bool $requireUploadedFile = true,
        ?UnstructuredStorageService $unstructured = null
    ): array {
        $originalName = (string) ($fileEntry['name'] ?? '');
        $tmpPath = (string) ($fileEntry['tmp_name'] ?? '');
        $size = (int) ($fileEntry['size'] ?? 0);
        $uploadError = (int) ($fileEntry['error'] ?? UPLOAD_ERR_NO_FILE);

        if ($requireUploadedFile && ($uploadError === UPLOAD_ERR_OK) && !is_uploaded_file($tmpPath)) {
            return [
                'ok' => false,
                'status' => 422,
                'message' => 'Validation failed',
                'errors' => ['file' => ['Invalid file upload source.']],
            ];
        }

        $validation = \CareerBridge\Validators\StudentValidator::validateAchievementFile(
            $originalName,
            $tmpPath,
            $size,
            $uploadError
        );
        if (!$validation['valid']) {
            return [
                'ok' => false,
                'status' => 422,
                'message' => 'Validation failed',
                'errors' => $validation['errors'],
            ];
        }

        $storage = $unstructured ?? new UnstructuredStorageService();
        $dirInfo = $storage->ensurePersonAchievementsDir($this->pdo, $userId);

        $ext = (string) $validation['extension'];
        $safeBaseName = preg_replace('/[^A-Za-z0-9._-]+/', '_', (string) $validation['safe_original_name']) ?: ('achievement.' . $ext);
        $storedName = bin2hex(random_bytes(8)) . '_' . $safeBaseName;
        $destination = $dirInfo['absolute_dir'] . DIRECTORY_SEPARATOR . $storedName;

        $moved = $requireUploadedFile
            ? move_uploaded_file($tmpPath, $destination)
            : copy($tmpPath, $destination);

        if (!$moved) {
            throw new RuntimeException('Unable to store uploaded achievement file.');
        }

        @chmod($destination, 0640);

        return [
            'ok' => true,
            'status' => 201,
            'message' => 'Achievement file uploaded successfully',
            'data' => [
                'attachment_filename' => (string) $validation['safe_original_name'],
                'attachment_stored_name' => $storedName,
                'attachment_mime' => (string) $validation['mime_type'],
                'attachment_size' => $size,
                'storage_path' => $dirInfo['relative_dir'] . '/' . $storedName,
            ],
        ];
    }

    /**
     * Resolve an achievement file belonging strictly to $userId inside `unstructured db/achievements/<User Name>/`.
     *
     * @return array{original_filename: string, stored_name: string, mime_type: string, file_size: int, absolute_path: string}|null
     */
    public function getOwnedAchievementFile(
        int $userId,
        string $storedName,
        ?UnstructuredStorageService $unstructured = null
    ): ?array {
        $storage = $unstructured ?? new UnstructuredStorageService();
        $realFile = $storage->resolveAchievementFile($this->pdo, $userId, $storedName);
        if ($realFile === null) {
            return null;
        }

        $mime = function_exists('mime_content_type') ? (string) (@mime_content_type($realFile) ?: 'application/octet-stream') : 'application/octet-stream';
        return [
            'original_filename' => basename($realFile),
            'stored_name' => basename($realFile),
            'mime_type' => $mime,
            'file_size' => (int) filesize($realFile),
            'absolute_path' => $realFile,
        ];
    }

    private function decodeJson(mixed $raw, mixed $fallback): mixed
    {
        if (!is_string($raw) || trim($raw) === '') {
            return $fallback;
        }
        $decoded = json_decode($raw, true);
        return json_last_error() === JSON_ERROR_NONE ? $decoded : $fallback;
    }
}
