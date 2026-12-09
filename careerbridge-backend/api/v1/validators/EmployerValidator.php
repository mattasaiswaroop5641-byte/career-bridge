<?php
/**
 * CareerBridge - Employer Input Validator
 * Validates company profile updates and employer job create/edit payloads.
 * Never permits employer_id or moderation_status from frontend input.
 */

declare(strict_types=1);

namespace CareerBridge\Validators;

final class EmployerValidator
{
    public const ALLOWED_COMPANY_SIZES = ['1-10', '11-50', '51-200', '201-500', '500+'];
    public const ALLOWED_JOB_TYPES = ['full-time', 'part-time', 'internship', 'contract', 'remote', 'freelance'];
    public const ALLOWED_EXPERIENCE_LEVELS = ['fresher', 'entry', 'mid', 'senior', 'lead'];

    /**
     * Validate PUT /employer/profile payload.
     *
     * @return array{valid: bool, errors: array<string, array<int, string>>, data: array<string, mixed>}
     */
    public static function validateProfileUpdate(array $input): array
    {
        $errors = [];

        $name = trim((string) ($input['name'] ?? ''));
        if ($name === '' || mb_strlen($name) < 2 || mb_strlen($name) > 150) {
            $errors['name'][] = 'Contact name must be between 2 and 150 characters.';
        }

        $companyName = trim((string) ($input['company_name'] ?? ''));
        if ($companyName === '' || mb_strlen($companyName) < 2 || mb_strlen($companyName) > 200) {
            $errors['company_name'][] = 'Company name must be between 2 and 200 characters.';
        }

        $industry = trim((string) ($input['industry'] ?? ''));
        if (mb_strlen($industry) > 120) {
            $errors['industry'][] = 'Industry must not exceed 120 characters.';
        }

        $companySize = trim((string) ($input['company_size'] ?? ''));
        if ($companySize !== '' && !in_array($companySize, self::ALLOWED_COMPANY_SIZES, true)) {
            $errors['company_size'][] = 'Invalid company size option.';
        }

        $websiteUrl = trim((string) ($input['website_url'] ?? ''));
        if ($websiteUrl !== '') {
            $scheme = strtolower((string) (parse_url($websiteUrl, PHP_URL_SCHEME) ?? ''));
            if (
                mb_strlen($websiteUrl) > 500
                || filter_var($websiteUrl, FILTER_VALIDATE_URL) === false
                || !in_array($scheme, ['http', 'https'], true)
            ) {
                $errors['website_url'][] = 'Website URL must be a valid HTTP or HTTPS URL.';
            }
        }

        $location = trim((string) ($input['location'] ?? ''));
        if (mb_strlen($location) > 150) {
            $errors['location'][] = 'Location must not exceed 150 characters.';
        }

        $description = trim((string) ($input['description'] ?? ''));
        if (mb_strlen($description) > 5000) {
            $errors['description'][] = 'Company description must not exceed 5000 characters.';
        }

        return [
            'valid' => $errors === [],
            'errors' => $errors,
            'data' => [
                'name' => $name,
                'company_name' => $companyName,
                'industry' => $industry !== '' ? $industry : null,
                'company_size' => $companySize !== '' ? $companySize : null,
                'website_url' => $websiteUrl !== '' ? $websiteUrl : null,
                'location' => $location !== '' ? $location : null,
                'description' => $description !== '' ? $description : null,
            ],
        ];
    }

