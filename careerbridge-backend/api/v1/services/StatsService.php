<?php
/**
 * CareerBridge - Public Platform Statistics Service
 * Computes real-time aggregate counts directly from MySQL 8.
 * Excludes pending, rejected, closed, expired, withdrawn, and inactive records.
 */

declare(strict_types=1);

namespace CareerBridge\Services;

use PDO;
use PDOException;
use RuntimeException;

final class StatsService
{
    private PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? cb_db();
    }

    /**
     * Retrieve public aggregate statistics from MySQL.
     * Provides both canonical total_* keys and frontend-aligned keys (jobs, employers, job_seekers, categories).
     *
     * @return array{
     *   total_jobs: int,
     *   total_employers: int,
     *   total_job_seekers: int,
     *   total_applications: int,
     *   total_categories: int,
     *   jobs: int,
     *   employers: int,
     *   job_seekers: int,
     *   categories: int
     * }
     */
    public function getPublicStats(): array
    {
        try {
            // 1. Approved & publicly visible jobs (excluding pending, rejected, closed, expired, and inactive employers)
            $jobsSql = "
                SELECT COUNT(*)
                FROM jobs j
                LEFT JOIN employer_profiles ep ON ep.id = j.employer_id
                LEFT JOIN users eu ON eu.id = ep.user_id
                WHERE j.moderation_status = 'approved'
                  AND j.availability_status IN ('open_confirmed', 'unverified')
                  AND (j.expires_at IS NULL OR j.expires_at > NOW())
                  AND (
                      j.source IN ('jooble', 'adzuna')
                      OR (j.source = 'employer' AND ep.id IS NOT NULL AND eu.is_active = 1)
                  )
            ";
            $totalJobs = (int) $this->pdo->query($jobsSql)->fetchColumn();

            // 2. Active registered employers
            $employersSql = "
                SELECT COUNT(*)
                FROM users u
                INNER JOIN employer_profiles ep ON ep.user_id = u.id
                WHERE u.role = 'employer'
                  AND u.is_active = 1
            ";
            $totalEmployers = (int) $this->pdo->query($employersSql)->fetchColumn();

            // 3. Active registered job seekers (students)
            $seekersSql = "
                SELECT COUNT(*)
                FROM users u
                INNER JOIN job_seeker_profiles jsp ON jsp.user_id = u.id
                WHERE u.role = 'student'
                  AND u.is_active = 1
            ";
            $totalJobSeekers = (int) $this->pdo->query($seekersSql)->fetchColumn();

            // 4. Non-withdrawn applications on approved jobs from active students
            $applicationsSql = "
                SELECT COUNT(*)
                FROM applications a
                INNER JOIN jobs j ON j.id = a.job_id
                INNER JOIN users u ON u.id = a.student_id
                WHERE a.status <> 'withdrawn'
                  AND u.is_active = 1
                  AND j.moderation_status = 'approved'
            ";
            $totalApplications = (int) $this->pdo->query($applicationsSql)->fetchColumn();

            // 5. Active job categories
            $categoriesSql = "
                SELECT COUNT(*)
                FROM categories
                WHERE is_active = 1
            ";
            $totalCategories = (int) $this->pdo->query($categoriesSql)->fetchColumn();

            return [
                'total_jobs' => $totalJobs,
                'total_employers' => $totalEmployers,
                'total_job_seekers' => $totalJobSeekers,
                'total_applications' => $totalApplications,
                'total_categories' => $totalCategories,
                'jobs' => $totalJobs,
                'employers' => $totalEmployers,
                'job_seekers' => $totalJobSeekers,
                'categories' => $totalCategories,
            ];
        } catch (PDOException $e) {
            cb_log_error('stats', 'Failed querying public platform statistics', [
                'code' => $e->getCode(),
                'error' => $e->getMessage(),
            ]);
            throw new RuntimeException('Unable to retrieve platform statistics at this time.', 0, $e);
        }
    }
}
