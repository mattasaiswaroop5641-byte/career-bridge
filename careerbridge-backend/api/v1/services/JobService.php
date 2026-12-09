<?php
/**
 * CareerBridge - Public Job Discovery Service
 * Handles GET /jobs, GET /jobs/featured, and GET /jobs/{id} with strict visibility rules,
 * prepared statements, and safe external URL validation.
 */

declare(strict_types=1);

namespace CareerBridge\Services;

use PDO;
use PDOException;
use RuntimeException;

final class JobService
{
    private const PUBLIC_VISIBILITY_SQL = "
        j.moderation_status = 'approved'
        AND j.availability_status IN ('open_confirmed', 'unverified')
        AND (j.expires_at IS NULL OR j.expires_at > NOW())
        AND (
            j.source IN ('jooble', 'adzuna')
            OR (j.source = 'employer' AND ep.id IS NOT NULL AND eu.is_active = 1)
        )
    ";

    private const PROVIDER_HOMEPAGE_HOSTS = [
        'jooble.org',
        'in.jooble.org',
        'www.jooble.org',
        'adzuna.in',
        'www.adzuna.in',
        'adzuna.com',
        'www.adzuna.com',
    ];

    private PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? cb_db();
    }

    /**
     * Search and filter publicly visible jobs with pagination.
     *
     * @param array<string, mixed> $filters
     * @return array{items: array<int, array<string, mixed>>, total: int, page: int, per_page: int}
     */
    public function searchJobs(array $filters, bool $syncExternal = false): array
    {
        $source = (string) ($filters['source'] ?? '');
        $keyword = (string) ($filters['keyword'] ?? '');
        $location = (string) ($filters['location'] ?? '');
        $page = max(1, (int) ($filters['page'] ?? 1));

        if ($syncExternal && in_array($source, ['', 'jooble', 'adzuna'], true)) {
            $categoryFilter = (string) ($filters['category'] ?? '');
            $syncKeyword = $keyword !== ''
                ? $keyword
                : ($categoryFilter !== '' ? CategoryClassifier::toExternalSearchKeyword($categoryFilter) : '');
            $this->syncExternalSafely($syncKeyword, $location, $page, $categoryFilter);
        }

        $whereClauses = [self::PUBLIC_VISIBILITY_SQL];
        $params = [];

        if ($keyword !== '') {
            $pattern = '%' . $this->escapeLike($keyword) . '%';
            $whereClauses[] = "(j.title LIKE ? ESCAPE '\\\\' OR j.company_name LIKE ? ESCAPE '\\\\' OR j.location LIKE ? ESCAPE '\\\\' OR j.description LIKE ? ESCAPE '\\\\')";
            $params[] = $pattern;
            $params[] = $pattern;
            $params[] = $pattern;
            $params[] = $pattern;
        }

        if ($location !== '') {
            $whereClauses[] = "j.location LIKE ? ESCAPE '\\\\'";
            $params[] = '%' . $this->escapeLike($location) . '%';
        }

        $category = (string) ($filters['category'] ?? '');
        if ($category !== '') {
            if (ctype_digit($category)) {
                $whereClauses[] = 'c.id = ?';
                $params[] = (int) $category;
            } else {
                $whereClauses[] = '(c.slug = ? OR LOWER(c.name) = LOWER(?))';
                $params[] = $category;
                $params[] = $category;
            }
        }

        $jobType = (string) ($filters['job_type'] ?? '');
        if ($jobType !== '') {
            $whereClauses[] = 'j.job_type = ?';
            $params[] = $jobType;
        }

        if ($source !== '') {
            $whereClauses[] = 'j.source = ?';
            $params[] = $source;
        }

        $salaryMin = $filters['salary_min'] ?? null;
        if ($salaryMin !== null) {
            $whereClauses[] = '((j.salary_max IS NOT NULL AND j.salary_max >= ?) OR (j.salary_max IS NULL AND j.salary_min IS NOT NULL AND j.salary_min >= ?))';
            $params[] = (string) $salaryMin;
            $params[] = (string) $salaryMin;
        }

        $salaryMax = $filters['salary_max'] ?? null;
        if ($salaryMax !== null) {
            $whereClauses[] = '(j.salary_min IS NOT NULL AND j.salary_min <= ?)';
            $params[] = (string) $salaryMax;
        }

        $whereSql = implode(' AND ', $whereClauses);

        $orderSql = match ((string) ($filters['sort'] ?? 'newest')) {
            'oldest' => 'ORDER BY COALESCE(j.provider_posted_at, j.created_at) ASC, j.id ASC',
            'salary_desc' => 'ORDER BY (j.salary_max IS NULL AND j.salary_min IS NULL) ASC, COALESCE(j.salary_max, j.salary_min, 0) DESC, j.id DESC',
            'salary_asc' => 'ORDER BY (j.salary_min IS NULL AND j.salary_max IS NULL) ASC, COALESCE(j.salary_min, j.salary_max, 0) ASC, j.id DESC',
            default => 'ORDER BY COALESCE(j.provider_posted_at, j.created_at) DESC, j.id DESC',
        };

        $perPage = min(50, max(1, (int) ($filters['per_page'] ?? 10)));
        $offset = ($page - 1) * $perPage;

        $baseFrom = "
            FROM jobs j
            LEFT JOIN employer_profiles ep ON ep.id = j.employer_id
            LEFT JOIN users eu ON eu.id = ep.user_id
            LEFT JOIN categories c ON c.id = j.category_id AND c.is_active = 1
            WHERE {$whereSql}
        ";

        try {
            $countStmt = $this->pdo->prepare("SELECT COUNT(DISTINCT j.id) {$baseFrom}");
            $this->bindPositionalParams($countStmt, $params);
            $countStmt->execute();
            $total = (int) $countStmt->fetchColumn();

            $selectSql = "
                SELECT
                    j.id, j.source, j.external_id, j.title, j.company_name, j.location,
                    j.salary_min, j.salary_max, j.currency, j.job_type, j.experience_level,
                    j.skills, j.apply_url, j.is_featured, j.moderation_status, j.availability_status,
                    j.provider_posted_at, j.last_checked_at, j.created_at,
                    c.name AS category_name, c.slug AS category_slug
                {$baseFrom}
                {$orderSql}
                LIMIT ? OFFSET ?
            ";

            $listStmt = $this->pdo->prepare($selectSql);
            $listParams = array_merge($params, [$perPage, $offset]);
            $this->bindPositionalParams($listStmt, $listParams);
            $listStmt->execute();
            $rows = $listStmt->fetchAll(PDO::FETCH_ASSOC);

            return [
                'items' => array_map([$this, 'formatSummaryRow'], $rows),
                'total' => $total,
                'page' => $page,
                'per_page' => $perPage,
            ];
        } catch (PDOException $e) {
            cb_log_error('jobs_search', 'Failed searching public jobs', [
                'code' => $e->getCode(),
                'error' => $e->getMessage(),
            ]);
            throw new RuntimeException('Unable to retrieve jobs at this time.', 0, $e);
        }
    }

    /**
     * Fetch approved, publicly visible featured job listings (up to limit).
     *
     * @return array<int, array<string, mixed>>
     */
    public function getFeaturedJobs(int $limit = 6, bool $syncExternal = false): array
    {
        $safeLimit = min(12, max(1, $limit));

        if ($syncExternal) {
            $this->syncExternalSafely('', '', 1);
        }

        try {
            $sql = "
                SELECT
                    j.id, j.source, j.external_id, j.title, j.company_name, j.location,
                    j.salary_min, j.salary_max, j.currency, j.job_type, j.experience_level,
                    j.skills, j.apply_url, j.is_featured, j.moderation_status, j.availability_status,
                    j.provider_posted_at, j.last_checked_at, j.created_at,
                    c.name AS category_name, c.slug AS category_slug
                FROM jobs j
                LEFT JOIN employer_profiles ep ON ep.id = j.employer_id
                LEFT JOIN users eu ON eu.id = ep.user_id
                LEFT JOIN categories c ON c.id = j.category_id AND c.is_active = 1
                WHERE " . self::PUBLIC_VISIBILITY_SQL . "
                ORDER BY j.is_featured DESC, COALESCE(j.provider_posted_at, j.created_at) DESC, j.id DESC
                LIMIT ?
            ";

            $stmt = $this->pdo->prepare($sql);
            $stmt->bindValue(1, $safeLimit, PDO::PARAM_INT);
            $stmt->execute();

            return array_map([$this, 'formatSummaryRow'], $stmt->fetchAll(PDO::FETCH_ASSOC));
        } catch (PDOException $e) {
            cb_log_error('jobs_featured', 'Failed retrieving featured jobs', [
                'code' => $e->getCode(),
                'error' => $e->getMessage(),
            ]);
            throw new RuntimeException('Unable to retrieve featured jobs at this time.', 0, $e);
        }
    }

    /**
     * Fetch complete details for one publicly visible job by ID.
     * Returns null if missing, pending, rejected, closed, expired, or from an inactive employer.
     *
     * @return array<string, mixed>|null
     */
    public function getPublicJobById(int $jobId): ?array
    {
        try {
            $sql = "
                SELECT
                    j.id, j.source, j.external_id, j.title, j.company_name, j.location,
                    j.description, j.salary_min, j.salary_max, j.currency, j.job_type,
                    j.experience_level, j.skills, j.requirements, j.benefits,
                    j.apply_url, j.is_featured, j.moderation_status, j.availability_status,
                    j.provider_posted_at, j.fetched_at, j.last_checked_at, j.expires_at,
                    j.created_at, j.updated_at,
                    c.id AS category_id, c.name AS category_name, c.slug AS category_slug,
                    ep.company_slug AS employer_company_slug,
                    ep.industry AS employer_industry,
                    ep.company_size AS employer_company_size,
                    ep.website_url AS employer_website_url,
                    ep.location AS employer_location,
                    ep.is_verified AS employer_is_verified
                FROM jobs j
                LEFT JOIN employer_profiles ep ON ep.id = j.employer_id
                LEFT JOIN users eu ON eu.id = ep.user_id
                LEFT JOIN categories c ON c.id = j.category_id AND c.is_active = 1
                WHERE j.id = ?
                  AND " . self::PUBLIC_VISIBILITY_SQL . "
                LIMIT 1
            ";

            $stmt = $this->pdo->prepare($sql);
            $stmt->bindValue(1, $jobId, PDO::PARAM_INT);
            $stmt->execute();
            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$row) {
                return null;
            }

            $detail = $this->formatSummaryRow($row);
            $detail['description'] = $this->cleanText((string) $row['description']);
            $detail['requirements'] = $this->decodeJsonList($row['requirements']);
            $detail['benefits'] = $this->decodeJsonList($row['benefits']);
            $detail['category_id'] = $row['category_id'] !== null ? (int) $row['category_id'] : null;
            $detail['fetched_at'] = $row['fetched_at'];
            $detail['expires_at'] = $row['expires_at'];
            $detail['updated_at'] = $row['updated_at'];

            if ((string) $row['source'] === 'employer') {
                $detail['employer'] = [
                    'company_name' => $this->cleanText((string) $row['company_name']),
                    'company_slug' => $row['employer_company_slug'],
                    'industry' => $row['employer_industry'],
                    'company_size' => $row['employer_company_size'],
                    'website_url' => $this->sanitizeHttpUrl($row['employer_website_url']),
                    'location' => $row['employer_location'],
                    'is_verified' => (bool) $row['employer_is_verified'],
                ];
            } else {
                $detail['employer'] = null;
            }

            return $detail;
        } catch (PDOException $e) {
            cb_log_error('jobs_detail', 'Failed retrieving job details', [
                'job_id' => $jobId,
                'code' => $e->getCode(),
                'error' => $e->getMessage(),
            ]);
            throw new RuntimeException('Unable to retrieve job details at this time.', 0, $e);
        }
    }

    /**
     * Validate external application URLs strictly:
     * - Employer jobs always return null (applications stay inside CareerBridge).
     * - External jobs must have a valid http/https URL that is NOT a bare provider homepage.
     */
    public static function sanitizeExternalApplyUrl(?string $url, string $source): ?string
    {
        if (strtolower(trim($source)) === 'employer') {
            return null;
        }

        if ($url === null) {
            return null;
        }

        $trimmed = trim($url);
        if ($trimmed === '' || filter_var($trimmed, FILTER_VALIDATE_URL) === false) {
            return null;
        }

        $parts = parse_url($trimmed);
        if (!is_array($parts)) {
            return null;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));
        if (!in_array($scheme, ['http', 'https'], true) || $host === '') {
            return null;
        }

        if (in_array($host, self::PROVIDER_HOMEPAGE_HOSTS, true)) {
            $path = trim((string) ($parts['path'] ?? ''), '/');
            $query = (string) ($parts['query'] ?? '');
            if ($path === '' && $query === '') {
                return null;
            }
        }

        return $trimmed;
    }

    /**
     * Format a database row into the unified public job structure.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function formatSummaryRow(array $row): array
    {
        $source = (string) $row['source'];
        $applyUrl = self::sanitizeExternalApplyUrl(
            $row['apply_url'] !== null ? (string) $row['apply_url'] : null,
            $source
        );

        $salaryMin = $row['salary_min'] !== null ? (float) $row['salary_min'] : null;
        $salaryMax = $row['salary_max'] !== null ? (float) $row['salary_max'] : null;
        $currency = $row['currency'] !== null ? strtoupper((string) $row['currency']) : null;
        $companyName = $this->cleanText((string) $row['company_name']);

        return [
            'id' => (int) $row['id'],
            'source' => $source,
            'external_id' => $row['external_id'] !== null ? (string) $row['external_id'] : null,
            'title' => $this->cleanText((string) $row['title']),
            'company' => $companyName,
            'company_name' => $companyName,
            'location' => $row['location'] !== null ? $this->cleanText((string) $row['location']) : 'Location not specified',
            'salary' => $this->formatSalaryString($salaryMin, $salaryMax, $currency),
            'salary_min' => $salaryMin,
            'salary_max' => $salaryMax,
            'currency' => $currency,
            'job_type' => $row['job_type'] !== null ? (string) $row['job_type'] : 'not-specified',
            'experience_level' => $row['experience_level'] !== null ? (string) $row['experience_level'] : null,
            'category' => $row['category_name'] !== null ? (string) $row['category_name'] : null,
            'category_slug' => $row['category_slug'] !== null ? (string) $row['category_slug'] : null,
            'skills' => $this->decodeJsonList($row['skills']),
            'apply_url' => $applyUrl,
            'external_url' => $applyUrl,
            'is_featured' => (bool) $row['is_featured'],
            'moderation_status' => (string) $row['moderation_status'],
            'availability_status' => (string) $row['availability_status'],
            'provider_posted_at' => $row['provider_posted_at'],
            'last_checked_at' => $row['last_checked_at'],
            'created_at' => $row['created_at'],
        ];
    }

    private function formatSalaryString(?float $min, ?float $max, ?string $currency): ?string
    {
        if ($min === null && $max === null) {
            return null;
        }

        $prefix = $currency ? $currency . ' ' : '';
        if ($min !== null && $max !== null) {
            return $prefix . number_format($min, 0) . ' - ' . number_format($max, 0);
        }

        $single = $min ?? $max;
        return $single !== null ? $prefix . number_format($single, 0) : null;
    }

    private function sanitizeHttpUrl(?string $url): ?string
    {
        if ($url === null || trim($url) === '') {
            return null;
        }
        $trimmed = trim($url);
        if (filter_var($trimmed, FILTER_VALIDATE_URL) === false) {
            return null;
        }
        $scheme = strtolower((string) (parse_url($trimmed, PHP_URL_SCHEME) ?? ''));
        return in_array($scheme, ['http', 'https'], true) ? $trimmed : null;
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
        if (!is_array($decoded)) {
            return [];
        }
        $clean = [];
        foreach ($decoded as $item) {
            if (is_string($item) && trim($item) !== '') {
                $clean[] = $this->cleanText($item);
            }
        }
        return $clean;
    }

    private function cleanText(string $value): string
    {
        $stripped = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $value);
        return trim($stripped);
    }

    private function escapeLike(string $term): string
    {
        return addcslashes($term, '\\%_');
    }

    /**
     * @param array<int, mixed> $params
     */
    private function bindPositionalParams(\PDOStatement $stmt, array $params): void
    {
        foreach ($params as $index => $value) {
            $position = $index + 1;
            if (is_int($value)) {
                $stmt->bindValue($position, $value, PDO::PARAM_INT);
            } else {
                $stmt->bindValue($position, (string) $value, PDO::PARAM_STR);
            }
        }
    }

    private function syncExternalSafely(string $keyword, string $location, int $page, string $categoryFilter = ''): void
    {
        try {
            $hintCategoryId = null;
            if ($categoryFilter !== '') {
                $catStmt = $this->pdo->prepare(
                    'SELECT id FROM categories WHERE is_active = 1 AND (id = ? OR slug = ? OR LOWER(name) = LOWER(?)) LIMIT 1'
                );
                $catStmt->execute([ctype_digit($categoryFilter) ? (int) $categoryFilter : 0, $categoryFilter, $categoryFilter]);
                $foundId = $catStmt->fetchColumn();
                if ($foundId !== false) {
                    $hintCategoryId = (int) $foundId;
                }
            }

            $apiService = new JobApiService($this->pdo);
            $apiService->syncForQuery($keyword, $location, $page, false, $hintCategoryId);
        } catch (\Throwable $e) {
            cb_log_error('external_job_sync', 'External provider sync degraded safely', [
                'error' => $e->getMessage(),
            ]);
        }
    }
}
