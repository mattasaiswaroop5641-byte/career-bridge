<?php
/**
 * CareerBridge - Administrator Moderation & Dashboard Service
 * Handles pending/approved/rejected job review, moderation decisions,
 * and immutable admin_activity_logs auditing.
 */

declare(strict_types=1);

namespace CareerBridge\Services;

use PDO;
use PDOException;
use RuntimeException;

final class AdminService
{
    private PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? cb_db();
    }

    /**
     * Retrieve administrator dashboard metrics and recent audit log entries.
     *
     * @return array<string, mixed>
     */
    public function getDashboard(): array
    {
        $jobStatsStmt = $this->pdo->query(
            "SELECT
                COUNT(*) AS total_jobs,
                COUNT(CASE WHEN moderation_status = 'pending' THEN 1 END) AS pending_jobs,
                COUNT(CASE WHEN moderation_status = 'approved' THEN 1 END) AS approved_jobs,
                COUNT(CASE WHEN moderation_status = 'rejected' THEN 1 END) AS rejected_jobs
             FROM jobs"
        );
        $jobStats = $jobStatsStmt->fetch(PDO::FETCH_ASSOC) ?: [];

        $userStatsStmt = $this->pdo->query(
            "SELECT
                COUNT(*) AS total_users,
                COUNT(CASE WHEN role = 'student' AND is_active = 1 THEN 1 END) AS active_students,
                COUNT(CASE WHEN role = 'employer' AND is_active = 1 THEN 1 END) AS active_employers,
                COUNT(CASE WHEN role = 'admin' AND is_active = 1 THEN 1 END) AS active_admins
             FROM users"
        );
        $userStats = $userStatsStmt->fetch(PDO::FETCH_ASSOC) ?: [];

        $appsTotal = (int) $this->pdo->query("SELECT COUNT(*) FROM applications WHERE status <> 'withdrawn'")->fetchColumn();
        $catsTotal = (int) $this->pdo->query('SELECT COUNT(*) FROM categories WHERE is_active = 1')->fetchColumn();

        $logsStmt = $this->pdo->query(
            "SELECT l.id, l.admin_id, u.name AS admin_name, l.action, l.target_type, l.target_id,
                    l.details, l.ip_address, l.created_at
             FROM admin_activity_logs l
             INNER JOIN users u ON u.id = l.admin_id
             ORDER BY l.created_at DESC, l.id DESC
             LIMIT 10"
        );
        $recentLogs = array_map(static function (array $row): array {
            $decoded = is_string($row['details']) ? json_decode($row['details'], true) : null;
            return [
                'id' => (int) $row['id'],
                'admin_id' => (int) $row['admin_id'],
                'admin_name' => (string) $row['admin_name'],
                'action' => (string) $row['action'],
                'target_type' => (string) $row['target_type'],
                'target_id' => $row['target_id'] !== null ? (int) $row['target_id'] : null,
                'details' => is_array($decoded) ? $decoded : null,
                'ip_address' => $row['ip_address'],
                'created_at' => $row['created_at'],
            ];
        }, $logsStmt->fetchAll(PDO::FETCH_ASSOC));

        return [
            'stats' => [
                'total_jobs' => (int) ($jobStats['total_jobs'] ?? 0),
                'pending_jobs' => (int) ($jobStats['pending_jobs'] ?? 0),
                'approved_jobs' => (int) ($jobStats['approved_jobs'] ?? 0),
                'rejected_jobs' => (int) ($jobStats['rejected_jobs'] ?? 0),
                'total_users' => (int) ($userStats['total_users'] ?? 0),
                'active_students' => (int) ($userStats['active_students'] ?? 0),
                'active_employers' => (int) ($userStats['active_employers'] ?? 0),
                'active_admins' => (int) ($userStats['active_admins'] ?? 0),
                'total_applications' => $appsTotal,
                'active_categories' => $catsTotal,
            ],
            'recent_activity' => $recentLogs,
        ];
    }

    /**
     * List jobs for administrator review, filterable by moderation_status, source, and keyword.
     *
     * @return array{items: array<int, array<string, mixed>>, total: int, page: int, per_page: int}
     */
    public function listJobs(?string $moderationStatus, ?string $source, string $keyword, int $page, int $perPage): array
    {
        $where = ['1 = 1'];
        $params = [];

        if ($moderationStatus !== null && in_array($moderationStatus, ['pending', 'approved', 'rejected'], true)) {
            $where[] = 'j.moderation_status = ?';
            $params[] = $moderationStatus;
        }

        if ($source !== null && in_array($source, ['employer', 'jooble', 'adzuna'], true)) {
            $where[] = 'j.source = ?';
            $params[] = $source;
        }

        if ($keyword !== '') {
            $esc = addcslashes($keyword, '\\%_');
            $pattern = '%' . $esc . '%';
            $where[] = "(j.title LIKE ? ESCAPE '\\\\' OR j.company_name LIKE ? ESCAPE '\\\\' OR j.location LIKE ? ESCAPE '\\\\')";
            $params[] = $pattern;
            $params[] = $pattern;
            $params[] = $pattern;
        }

        $whereSql = implode(' AND ', $where);
        $safePage = max(1, $page);
        $safePerPage = min(50, max(1, $perPage));
        $offset = ($safePage - 1) * $safePerPage;

        $baseFrom = "
            FROM jobs j
            LEFT JOIN employer_profiles ep ON ep.id = j.employer_id
            LEFT JOIN users eu ON eu.id = ep.user_id
            LEFT JOIN users mod_u ON mod_u.id = j.moderated_by
            LEFT JOIN categories c ON c.id = j.category_id
            WHERE {$whereSql}
        ";

        $countStmt = $this->pdo->prepare("SELECT COUNT(*) {$baseFrom}");
        $this->bindPositional($countStmt, $params);
        $countStmt->execute();
        $total = (int) $countStmt->fetchColumn();

        $listSql = "
            SELECT
                j.id, j.employer_id, j.source, j.title, j.company_name, j.location,
                j.description, j.salary_min, j.salary_max, j.currency, j.job_type,
                j.experience_level, j.category_id, j.skills, j.requirements, j.benefits,
                j.moderation_status, j.availability_status, j.moderated_by, j.moderated_at,
                j.moderation_notes, j.created_at, j.updated_at,
                c.name AS category_name,
                eu.email AS employer_email,
                mod_u.name AS moderator_name
            {$baseFrom}
            ORDER BY
                CASE j.moderation_status WHEN 'pending' THEN 0 WHEN 'rejected' THEN 1 ELSE 2 END ASC,
                j.created_at DESC,
                j.id DESC
            LIMIT ? OFFSET ?
        ";

        $listStmt = $this->pdo->prepare($listSql);
        $this->bindPositional($listStmt, array_merge($params, [$safePerPage, $offset]));
        $listStmt->execute();

        $items = array_map([$this, 'formatAdminJobRow'], $listStmt->fetchAll(PDO::FETCH_ASSOC));

        return [
            'items' => $items,
            'total' => $total,
            'page' => $safePage,
            'per_page' => $safePerPage,
        ];
    }

    /**
     * View full details for any job listing (pending, approved, or rejected).
     *
     * @return array<string, mixed>|null
     */
    public function getJobById(int $jobId): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT
                j.id, j.employer_id, j.source, j.title, j.company_name, j.location,
                j.description, j.salary_min, j.salary_max, j.currency, j.job_type,
                j.experience_level, j.category_id, j.skills, j.requirements, j.benefits,
                j.moderation_status, j.availability_status, j.moderated_by, j.moderated_at,
                j.moderation_notes, j.created_at, j.updated_at,
                c.name AS category_name,
                eu.email AS employer_email,
                mod_u.name AS moderator_name
             FROM jobs j
             LEFT JOIN employer_profiles ep ON ep.id = j.employer_id
             LEFT JOIN users eu ON eu.id = ep.user_id
             LEFT JOIN users mod_u ON mod_u.id = j.moderated_by
             LEFT JOIN categories c ON c.id = j.category_id
             WHERE j.id = ?
             LIMIT 1"
        );
        $stmt->bindValue(1, $jobId, PDO::PARAM_INT);
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? $this->formatAdminJobRow($row) : null;
    }

    /**
     * Approve or reject a job listing inside a PDO transaction and write admin_activity_logs.
     * When approving, availability_status remains 'unverified' unless already 'open_confirmed'
     * so we never falsely claim external/employer availability has been independently verified.
     *
     * @return array{ok: bool, status: int, message: string, data?: array<string, mixed>}
     */
    public function moderateJob(
        int $adminId,
        int $jobId,
        string $action,
        ?string $moderationNotes,
        string $ipAddress,
        ?string $userAgent = null
    ): array {
        $newModerationStatus = $action === 'approve' ? 'approved' : 'rejected';
        $auditAction = $action === 'approve' ? 'job_approved' : 'job_rejected';

        try {
            $this->pdo->beginTransaction();

            $stmt = $this->pdo->prepare(
                "SELECT j.id, j.title, j.company_name, j.moderation_status, j.availability_status,
                        ep.user_id AS employer_user_id
                 FROM jobs j
                 LEFT JOIN employer_profiles ep ON ep.id = j.employer_id
                 WHERE j.id = ?
                 LIMIT 1
                 FOR UPDATE"
            );
            $stmt->bindValue(1, $jobId, PDO::PARAM_INT);
            $stmt->execute();
            $job = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$job) {
                $this->pdo->rollBack();
                return ['ok' => false, 'status' => 404, 'message' => 'Job listing not found'];
            }

            // Keep availability_status honest without fabricating verification
            $currentAvailability = (string) $job['availability_status'];
            $nextAvailability = in_array($currentAvailability, ['open_confirmed', 'unverified'], true)
                ? $currentAvailability
                : 'unverified';

            $upd = $this->pdo->prepare(
                'UPDATE jobs
                 SET moderation_status = ?, availability_status = ?, moderated_by = ?,
                     moderated_at = NOW(), moderation_notes = ?
                 WHERE id = ?'
            );
            $upd->execute([
                $newModerationStatus,
                $nextAvailability,
                $adminId,
                $moderationNotes,
                $jobId,
            ]);

            // Record immutable audit entry in admin_activity_logs
            $logStmt = $this->pdo->prepare(
                'INSERT INTO admin_activity_logs
                    (admin_id, action, target_type, target_id, details, ip_address, user_agent)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            );
            $logStmt->execute([
                $adminId,
                $auditAction,
                'job',
                $jobId,
                json_encode([
                    'title' => (string) $job['title'],
                    'company_name' => (string) $job['company_name'],
                    'previous_status' => (string) $job['moderation_status'],
                    'new_status' => $newModerationStatus,
                    'moderation_notes' => $moderationNotes,
                ], JSON_UNESCAPED_UNICODE),
                $ipAddress,
                $userAgent !== null ? mb_substr($userAgent, 0, 255) : null,
            ]);

            // Notify employer if this is an employer-posted listing
            if ($job['employer_user_id'] !== null) {
                $notifTitle = $action === 'approve'
                    ? 'Job listing approved: ' . (string) $job['title']
                    : 'Job listing rejected: ' . (string) $job['title'];
                $notifMsg = $action === 'approve'
                    ? 'Your job posting is now approved and publicly visible on CareerBridge.'
                    : 'Your job posting was rejected. Reason: ' . ($moderationNotes ?? 'See moderation notes.');

                $notifStmt = $this->pdo->prepare(
                    'INSERT INTO notifications (user_id, type, title, message, metadata)
                     VALUES (?, ?, ?, ?, ?)'
                );
                $notifStmt->execute([
                    (int) $job['employer_user_id'],
                    $auditAction,
                    mb_substr($notifTitle, 0, 200),
                    $notifMsg,
                    json_encode(['job_id' => $jobId, 'moderation_status' => $newModerationStatus]),
                ]);
            }

            $this->pdo->commit();
        } catch (PDOException $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            cb_log_error('admin_moderate_job', 'Failed moderating job listing', ['error' => $e->getMessage()]);
            throw new RuntimeException('Unable to update job moderation status at this time.', 0, $e);
        }

        return [
            'ok' => true,
            'status' => 200,
            'message' => $action === 'approve'
                ? 'Job listing approved and published'
                : 'Job listing rejected',
            'data' => $this->getJobById($jobId) ?? ['id' => $jobId],
        ];
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function formatAdminJobRow(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'employer_id' => $row['employer_id'] !== null ? (int) $row['employer_id'] : null,
            'employer_email' => $row['employer_email'],
            'source' => (string) $row['source'],
            'title' => (string) $row['title'],
            'company_name' => (string) $row['company_name'],
            'location' => (string) ($row['location'] ?? ''),
            'description' => (string) $row['description'],
            'salary_min' => $row['salary_min'] !== null ? (float) $row['salary_min'] : null,
            'salary_max' => $row['salary_max'] !== null ? (float) $row['salary_max'] : null,
            'currency' => $row['currency'],
            'job_type' => $row['job_type'],
            'experience_level' => $row['experience_level'],
            'category_id' => $row['category_id'] !== null ? (int) $row['category_id'] : null,
            'category' => $row['category_name'],
            'skills' => $this->decodeJsonList($row['skills']),
            'requirements' => $this->decodeJsonList($row['requirements']),
            'benefits' => $this->decodeJsonList($row['benefits']),
            'moderation_status' => (string) $row['moderation_status'],
            'availability_status' => (string) $row['availability_status'],
            'moderated_by' => $row['moderated_by'] !== null ? (int) $row['moderated_by'] : null,
            'moderator_name' => $row['moderator_name'],
            'moderated_at' => $row['moderated_at'],
            'moderation_notes' => $row['moderation_notes'],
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
     * @param array<int, mixed> $params
     */
    private function bindPositional(\PDOStatement $stmt, array $params): void
    {
        foreach ($params as $index => $value) {
            $pos = $index + 1;
            $stmt->bindValue($pos, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
    }
}
