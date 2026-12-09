<?php
/**
 * CareerBridge - Public Job Query Validator
 * Validates and normalizes search, filter, sort, and pagination parameters.
 */

declare(strict_types=1);

namespace CareerBridge\Validators;

final class JobQueryValidator
{
    public const ALLOWED_JOB_TYPES = ['full-time', 'part-time', 'internship', 'contract', 'remote', 'freelance'];
    public const ALLOWED_SOURCES = ['employer', 'jooble', 'adzuna'];
    public const ALLOWED_SORTS = ['newest', 'oldest', 'salary_desc', 'salary_asc'];

    /**
     * Validate and normalize GET /jobs query parameters.
     *
     * @param array<string, mixed> $query
     * @return array{valid: bool, errors: array<string, array<int, string>>, filters: array<string, mixed>}
     */
    public static function validateSearch(array $query): array
    {
        $errors = [];

        $rawKeyword = $query['keyword'] ?? $query['q'] ?? '';
        $keyword = is_string($rawKeyword) ? trim($rawKeyword) : '';
        if (mb_strlen($keyword) > 120) {
            $errors['keyword'][] = 'Keyword must not exceed 120 characters.';
        }

        $location = is_string($query['location'] ?? null) ? trim($query['location']) : '';
        if (mb_strlen($location) > 100) {
            $errors['location'][] = 'Location must not exceed 100 characters.';
        }

        $category = is_string($query['category'] ?? null) ? trim($query['category']) : '';
        if (mb_strlen($category) > 140) {
            $errors['category'][] = 'Category filter must not exceed 140 characters.';
        }

        $jobTypeRaw = is_string($query['job_type'] ?? null) ? strtolower(trim($query['job_type'])) : '';
        if ($jobTypeRaw !== '' && !in_array($jobTypeRaw, self::ALLOWED_JOB_TYPES, true)) {
            $errors['job_type'][] = 'Invalid job_type filter value.';
        }

        $sourceRaw = is_string($query['source'] ?? null) ? strtolower(trim($query['source'])) : '';
        if ($sourceRaw !== '' && !in_array($sourceRaw, self::ALLOWED_SOURCES, true)) {
            $errors['source'][] = 'Invalid source filter value.';
        }

        $salaryMin = null;
        if (isset($query['salary_min']) && trim((string) $query['salary_min']) !== '') {
            $rawMin = trim((string) $query['salary_min']);
            if (!is_numeric($rawMin) || (float) $rawMin < 0) {
                $errors['salary_min'][] = 'salary_min must be a non-negative number.';
            } else {
                $salaryMin = (float) $rawMin;
            }
        }

        $salaryMax = null;
        if (isset($query['salary_max']) && trim((string) $query['salary_max']) !== '') {
            $rawMax = trim((string) $query['salary_max']);
            if (!is_numeric($rawMax) || (float) $rawMax < 0) {
                $errors['salary_max'][] = 'salary_max must be a non-negative number.';
            } else {
                $salaryMax = (float) $rawMax;
            }
        }

        if ($salaryMin !== null && $salaryMax !== null && $salaryMax < $salaryMin) {
            $errors['salary_max'][] = 'salary_max must be greater than or equal to salary_min.';
        }

        $sort = is_string($query['sort'] ?? null) ? strtolower(trim($query['sort'])) : 'newest';
        if ($sort === '') {
            $sort = 'newest';
        }
        if (!in_array($sort, self::ALLOWED_SORTS, true)) {
            $errors['sort'][] = 'Invalid sort option.';
        }

        $page = 1;
        if (isset($query['page']) && trim((string) $query['page']) !== '') {
            $rawPage = trim((string) $query['page']);
            if (!ctype_digit($rawPage) || (int) $rawPage < 1) {
                $errors['page'][] = 'page must be a positive integer.';
            } else {
                $page = (int) $rawPage;
            }
        }

        $perPage = 10;
        if (isset($query['per_page']) && trim((string) $query['per_page']) !== '') {
            $rawPerPage = trim((string) $query['per_page']);
            if (!ctype_digit($rawPerPage) || (int) $rawPerPage < 1) {
                $errors['per_page'][] = 'per_page must be a positive integer.';
            } else {
                $perPage = min(50, max(1, (int) $rawPerPage));
            }
        }

        return [
            'valid' => $errors === [],
            'errors' => $errors,
            'filters' => [
                'keyword' => $keyword,
                'location' => $location,
                'category' => $category,
                'job_type' => $jobTypeRaw,
                'source' => $sourceRaw,
                'salary_min' => $salaryMin,
                'salary_max' => $salaryMax,
                'sort' => $sort,
                'page' => $page,
                'per_page' => $perPage,
            ],
        ];
    }

    /**
     * Validate a numeric job ID route parameter.
     */
    public static function parsePositiveId(string $rawId): ?int
    {
        $trimmed = trim($rawId);
        if ($trimmed === '' || !ctype_digit($trimmed)) {
            return null;
        }
        $id = (int) $trimmed;
        return $id > 0 ? $id : null;
    }
}