    /**
     * Validate POST /employer/jobs and PUT /employer/jobs/{id} payloads.
     *
     * @return array{valid: bool, errors: array<string, array<int, string>>, data: array<string, mixed>}
     */
    public static function validateJobPayload(array $input): array
    {
        $errors = [];

        $title = trim((string) ($input['title'] ?? ''));
        if ($title === '' || mb_strlen($title) < 3 || mb_strlen($title) > 255) {
            $errors['title'][] = 'Job title must be between 3 and 255 characters.';
        }

        $companyName = trim((string) ($input['company_name'] ?? ''));
        if ($companyName !== '' && (mb_strlen($companyName) < 2 || mb_strlen($companyName) > 200)) {
            $errors['company_name'][] = 'Company name must be between 2 and 200 characters.';
        }

        $location = trim((string) ($input['location'] ?? ''));
        if ($location === '' || mb_strlen($location) > 200) {
            $errors['location'][] = 'Location is required (max 200 characters).';
        }

        $description = trim((string) ($input['description'] ?? ''));
        if ($description === '' || mb_strlen($description) < 20 || mb_strlen($description) > 20000) {
            $errors['description'][] = 'Job description must be between 20 and 20000 characters.';
        }

        $salaryMin = null;
        if (isset($input['salary_min']) && $input['salary_min'] !== '' && $input['salary_min'] !== null) {
            if (!is_numeric($input['salary_min']) || (float) $input['salary_min'] < 0) {
                $errors['salary_min'][] = 'Minimum salary must be a non-negative number.';
            } else {
                $salaryMin = round((float) $input['salary_min'], 2);
            }
        }

        $salaryMax = null;
        if (isset($input['salary_max']) && $input['salary_max'] !== '' && $input['salary_max'] !== null) {
            if (!is_numeric($input['salary_max']) || (float) $input['salary_max'] < 0) {
                $errors['salary_max'][] = 'Maximum salary must be a non-negative number.';
            } else {
                $salaryMax = round((float) $input['salary_max'], 2);
            }
        }

        if ($salaryMin !== null && $salaryMax !== null && $salaryMax < $salaryMin) {
            $errors['salary_max'][] = 'Maximum salary must be greater than or equal to minimum salary.';
        }

        $currency = strtoupper(trim((string) ($input['currency'] ?? '')));
        if ($currency !== '' && !preg_match('/^[A-Z]{3}$/', $currency)) {
            $errors['currency'][] = 'Currency must be a 3-letter ISO code (e.g., INR, USD).';
        }
        if ($currency === '' && ($salaryMin !== null || $salaryMax !== null)) {
            $currency = 'INR';
        }

        $jobType = strtolower(trim((string) ($input['job_type'] ?? '')));
        if ($jobType === '' || !in_array($jobType, self::ALLOWED_JOB_TYPES, true)) {
            $errors['job_type'][] = 'Job type must be one of: ' . implode(', ', self::ALLOWED_JOB_TYPES) . '.';
        }

        $experienceLevel = strtolower(trim((string) ($input['experience_level'] ?? '')));
        if ($experienceLevel !== '' && !in_array($experienceLevel, self::ALLOWED_EXPERIENCE_LEVELS, true)) {
            $errors['experience_level'][] = 'Experience level must be one of: ' . implode(', ', self::ALLOWED_EXPERIENCE_LEVELS) . '.';
        }

        $categoryId = null;
        if (isset($input['category_id']) && $input['category_id'] !== '' && $input['category_id'] !== null) {
            $rawCat = trim((string) $input['category_id']);
            if (!ctype_digit($rawCat) || (int) $rawCat <= 0) {
                $errors['category_id'][] = 'category_id must be a positive integer.';
            } else {
                $categoryId = (int) $rawCat;
            }
        } else {
            $errors['category_id'][] = 'Please select a job category.';
        }

        $skills = self::sanitizeStringList($input['skills'] ?? [], 'skills', 30, 80, $errors);
        $requirements = self::sanitizeStringList($input['requirements'] ?? [], 'requirements', 30, 300, $errors);
        $benefits = self::sanitizeStringList($input['benefits'] ?? [], 'benefits', 30, 200, $errors);

        return [
            'valid' => $errors === [],
            'errors' => $errors,
            'data' => [
                'title' => $title,
                'company_name' => $companyName !== '' ? $companyName : null,
                'location' => $location,
                'description' => $description,
                'salary_min' => $salaryMin,
                'salary_max' => $salaryMax,
                'currency' => $currency !== '' ? $currency : null,
                'job_type' => $jobType,
                'experience_level' => $experienceLevel !== '' ? $experienceLevel : null,
                'category_id' => $categoryId,
                'skills' => $skills,
                'requirements' => $requirements,
                'benefits' => $benefits,
            ],
        ];
    }

    /**
     * @param array<string, array<int, string>> $errors
     * @return array<int, string>
     */
    private static function sanitizeStringList(
        mixed $raw,
        string $field,
        int $maxItems,
        int $maxLength,
        array &$errors
    ): array {
        if ($raw === null || $raw === '') {
            return [];
        }
        if (!is_array($raw)) {
            $errors[$field][] = ucfirst($field) . ' must be an array of text items.';
            return [];
        }

        $clean = [];
        foreach (array_slice($raw, 0, $maxItems) as $item) {
            if (is_string($item)) {
                $trimmed = trim($item);
                if ($trimmed !== '') {
                    $clean[] = mb_substr($trimmed, 0, $maxLength);
                }
            }
        }

        return array_values(array_unique($clean));
    }
}
