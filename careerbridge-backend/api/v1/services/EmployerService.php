<?php
/**
 * CareerBridge - Employer Management Service
 * Handles employer profile, job creation (pending moderation), job editing, closing, and dashboard.
 * Always derives employer_id from authenticated user_id and enforces strict ownership.
 */

declare(strict_types=1);

namespace CareerBridge\Services;

use PDO;
use PDOException;
use RuntimeException;

final class EmployerService
{
    private PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? cb_db();
    }

    /**
     * Resolve authoritative employer_profiles record for an authenticated employer user.
     *
     * @return array<string, mixed>|null
     */
    public function getEmployerProfile(int $userId): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT ep.id, ep.user_id, ep.company_name, ep.company_slug, ep.industry,
                    ep.company_size, ep.website_url, ep.location, ep.description,
                    ep.logo_path, ep.is_verified, ep.created_at, ep.updated_at,
                    u.name AS contact_name, u.email
             FROM employer_profiles ep
             INNER JOIN users u ON u.id = ep.user_id
             WHERE ep.user_id = ? AND u.role = 'employer' AND u.is_active = 1
             LIMIT 1"
        );
        $stmt->bindValue(1, $userId, PDO::PARAM_INT);
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            return null;
        }

        return [
            'id' => (int) $row['id'],
            'user_id' => (int) $row['user_id'],
            'name' => (string) $row['contact_name'],
            'email' => (string) $row['email'],
            'company_name' => (string) $row['company_name'],
            'company_slug' => (string) $row['company_slug'],
            'industry' => $row['industry'],
            'company_size' => $row['company_size'],
            'website_url' => $row['website_url'],
            'location' => $row['location'],
            'description' => $row['description'],
            'is_verified' => (bool) $row['is_verified'],
            'created_at' => $row['created_at'],
            'updated_at' => $row['updated_at'],
        ];
    }

    /**
     * Update employer contact name and company profile atomically.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function updateEmployerProfile(int $userId, array $data): array
    {
        try {
            $this->pdo->beginTransaction();

            $uStmt = $this->pdo->prepare('UPDATE users SET name = ? WHERE id = ?');
            $uStmt->bindValue(1, (string) $data['name'], PDO::PARAM_STR);
            $uStmt->bindValue(2, $userId, PDO::PARAM_INT);
            $uStmt->execute();

            $epStmt = $this->pdo->prepare(
                'UPDATE employer_profiles
                 SET company_name = ?, industry = ?, company_size = ?, website_url = ?,
                     location = ?, description = ?
                 WHERE user_id = ?'
            );
            $epStmt->execute([
                $data['company_name'],
                $data['industry'],
                $data['company_size'],
                $data['website_url'],
                $data['location'],
                $data['description'],
                $userId,
            ]);

            $this->pdo->commit();
        } catch (PDOException $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            cb_log_error('employer_profile', 'Failed updating employer profile', ['error' => $e->getMessage()]);
            throw new RuntimeException('Unable to update company profile at this time.', 0, $e);
        }

        return $this->getEmployerProfile($userId) ?? [];
    }

    /**
     * Retrieve employer dashboard stats and recent jobs from MySQL.
     *
     * @return array<string, mixed>|null
     */
    public function getDashboard(int $userId): ?array
    {
        $profile = $this->getEmployerProfile($userId);
        if ($profile === null) {
            return null;
        }
        $employerId = (int) $profile['id'];

        $countsStmt = $this->pdo->prepare(
            "SELECT
                COUNT(*) AS total_jobs,
                COUNT(CASE WHEN moderation_status = 'pending' THEN 1 END) AS pending_jobs,
                COUNT(CASE WHEN moderation_status = 'approved' THEN 1 END) AS approved_jobs,
                COUNT(CASE WHEN moderation_status = 'rejected' THEN 1 END) AS rejected_jobs,
                COUNT(CASE WHEN availability_status = 'closed' THEN 1 END) AS closed_jobs
             FROM jobs
             WHERE employer_id = ? AND source = 'employer'"
        );
        $countsStmt->bindValue(1, $employerId, PDO::PARAM_INT);
        $countsStmt->execute();
        $jobCounts = $countsStmt->fetch(PDO::FETCH_ASSOC) ?: [];

        $appsStmt = $this->pdo->prepare(
            "SELECT COUNT(*)
             FROM applications a
             INNER JOIN jobs j ON j.id = a.job_id
             WHERE j.employer_id = ? AND j.source = 'employer' AND a.status <> 'withdrawn'"
        );
        $appsStmt->bindValue(1, $employerId, PDO::PARAM_INT);
        $appsStmt->execute();
        $totalApplicants = (int) $appsStmt->fetchColumn();

        $recentJobs = array_slice($this->listEmployerJobs($userId) ?? [], 0, 5);

        return [
            'profile' => $profile,
            'stats' => [
                'total_jobs' => (int) ($jobCounts['total_jobs'] ?? 0),
                'pending_jobs' => (int) ($jobCounts['pending_jobs'] ?? 0),
                'approved_jobs' => (int) ($jobCounts['approved_jobs'] ?? 0),
                'rejected_jobs' => (int) ($jobCounts['rejected_jobs'] ?? 0),
                'closed_jobs' => (int) ($jobCounts['closed_jobs'] ?? 0),
                'total_applicants' => $totalApplicants,
            ],
            'recent_jobs' => $recentJobs,
        ];
    }

    /**
     * Create a new employer job listing defaulting strictly to:
     * moderation_status = 'pending', availability_status = 'unverified'.
     *
     * @param array<string, mixed> $data
     * @return array{ok: bool, status: int, message: string, errors?: array<string, array<int, string>>, data?: array<string, mixed>}
     */
    public function createJob(int $userId, array $data): array
    {
        $profile = $this->getEmployerProfile($userId);
        if ($profile === null) {
            return ['ok' => false, 'status' => 404, 'message' => 'Employer profile not found'];
        }

        if (!$this->categoryIsActive((int) $data['category_id'])) {
            return [
                'ok' => false,
                'status' => 422,
                'message' => 'Validation failed',
                'errors' => ['category_id' => ['Selected category does not exist or is inactive.']],
            ];
        }

        $employerId = (int) $profile['id'];
        $companyName = $data['company_name'] ?? (string) $profile['company_name'];

        try {
            $stmt = $this->pdo->prepare(
                "INSERT INTO jobs (
                    employer_id, source, external_id, title, company_name, location, description,
                    salary_min, salary_max, currency, job_type, experience_level, category_id,
                    skills, requirements, benefits, apply_url,
                    moderation_status, availability_status
                 ) VALUES (
                    ?, 'employer', NULL, ?, ?, ?, ?,
                    ?, ?, ?, ?, ?, ?,
                    ?, ?, ?, NULL,
                    'pending', 'unverified'
                 )"
            );
            $stmt->execute([
                $employerId,
                $data['title'],
                $companyName,
                $data['location'],
                $data['description'],
                $data['salary_min'],
                $data['salary_max'],
                $data['currency'],
                $data['job_type'],
                $data['experience_level'],
                $data['category_id'],
                json_encode($data['skills'] ?? [], JSON_UNESCAPED_UNICODE),
                json_encode($data['requirements'] ?? [], JSON_UNESCAPED_UNICODE),
                json_encode($data['benefits'] ?? [], JSON_UNESCAPED_UNICODE),
            ]);

            $jobId = (int) $this->pdo->lastInsertId();
        } catch (PDOException $e) {
            cb_log_error('employer_create_job', 'Failed creating employer job', ['error' => $e->getMessage()]);
            throw new RuntimeException('Unable to create job listing at this time.', 0, $e);
        }

        $created = $this->getOwnedJobById($userId, $jobId);

        return [
            'ok' => true,
            'status' => 201,
            'message' => 'Job created and submitted for administrator moderation',
            'data' => $created ?? ['id' => $jobId],
        ];
    }

    /**
     * List all job listings belonging strictly to the authenticated employer.
     *
     * @return array<int, array<string, mixed>>|null
     */
    public function listEmployerJobs(int $userId, ?string $moderationFilter = null): ?array
    {
        $profile = $this->getEmployerProfile($userId);
        if ($profile === null) {
            return null;
        }
        $employerId = (int) $profile['id'];

        $sql = "
            SELECT
                j.id, j.employer_id, j.source, j.title, j.company_name, j.location,
                j.description, j.salary_min, j.salary_max, j.currency, j.job_type,
                j.experience_level, j.category_id, j.skills, j.requirements, j.benefits,
                j.moderation_status, j.availability_status, j.moderation_notes, j.moderated_at,
                j.created_at, j.updated_at,
                c.name AS category_name, c.slug AS category_slug,
                COUNT(CASE WHEN a.status <> 'withdrawn' THEN 1 END) AS applicant_count
            FROM jobs j
            LEFT JOIN categories c ON c.id = j.category_id
            LEFT JOIN applications a ON a.job_id = j.id
            WHERE j.employer_id = ? AND j.source = 'employer'
        ";

        $allowedMod = ['pending', 'approved', 'rejected'];
        $hasFilter = $moderationFilter !== null && in_array($moderationFilter, $allowedMod, true);
        if ($hasFilter) {
            $sql .= ' AND j.moderation_status = ?';
        }

        $sql .= ' GROUP BY j.id ORDER BY j.created_at DESC, j.id DESC';

        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(1, $employerId, PDO::PARAM_INT);
        if ($hasFilter) {
            $stmt->bindValue(2, $moderationFilter, PDO::PARAM_STR);
        }
        $stmt->execute();

        return array_map([$this, 'formatEmployerJobRow'], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /**
     * Fetch one job listing owned strictly by the authenticated employer.
     *
     * @return array<string, mixed>|null
     */
    public function getOwnedJobById(int $userId, int $jobId): ?array
    {
        $profile = $this->getEmployerProfile($userId);
        if ($profile === null) {
            return null;
        }
        $employerId = (int) $profile['id'];

        $stmt = $this->pdo->prepare(
            "SELECT
                j.id, j.employer_id, j.source, j.title, j.company_name, j.location,
                j.description, j.salary_min, j.salary_max, j.currency, j.job_type,
                j.experience_level, j.category_id, j.skills, j.requirements, j.benefits,
                j.moderation_status, j.availability_status, j.moderation_notes, j.moderated_at,
                j.created_at, j.updated_at,
                c.name AS category_name, c.slug AS category_slug,
                COUNT(CASE WHEN a.status <> 'withdrawn' THEN 1 END) AS applicant_count
             FROM jobs j
             LEFT JOIN categories c ON c.id = j.category_id
             LEFT JOIN applications a ON a.job_id = j.id
             WHERE j.id = ? AND j.employer_id = ? AND j.source = 'employer'
             GROUP BY j.id
             LIMIT 1"
        );
        $stmt->bindValue(1, $jobId, PDO::PARAM_INT);
        $stmt->bindValue(2, $employerId, PDO::PARAM_INT);
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? $this->formatEmployerJobRow($row) : null;
    }

    /**
     * Update an existing job listing owned by the authenticated employer.
     * Employers cannot approve their own jobs; if previously rejected, editing resets to 'pending' for re-review.
     *
     * @param array<string, mixed> $data
     * @return array{ok: bool, status: int, message: string, errors?: array<string, array<int, string>>, data?: array<string, mixed>}
     */
    public function updateOwnedJob(int $userId, int $jobId, array $data): array
    {
        $existing = $this->getOwnedJobById($userId, $jobId);
        if ($existing === null) {
            return ['ok' => false, 'status' => 404, 'message' => 'Job listing not found'];
        }

        if (!$this->categoryIsActive((int) $data['category_id'])) {
            return [
                'ok' => false,
                'status' => 422,
                'message' => 'Validation failed',
                'errors' => ['category_id' => ['Selected category does not exist or is inactive.']],
            ];
        }

        $profile = $this->getEmployerProfile($userId);
        $employerId = (int) ($profile['id'] ?? 0);
        $companyName = $data['company_name'] ?? (string) $existing['company_name'];

        // If an employer revises a rejected job, move it back to 'pending' for admin review
        $newModerationStatus = (string) $existing['moderation_status'] === 'rejected'
            ? 'pending'
            : (string) $existing['moderation_status'];

        $stmt = $this->pdo->prepare(
            "UPDATE jobs
             SET title = ?, company_name = ?, location = ?, description = ?,
                 salary_min = ?, salary_max = ?, currency = ?, job_type = ?,
                 experience_level = ?, category_id = ?, skills = ?, requirements = ?,
                 benefits = ?, moderation_status = ?
             WHERE id = ? AND employer_id = ? AND source = 'employer'"
        );
        $stmt->execute([
            $data['title'],
            $companyName,
            $data['location'],
            $data['description'],
            $data['salary_min'],
            $data['salary_max'],
            $data['currency'],
            $data['job_type'],
            $data['experience_level'],
            $data['category_id'],
            json_encode($data['skills'] ?? [], JSON_UNESCAPED_UNICODE),
            json_encode($data['requirements'] ?? [], JSON_UNESCAPED_UNICODE),
            json_encode($data['benefits'] ?? [], JSON_UNESCAPED_UNICODE),
            $newModerationStatus,
            $jobId,
            $employerId,
        ]);

        return [
            'ok' => true,
            'status' => 200,
            'message' => 'Job listing updated successfully',
            'data' => $this->getOwnedJobById($userId, $jobId) ?? [],
        ];
    }

    /**
     * Close an owned job listing (removes it from public visibility immediately).
     *
     * @return array{ok: bool, status: int, message: string, data?: array<string, mixed>}
     */
    public function closeOwnedJob(int $userId, int $jobId): array
    {
        $existing = $this->getOwnedJobById($userId, $jobId);
        if ($existing === null) {
            return ['ok' => false, 'status' => 404, 'message' => 'Job listing not found'];
        }

        $profile = $this->getEmployerProfile($userId);
        $employerId = (int) ($profile['id'] ?? 0);

        $stmt = $this->pdo->prepare(
            "UPDATE jobs SET availability_status = 'closed' WHERE id = ? AND employer_id = ? AND source = 'employer'"
        );
        $stmt->bindValue(1, $jobId, PDO::PARAM_INT);
        $stmt->bindValue(2, $employerId, PDO::PARAM_INT);
        $stmt->execute();

        return [
            'ok' => true,
            'status' => 200,
            'message' => 'Job listing closed successfully',
            'data' => $this->getOwnedJobById($userId, $jobId) ?? [],
        ];
    }

    /**
     * List applicants for an employer-owned job, sorted by resume match score descending.
     *
     * @return array<int, array<string, mixed>>|null Returns null if job is not owned/found.
     */
    public function listJobApplicants(int $userId, int $jobId): ?array
    {
        $job = $this->getOwnedJobById($userId, $jobId);
        if ($job === null) {
            return null;
        }

        $stmt = $this->pdo->prepare(
            "SELECT
                a.id, a.job_id, a.student_id, a.resume_id, a.cover_letter,
                a.match_score, a.match_details, a.status, a.employer_notes,
                a.reviewed_at, a.created_at, a.updated_at,
                u.name AS candidate_name, u.email AS candidate_email,
                jsp.headline, jsp.location AS candidate_location,
                jsp.experience_years, jsp.skills, jsp.achievements, jsp.education,
                jsp.portfolio_url, jsp.linkedin_url, jsp.github_url,
                r.original_filename AS resume_filename, r.file_size AS resume_size
             FROM applications a
             INNER JOIN users u ON u.id = a.student_id
             LEFT JOIN job_seeker_profiles jsp ON jsp.user_id = u.id
             LEFT JOIN resumes r ON r.id = a.resume_id
             WHERE a.job_id = ? AND a.status <> 'withdrawn'
             ORDER BY (a.match_score IS NULL) ASC, a.match_score DESC, a.created_at DESC, a.id DESC"
        );
        $stmt->bindValue(1, $jobId, PDO::PARAM_INT);
        $stmt->execute();

        return array_map(fn (array $row): array => [
            'id' => (int) $row['id'],
            'job_id' => (int) $row['job_id'],
            'student_id' => (int) $row['student_id'],
            'candidate_name' => (string) $row['candidate_name'],
            'candidate_email' => (string) $row['candidate_email'],
            'headline' => $row['headline'] !== null ? (string) $row['headline'] : null,
            'location' => $row['candidate_location'] !== null ? (string) $row['candidate_location'] : null,
            'experience_years' => isset($row['experience_years']) ? (float) $row['experience_years'] : 0.0,
            'skills' => $this->decodeJsonList($row['skills']),
            'achievements' => $this->decodeJsonArray($row['achievements']),
            'education' => $this->decodeJsonArray($row['education']),
            'portfolio_url' => $row['portfolio_url'] ?? null,
            'linkedin_url' => $row['linkedin_url'] ?? null,
            'github_url' => $row['github_url'] ?? null,
            'resume_id' => $row['resume_id'] !== null ? (int) $row['resume_id'] : null,
            'resume_filename' => $row['resume_filename'] !== null ? (string) $row['resume_filename'] : null,
            'resume_size' => $row['resume_size'] !== null ? (int) $row['resume_size'] : null,
            'cover_letter' => $row['cover_letter'] !== null ? (string) $row['cover_letter'] : null,
            'match_score' => $row['match_score'] !== null ? (int) $row['match_score'] : null,
            'match_details' => $this->decodeJsonObject($row['match_details']),
            'status' => (string) $row['status'],
            'employer_notes' => $row['employer_notes'] !== null ? (string) $row['employer_notes'] : null,
            'reviewed_at' => $row['reviewed_at'],
            'created_at' => $row['created_at'],
            'updated_at' => $row['updated_at'],
        ], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /**
     * Update status/notes for an applicant on an employer-owned job.
     *
     * @return array{ok: bool, status: int, message: string, errors?: array<string, array<int, string>>, data?: array<string, mixed>}
     */
    public function updateApplicationStatus(int $userId, int $applicationId, string $newStatus, ?string $employerNotes = null): array
    {
        $normalizedStatus = strtolower(trim($newStatus));
        if (!in_array($normalizedStatus, ['reviewed', 'shortlisted', 'rejected'], true)) {
            return [
                'ok' => false,
                'status' => 422,
                'message' => 'Validation failed',
                'errors' => ['status' => ['Status must be reviewed, shortlisted, or rejected.']],
            ];
        }

        $cleanNotes = $employerNotes !== null ? trim($employerNotes) : null;
        if ($cleanNotes !== null && mb_strlen($cleanNotes) > 2000) {
            return [
                'ok' => false,
                'status' => 422,
                'message' => 'Validation failed',
                'errors' => ['employer_notes' => ['Employer notes must not exceed 2000 characters.']],
            ];
        }
        if ($cleanNotes === '') {
            $cleanNotes = null;
        }

        $profile = $this->getEmployerProfile($userId);
        if ($profile === null) {
            return ['ok' => false, 'status' => 404, 'message' => 'Employer profile not found'];
        }
        $employerId = (int) $profile['id'];

        $checkStmt = $this->pdo->prepare(
            "SELECT a.id, a.job_id, a.student_id, a.status, j.title AS job_title, j.company_name
             FROM applications a
             INNER JOIN jobs j ON j.id = a.job_id
             WHERE a.id = ? AND j.employer_id = ? AND j.source = 'employer'
             LIMIT 1"
        );
        $checkStmt->bindValue(1, $applicationId, PDO::PARAM_INT);
        $checkStmt->bindValue(2, $employerId, PDO::PARAM_INT);
        $checkStmt->execute();
        $appRow = $checkStmt->fetch(PDO::FETCH_ASSOC);

        if (!$appRow) {
            return ['ok' => false, 'status' => 404, 'message' => 'Application not found'];
        }

        if ((string) $appRow['status'] === 'withdrawn') {
            return ['ok' => false, 'status' => 409, 'message' => 'Cannot update a withdrawn application.'];
        }

        $upd = $this->pdo->prepare(
            'UPDATE applications SET status = ?, employer_notes = ?, reviewed_at = NOW() WHERE id = ?'
        );
        $upd->bindValue(1, $normalizedStatus, PDO::PARAM_STR);
        if ($cleanNotes !== null) {
            $upd->bindValue(2, $cleanNotes, PDO::PARAM_STR);
        } else {
            $upd->bindValue(2, null, PDO::PARAM_NULL);
        }
        $upd->bindValue(3, $applicationId, PDO::PARAM_INT);
        $upd->execute();

        // Notify student about status update (without exposing private employer_notes)
        $notif = $this->pdo->prepare(
            "INSERT INTO notifications (user_id, type, title, message, metadata)
             VALUES (?, 'application_status_updated', ?, ?, ?)"
        );
        $notif->execute([
            (int) $appRow['student_id'],
            'Application update: ' . (string) $appRow['job_title'],
            'Your application at ' . (string) $appRow['company_name'] . ' is now marked as ' . $normalizedStatus . '.',
            json_encode([
                'application_id' => $applicationId,
                'job_id' => (int) $appRow['job_id'],
                'status' => $normalizedStatus,
            ]),
        ]);

        return [
            'ok' => true,
            'status' => 200,
            'message' => 'Applicant status updated to ' . $normalizedStatus,
            'data' => [
                'id' => $applicationId,
                'job_id' => (int) $appRow['job_id'],
                'status' => $normalizedStatus,
                'employer_notes' => $cleanNotes,
                'reviewed_at' => gmdate('Y-m-d H:i:s'),
            ],
        ];
    }

    /**
     * Fetch the attached resume file on disk for an application belonging to this employer's job.
     *
     * @return array{id: int, original_filename: string, mime_type: string, file_size: int, absolute_path: string}|null
     */
    public function getApplicantResumeFile(int $userId, int $applicationId, ?string $resumeDir = null): ?array
    {
        $profile = $this->getEmployerProfile($userId);
        if ($profile === null) {
            return null;
        }
        $employerId = (int) $profile['id'];

        $stmt = $this->pdo->prepare(
            "SELECT r.id, r.original_filename, r.stored_filename, r.storage_path, r.mime_type, r.file_size
             FROM applications a
             INNER JOIN jobs j ON j.id = a.job_id
             INNER JOIN resumes r ON r.id = a.resume_id
             WHERE a.id = ? AND j.employer_id = ? AND j.source = 'employer'
             LIMIT 1"
        );
        $stmt->bindValue(1, $applicationId, PDO::PARAM_INT);
        $stmt->bindValue(2, $employerId, PDO::PARAM_INT);
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            return null;
        }

        $legacyDir = rtrim($resumeDir ?? (CB_STORAGE_PATH . '/resumes'), '/\\');
        $unstructured = new UnstructuredStorageService();
        $realFile = $unstructured->resolveStoredFilePath(
            isset($row['storage_path']) ? (string) $row['storage_path'] : null,
            (string) $row['stored_filename'],
            $legacyDir
        );

        if ($realFile === null) {
            return null;
        }

        return [
            'id' => (int) $row['id'],
            'original_filename' => (string) $row['original_filename'],
            'mime_type' => (string) $row['mime_type'],
            'file_size' => (int) $row['file_size'],
            'absolute_path' => $realFile,
        ];
    }

    /**
     * Fetch an achievement certificate/proof file belonging to an applicant on this employer's job.
     *
     * @return array{original_filename: string, mime_type: string, file_size: int, absolute_path: string}|null
     */
    public function getApplicantAchievementFile(int $userId, int $applicationId, string $storedName): ?array
    {
        $profile = $this->getEmployerProfile($userId);
        if ($profile === null) {
            return null;
        }
        $employerId = (int) $profile['id'];

        $safeRequested = basename(str_replace(["\0", '\\', '/'], '', trim($storedName)));
        if ($safeRequested === '' || preg_match('/^[A-Za-z0-9._-]+$/', $safeRequested) !== 1) {
            return null;
        }

        $stmt = $this->pdo->prepare(
            "SELECT a.student_id, jsp.achievements
             FROM applications a
             INNER JOIN jobs j ON j.id = a.job_id
             LEFT JOIN job_seeker_profiles jsp ON jsp.user_id = a.student_id
             WHERE a.id = ? AND j.employer_id = ? AND j.source = 'employer'
             LIMIT 1"
        );
        $stmt->bindValue(1, $applicationId, PDO::PARAM_INT);
        $stmt->bindValue(2, $employerId, PDO::PARAM_INT);
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            return null;
        }

        $achievements = $this->decodeJsonArray($row['achievements'] ?? null);
        $matchedAch = null;
        foreach ($achievements as $ach) {
            if (($ach['attachment_stored_name'] ?? null) === $safeRequested) {
                $matchedAch = $ach;
                break;
            }
        }
        if ($matchedAch === null) {
            return null;
        }

        $unstructured = new UnstructuredStorageService();
        $realFile = $unstructured->resolveAchievementFile($this->pdo, (int) $row['student_id'], $safeRequested);
        if ($realFile === null) {
            return null;
        }

        $originalName = is_string($matchedAch['attachment_filename'] ?? null) && $matchedAch['attachment_filename'] !== ''
            ? $matchedAch['attachment_filename']
            : basename($realFile);
        $mime = is_string($matchedAch['attachment_mime'] ?? null) && $matchedAch['attachment_mime'] !== ''
            ? $matchedAch['attachment_mime']
            : (function_exists('mime_content_type') ? (string) (@mime_content_type($realFile) ?: 'application/octet-stream') : 'application/octet-stream');

        return [
            'original_filename' => $originalName,
            'mime_type' => $mime,
            'file_size' => (int) filesize($realFile),
            'absolute_path' => $realFile,
        ];
    }

    private function categoryIsActive(int $categoryId): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM categories WHERE id = ? AND is_active = 1 LIMIT 1');
        $stmt->bindValue(1, $categoryId, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchColumn() !== false;
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function formatEmployerJobRow(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'employer_id' => (int) $row['employer_id'],
            'source' => (string) $row['source'],
            'title' => (string) $row['title'],
            'company_name' => (string) $row['company_name'],
            'location' => (string) $row['location'],
            'description' => (string) $row['description'],
            'salary_min' => $row['salary_min'] !== null ? (float) $row['salary_min'] : null,
            'salary_max' => $row['salary_max'] !== null ? (float) $row['salary_max'] : null,
            'currency' => $row['currency'],
            'job_type' => (string) $row['job_type'],
            'experience_level' => $row['experience_level'],
            'category_id' => $row['category_id'] !== null ? (int) $row['category_id'] : null,
            'category' => $row['category_name'],
            'category_slug' => $row['category_slug'],
            'skills' => $this->decodeJsonList($row['skills']),
            'requirements' => $this->decodeJsonList($row['requirements']),
            'benefits' => $this->decodeJsonList($row['benefits']),
            'moderation_status' => (string) $row['moderation_status'],
            'availability_status' => (string) $row['availability_status'],
            'moderation_notes' => $row['moderation_notes'],
            'moderated_at' => $row['moderated_at'],
            'applicant_count' => (int) ($row['applicant_count'] ?? 0),
            'created_at' => $row['created_at'],
            'updated_at' => $row['updated_at'],
        ];
    }

    /**
     * @return array<int, string>
     */
    private function decodeJsonList(mixed $raw): array
    {
        if (!is_string($raw) || trim($raw) === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? array_values(array_filter($decoded, 'is_string')) : [];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function decodeJsonArray(mixed $raw): array
    {
        if (!is_string($raw) || trim($raw) === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? array_values(array_filter($decoded, 'is_array')) : [];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function decodeJsonObject(mixed $raw): ?array
    {
        if (!is_string($raw) || trim($raw) === '') {
            return null;
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : null;
    }
}
