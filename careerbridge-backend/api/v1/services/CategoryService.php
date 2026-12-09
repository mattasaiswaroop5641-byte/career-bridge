<?php
/**
 * CareerBridge - Public Category Service
 * Retrieves active categories with real counts of publicly visible approved jobs.
 */

declare(strict_types=1);

namespace CareerBridge\Services;

use PDO;
use PDOException;
use RuntimeException;

final class CategoryService
{
    private PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? cb_db();
    }

    /**
     * Fetch active job categories ordered alphabetically with public job counts.
     *
     * @return array<int, array{id: int, name: string, slug: string, description: ?string, job_count: int}>
     */
    public function getActiveCategories(): array
    {
        try {
            $sql = "
                SELECT
                    c.id,
                    c.name,
                    c.slug,
                    c.description,
                    COUNT(DISTINCT visible_jobs.id) AS job_count
                FROM categories c
                LEFT JOIN (
                    SELECT j.id, j.category_id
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
                ) AS visible_jobs ON visible_jobs.category_id = c.id
                WHERE c.is_active = 1
                GROUP BY c.id, c.name, c.slug, c.description
                ORDER BY c.name ASC
            ";

            $stmt = $this->pdo->query($sql);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            return array_map(static fn (array $row): array => [
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
                'slug' => (string) $row['slug'],
                'description' => $row['description'] !== null ? (string) $row['description'] : null,
                'job_count' => (int) $row['job_count'],
            ], $rows);
        } catch (PDOException $e) {
            cb_log_error('categories', 'Failed retrieving active categories', [
                'code' => $e->getCode(),
                'error' => $e->getMessage(),
            ]);
            throw new RuntimeException('Unable to retrieve categories at this time.', 0, $e);
        }
    }
}
