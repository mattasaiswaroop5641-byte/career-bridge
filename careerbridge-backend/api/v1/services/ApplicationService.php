<?php
/**
 * CareerBridge - Job Application Service
 * Phase D: Internal applications for employer-posted vacancies, duplicate prevention,
 * resume ownership validation, and student application history.
 */

declare(strict_types=1);

namespace CareerBridge\Services;

use PDO;
use PDOException;
use RuntimeException;

final class ApplicationService
{
    private PDO $pdo;
    private string $resumeDir;
    private ResumeMatchService $matchService;

    public function __construct(?PDO $pdo = null, ?string $resumeDir = null, ?ResumeMatchService $matchService = null)
    {
        $this->pdo = $pdo ?? cb_db();
        $this->resumeDir = rtrim($resumeDir ?? (CB_STORAGE_PATH . '/resumes'), '/\\');
        $this->matchService = $matchService ?? new ResumeMatchService();
    }

    /**
     * Submit an internal application for an employer-posted, publicly visible job.
     *
     * @return array{ok: bool, status: int, message: string, errors?: array<string, array<int, string>>, data?: array<string, mixed>}
     */
    public function applyToJob(int $studentId, int $jobId, ?int $resumeId, ?string $coverLetter): array
    {
        try {
            $this->pdo->beginTransaction();

            // 1. Inspect job & enforce source + public visibility rules
            $jobStmt = $this->pdo->prepare(
                "SELECT j.id, j.source, j.title, j.company_name, j.description, j.skills,
                        j.requirements, j.experience_level, j.moderation_status,
                        j.availability_status, j.expires_at, ep.user_id AS employer_user_id,
                        eu.is_active AS employer_active
                 FROM jobs j
                 LEFT JOIN employer_profiles ep ON ep.id = j.employer_id
                 LEFT JOIN users eu ON eu.id = ep.user_id
                 WHERE j.id = ?
                 LIMIT 1
                 FOR UPDATE"
            );
            $jobStmt->bindValue(1, $jobId, PDO::PARAM_INT);
            $jobStmt->execute();
            $job = $jobStmt->fetch(PDO::FETCH_ASSOC);

            if (!$job) {
                $this->pdo->rollBack();
                return ['ok' => false, 'status' => 404, 'message' => 'Job not found'];
            }

            if ((string) $job['source'] !== 'employer') {
                $this->pdo->rollBack();
                return [
                    'ok' => false,
                    'status' => 422,
                    'message' => 'External job listings must be applied to through their original application URL.',
                ];
            }

            $isExpired = $job['expires_at'] !== null && strtotime((string) $job['expires_at']) !== false && strtotime((string) $job['expires_at']) <= time();
            if (
                (string) $job['moderation_status'] !== 'approved'
                || !in_array((string) $job['availability_status'], ['open_confirmed', 'unverified'], true)
                || $isExpired
                || (int) ($job['employer_active'] ?? 0) !== 1
            ) {
                $this->pdo->rollBack();
                return [
                    'ok' => false,
                    'status' => 409,
                    'message' => 'This job is not currently accepting applications.',
                ];
            }

            // 2. Prevent duplicate application
            $dupStmt = $this->pdo->prepare(
                'SELECT id FROM applications WHERE job_id = ? AND student_id = ? LIMIT 1'
            );
            $dupStmt->bindValue(1, $jobId, PDO::PARAM_INT);
            $dupStmt->bindValue(2, $studentId, PDO::PARAM_INT);
            $dupStmt->execute();
            if ($dupStmt->fetchColumn() !== false) {
                $this->pdo->rollBack();
                return [
                    'ok' => false,
                    'status' => 409,
                    'message' => 'You have already applied for this job.',
                ];
            }

            // 3. Validate owned resume selection (or fallback to primary uploaded resume)
            if ($resumeId !== null) {
                $resStmt = $this->pdo->prepare(
                    'SELECT id, stored_filename, storage_path, mime_type FROM resumes WHERE id = ? AND user_id = ? LIMIT 1'
                );
                $resStmt->bindValue(1, $resumeId, PDO::PARAM_INT);
                $resStmt->bindValue(2, $studentId, PDO::PARAM_INT);
                $resStmt->execute();
                $resumeRow = $resStmt->fetch(PDO::FETCH_ASSOC);
                if (!$resumeRow) {
                    $this->pdo->rollBack();
                    return [
                        'ok' => false,
                        'status' => 422,
                        'message' => 'Validation failed',
                        'errors' => ['resume_id' => ['Selected resume was not found for your account.']],
                    ];
                }
                $resolvedResumeId = (int) $resumeRow['id'];
            } else {
                $primaryStmt = $this->pdo->prepare(
                    'SELECT id, stored_filename, storage_path, mime_type FROM resumes WHERE user_id = ? ORDER BY is_primary DESC, created_at DESC, id DESC LIMIT 1'
                );
                $primaryStmt->bindValue(1, $studentId, PDO::PARAM_INT);
                $primaryStmt->execute();
                $resumeRow = $primaryStmt->fetch(PDO::FETCH_ASSOC);
                if (!$resumeRow) {
                    $this->pdo->rollBack();
                    return [
                        'ok' => false,
                        'status' => 422,
                        'message' => 'Please upload a resume before applying for this vacancy.',
                        'errors' => ['resume_id' => ['At least one uploaded resume is required to apply.']],
                    ];
                }
                $resolvedResumeId = (int) $resumeRow['id'];
            }

            // 3b. Load student profile (skills, achievements, experience) & compute resume-to-job match score
            $candidateProfile = $this->loadCandidateProfile($studentId);

            $resumeFilePath = $this->resolveResumePath($resumeRow);
            $matchResult = $this->matchService->calculateMatch(
                $job,
                $candidateProfile,
                $resumeFilePath,
                (string) ($resumeRow['mime_type'] ?? ''),
                $coverLetter
            );
            $matchScore = (int) $matchResult['match_score'];
            $matchDetailsJson = json_encode($matchResult['match_details'], JSON_UNESCAPED_UNICODE);

            // 4. Insert application record
            $ins = $this->pdo->prepare(
                "INSERT INTO applications (job_id, student_id, resume_id, cover_letter, match_score, match_details, status)
                 VALUES (?, ?, ?, ?, ?, ?, 'submitted')"
            );
            $ins->bindValue(1, $jobId, PDO::PARAM_INT);
            $ins->bindValue(2, $studentId, PDO::PARAM_INT);
            $ins->bindValue(3, $resolvedResumeId, PDO::PARAM_INT);
            if ($coverLetter !== null) {
                $ins->bindValue(4, $coverLetter, PDO::PARAM_STR);
            } else {
                $ins->bindValue(4, null, PDO::PARAM_NULL);
            }
            $ins->bindValue(5, $matchScore, PDO::PARAM_INT);
            $ins->bindValue(6, $matchDetailsJson !== false ? $matchDetailsJson : null, $matchDetailsJson !== false ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $ins->execute();
            $applicationId = (int) $this->pdo->lastInsertId();

            // 5. Record notification for student
            $notif = $this->pdo->prepare(
                "INSERT INTO notifications (user_id, type, title, message, metadata)
                 VALUES (?, 'application_submitted', ?, ?, ?)"
            );
            $notif->execute([
                $studentId,
                'Application submitted: ' . (string) $job['title'],
                'Your application to ' . (string) $job['company_name'] . ' has been submitted.',
                json_encode(['application_id' => $applicationId, 'job_id' => $jobId]),
            ]);

            $this->pdo->commit();
        } catch (PDOException $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            if ((string) $e->getCode() === '23000') {
                return [
                    'ok' => false,
                    'status' => 409,
                    'message' => 'You have already applied for this job.',
                ];
            }
            cb_log_error('application_submit', 'Failed submitting job application', ['error' => $e->getMessage()]);
            throw new RuntimeException('Unable to submit application at this time.', 0, $e);
        }

        $detail = $this->getStudentApplicationById($studentId, $applicationId);

        return [
            'ok' => true,
            'status' => 201,
            'message' => 'Application submitted successfully',
            'data' => $detail ?? ['id' => $applicationId],
        ];
    }

    /**
     * List applications belonging strictly to $studentId.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getStudentApplications(int $studentId, ?string $statusFilter = null): array
    {
        $sql = "
            SELECT
                a.id, a.job_id, a.resume_id, a.cover_letter, a.match_score, a.match_details, a.status,
                a.reviewed_at, a.created_at, a.updated_at,
                j.title AS job_title, j.company_name, j.location, j.job_type, j.source,
                r.original_filename AS resume_filename
            FROM applications a
            INNER JOIN jobs j ON j.id = a.job_id
            LEFT JOIN resumes r ON r.id = a.resume_id
            WHERE a.student_id = ?
        ";

        $allowedStatuses = ['submitted', 'reviewed', 'shortlisted', 'rejected', 'withdrawn'];
        $hasStatusFilter = $statusFilter !== null && in_array($statusFilter, $allowedStatuses, true);
        if ($hasStatusFilter) {
            $sql .= ' AND a.status = ?';
        }

        $sql .= ' ORDER BY a.created_at DESC, a.id DESC';

        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(1, $studentId, PDO::PARAM_INT);
        if ($hasStatusFilter) {
            $stmt->bindValue(2, $statusFilter, PDO::PARAM_STR);
        }
        $stmt->execute();

        return array_map([$this, 'formatApplicationRow'], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /**
     * Fetch one application strictly owned by $studentId (never exposes internal employer_notes).
     *
     * @return array<string, mixed>|null
     */
    public function getStudentApplicationById(int $studentId, int $applicationId): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT
                a.id, a.job_id, a.resume_id, a.cover_letter, a.match_score, a.match_details, a.status,
                a.reviewed_at, a.created_at, a.updated_at,
                j.title AS job_title, j.company_name, j.location, j.job_type, j.source,
                j.description AS job_description,
                r.original_filename AS resume_filename
             FROM applications a
             INNER JOIN jobs j ON j.id = a.job_id
             LEFT JOIN resumes r ON r.id = a.resume_id
             WHERE a.id = ? AND a.student_id = ?
             LIMIT 1"
        );
        $stmt->bindValue(1, $applicationId, PDO::PARAM_INT);
        $stmt->bindValue(2, $studentId, PDO::PARAM_INT);
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            return null;
        }

        $formatted = $this->formatApplicationRow($row);
        $formatted['job_description'] = $row['job_description'] !== null ? (string) $row['job_description'] : null;
        return $formatted;
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function formatApplicationRow(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'job_id' => (int) $row['job_id'],
            'job_title' => (string) $row['job_title'],
            'company_name' => (string) $row['company_name'],
            'location' => $row['location'] ?? 'Location not specified',
            'job_type' => $row['job_type'] ?? 'not-specified',
            'source' => (string) $row['source'],
            'resume_id' => $row['resume_id'] !== null ? (int) $row['resume_id'] : null,
            'resume_filename' => $row['resume_filename'] !== null ? (string) $row['resume_filename'] : null,
            'cover_letter' => $row['cover_letter'] !== null ? (string) $row['cover_letter'] : null,
            'match_score' => $row['match_score'] !== null ? (int) $row['match_score'] : null,
            'match_details' => $this->decodeJson($row['match_details'] ?? null, null),
            'status' => (string) $row['status'],
            'reviewed_at' => $row['reviewed_at'],
            'created_at' => $row['created_at'],
            'updated_at' => $row['updated_at'],
        ];
    }

    /**
     * Preview resume match score against a specific job (or sample top jobs when jobId is null).
     *
     * @return array{ok: bool, status: int, message: string, data?: array<string, mixed>}
     */
    public function previewResumeScore(int $studentId, int $resumeId, ?int $jobId = null): array
    {
        $resStmt = $this->pdo->prepare(
            'SELECT id, original_filename, stored_filename, storage_path, mime_type
             FROM resumes
             WHERE id = ? AND user_id = ?
             LIMIT 1'
        );
        $resStmt->bindValue(1, $resumeId, PDO::PARAM_INT);
        $resStmt->bindValue(2, $studentId, PDO::PARAM_INT);
        $resStmt->execute();
        $resumeRow = $resStmt->fetch(PDO::FETCH_ASSOC);

        if (!$resumeRow) {
            return ['ok' => false, 'status' => 404, 'message' => 'Resume not found'];
        }

        $resumePath = $this->resolveResumePath($resumeRow);
        $resumeMime = (string) ($resumeRow['mime_type'] ?? '');
        $extractedText = ($resumePath !== null)
            ? $this->matchService->extractText($resumePath, $resumeMime)
            : '';
        $wordCount = $extractedText !== '' ? count(preg_split('/\s+/', trim($extractedText)) ?: []) : 0;
        $candidateProfile = $this->loadCandidateProfile($studentId);

        if ($jobId !== null) {
            $jobStmt = $this->pdo->prepare(
                "SELECT id, title, company_name, description, skills, requirements, experience_level
                 FROM jobs
                 WHERE id = ?
                   AND moderation_status = 'approved'
                   AND availability_status IN ('open_confirmed', 'unverified')
                   AND (expires_at IS NULL OR expires_at > NOW())
                 LIMIT 1"
            );
            $jobStmt->bindValue(1, $jobId, PDO::PARAM_INT);
            $jobStmt->execute();
            $job = $jobStmt->fetch(PDO::FETCH_ASSOC);

            if (!$job) {
                return ['ok' => false, 'status' => 404, 'message' => 'Job not found'];
            }

            $match = $this->matchService->calculateMatch(
                $job,
                $candidateProfile,
                $resumePath,
                $resumeMime,
                null
            );

            return [
                'ok' => true,
                'status' => 200,
                'message' => 'Resume match score calculated',
                'data' => [
                    'resume_id' => $resumeId,
                    'resume_filename' => (string) $resumeRow['original_filename'],
                    'job_id' => (int) $job['id'],
                    'job_title' => (string) $job['title'],
                    'company_name' => (string) $job['company_name'],
                    'word_count' => $wordCount,
                    'resume_text_extracted' => mb_strlen(trim($extractedText)) >= 15,
                    'match_score' => $match['match_score'],
                    'match_details' => $match['match_details'],
                ],
            ];
        }

        // No specific job provided -> score against top 3 visible jobs (preferring employer vacancies first)
        $jobsStmt = $this->pdo->query(
            "SELECT id, title, company_name, description, skills, requirements, experience_level
             FROM jobs
             WHERE moderation_status = 'approved'
               AND availability_status IN ('open_confirmed', 'unverified')
               AND (expires_at IS NULL OR expires_at > NOW())
             ORDER BY (source = 'employer') DESC, is_featured DESC, id DESC
             LIMIT 3"
        );
        $topMatches = [];
        foreach ($jobsStmt->fetchAll(PDO::FETCH_ASSOC) as $job) {
            $m = $this->matchService->calculateMatch($job, $candidateProfile, $resumePath, $resumeMime, null);
            $topMatches[] = [
                'job_id' => (int) $job['id'],
                'job_title' => (string) $job['title'],
                'company_name' => (string) $job['company_name'],
                'match_score' => $m['match_score'],
                'match_details' => $m['match_details'],
            ];
        }

        return [
            'ok' => true,
            'status' => 200,
            'message' => 'Resume score preview generated',
            'data' => [
                'resume_id' => $resumeId,
                'resume_filename' => (string) $resumeRow['original_filename'],
                'word_count' => $wordCount,
                'resume_text_extracted' => mb_strlen(trim($extractedText)) >= 15,
                'skills_count' => count($candidateProfile['skills']),
                'achievements_count' => count($candidateProfile['achievements']),
                'top_job_matches' => $topMatches,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function loadCandidateProfile(int $studentId): array
    {
        $profStmt = $this->pdo->prepare(
            'SELECT headline, bio, education, achievements, experience_years, skills
             FROM job_seeker_profiles
             WHERE user_id = ?
             LIMIT 1'
        );
        $profStmt->bindValue(1, $studentId, PDO::PARAM_INT);
        $profStmt->execute();
        $profRow = $profStmt->fetch(PDO::FETCH_ASSOC) ?: [];

        $achievements = $this->decodeJson($profRow['achievements'] ?? null, []);
        $unstructured = new UnstructuredStorageService();
        if (is_array($achievements)) {
            foreach ($achievements as &$ach) {
                if (!is_array($ach) || empty($ach['attachment_stored_name'])) {
                    continue;
                }
                $achPath = $unstructured->resolveAchievementFile(
                    $this->pdo,
                    $studentId,
                    (string) $ach['attachment_stored_name']
                );
                if ($achPath !== null) {
                    $extractedAch = $this->matchService->extractText(
                        $achPath,
                        (string) ($ach['attachment_mime'] ?? '')
                    );
                    if ($extractedAch !== '') {
                        $ach['description'] = trim(((string) ($ach['description'] ?? '')) . ' ' . $extractedAch);
                    }
                }
            }
            unset($ach);
        } else {
            $achievements = [];
        }

        return [
            'headline' => $profRow['headline'] ?? null,
            'bio' => $profRow['bio'] ?? null,
            'education' => $this->decodeJson($profRow['education'] ?? null, []),
            'achievements' => $achievements,
            'experience_years' => isset($profRow['experience_years']) ? (float) $profRow['experience_years'] : 0.0,
            'skills' => $this->decodeJson($profRow['skills'] ?? null, []),
        ];
    }

    /**
     * @param array<string, mixed> $resumeRow
     */
    private function resolveResumePath(array $resumeRow): ?string
    {
        $unstructured = new UnstructuredStorageService();
        $resolved = $unstructured->resolveStoredFilePath(
            isset($resumeRow['storage_path']) ? (string) $resumeRow['storage_path'] : null,
            isset($resumeRow['stored_filename']) ? (string) $resumeRow['stored_filename'] : null,
            $this->resumeDir
        );
        if ($resolved !== null) {
            return $resolved;
        }

        $rel = ltrim((string) ($resumeRow['storage_path'] ?? ''), '/\\');
        if ($rel !== '') {
            $candidate = CB_BASE_PATH . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $rel);
            if (is_file($candidate)) {
                return $candidate;
            }
        }
        return null;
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
