<?php
/**
 * CareerBridge - Adzuna API Service
 * Independent provider integration; stays disabled until app_id & app_key are configured.
 */

declare(strict_types=1);

namespace CareerBridge\Services;

final class AdzunaService
{
    /** @var array<string, mixed> */
    private array $config;

    public function __construct(?array $overrideConfig = null)
    {
        if ($overrideConfig !== null) {
            $this->config = $overrideConfig;
            return;
        }

        $apiConfigPath = CB_BASE_PATH . '/config/api_config.php';
        $all = file_exists($apiConfigPath) ? require $apiConfigPath : [];
        $this->config = is_array($all['adzuna'] ?? null) ? $all['adzuna'] : [];
    }

    public function isEnabled(): bool
    {
        $enabled = (bool) ($this->config['enabled'] ?? false);
        $appId = trim((string) ($this->config['app_id'] ?? ''));
        $appKey = trim((string) ($this->config['app_key'] ?? ''));

        return $enabled
            && $appId !== '' && !str_contains($appId, 'YOUR_')
            && $appKey !== '' && !str_contains($appKey, 'YOUR_');
    }

    /**
     * Fetch jobs from Adzuna if configured and enabled; fails cleanly without affecting Jooble.
     *
     * @return array{ok: bool, items: array<int, array<string, mixed>>, error: ?string}
     */
    public function fetchJobs(string $keywords = '', string $location = '', int $page = 1): array
    {
        if (!$this->isEnabled()) {
            return [
                'ok' => false,
                'items' => [],
                'error' => 'Adzuna provider is disabled or credentials are not configured.',
            ];
        }

        $base = rtrim((string) ($this->config['endpoint_base'] ?? 'https://api.adzuna.com/v1/api/jobs/in/search'), '/');
        $query = http_build_query([
            'app_id' => (string) $this->config['app_id'],
            'app_key' => (string) $this->config['app_key'],
            'results_per_page' => min(30, max(1, (int) ($this->config['default_results_per_page'] ?? 20))),
            'what' => trim($keywords),
            'where' => trim($location),
            'content-type' => 'application/json',
        ]);

        $url = $base . '/' . max(1, $page) . '?' . $query;
        $timeout = max(3, min(20, (int) ($this->config['timeout_seconds'] ?? 10)));

        $ch = curl_init($url);
        if ($ch === false) {
            return ['ok' => false, 'items' => [], 'error' => 'Unable to initialize Adzuna request.'];
        }

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ['Accept: application/json'],
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CONNECTTIMEOUT => min(5, $timeout),
        ]);

        $raw = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErrno = curl_errno($ch);
        curl_close($ch);

        if ($curlErrno !== 0 || $raw === false || $httpCode < 200 || $httpCode >= 300) {
            cb_log_error('adzuna_api', 'Adzuna API request failed', ['status' => $httpCode, 'errno' => $curlErrno]);
            return ['ok' => false, 'items' => [], 'error' => 'Adzuna provider unavailable.'];
        }

        $decoded = json_decode((string) $raw, true);
        if (!is_array($decoded) || !isset($decoded['results']) || !is_array($decoded['results'])) {
            return ['ok' => false, 'items' => [], 'error' => 'Invalid response structure from Adzuna.'];
        }

        $normalized = [];
        foreach ($decoded['results'] as $rawItem) {
            if (!is_array($rawItem)) {
                continue;
            }
            $item = $this->normalizeItem($rawItem);
            if ($item !== null) {
                $normalized[] = $item;
            }
        }

        return ['ok' => true, 'items' => $normalized, 'error' => null];
    }

    /**
     * @param array<string, mixed> $item
     * @return array<string, mixed>|null
     */
    public function normalizeItem(array $item): ?array
    {
        $externalId = isset($item['id']) ? trim((string) $item['id']) : '';
        $title = trim(strip_tags((string) ($item['title'] ?? '')));
        $applyUrl = JobService::sanitizeExternalApplyUrl(
            isset($item['redirect_url']) ? (string) $item['redirect_url'] : null,
            'adzuna'
        );

        if ($externalId === '' || $title === '' || $applyUrl === null) {
            return null;
        }

        $company = trim((string) ($item['company']['display_name'] ?? ''));
        if ($company === '') {
            $company = 'Company not specified';
        }

        $location = trim((string) ($item['location']['display_name'] ?? ''));
        if ($location === '') {
            $location = 'India';
        }

        $description = trim(strip_tags((string) ($item['description'] ?? '')));
        $salaryMin = isset($item['salary_min']) && is_numeric($item['salary_min']) ? (float) $item['salary_min'] : null;
        $salaryMax = isset($item['salary_max']) && is_numeric($item['salary_max']) ? (float) $item['salary_max'] : null;
        if ($salaryMin !== null && $salaryMax !== null && $salaryMax < $salaryMin) {
            $salaryMax = $salaryMin;
        }

        $postedAt = null;
        if (!empty($item['created']) && is_string($item['created'])) {
            $ts = strtotime($item['created']);
            if ($ts !== false) {
                $postedAt = gmdate('Y-m-d H:i:s', $ts);
            }
        }

        return [
            'source' => 'adzuna',
            'external_id' => mb_substr($externalId, 0, 191),
            'title' => mb_substr($title, 0, 255),
            'company_name' => mb_substr($company, 0, 200),
            'location' => mb_substr($location, 0, 200),
            'description' => $description !== '' ? $description : 'View original Adzuna listing for full description.',
            'salary_min' => $salaryMin,
            'salary_max' => $salaryMax,
            'currency' => ($salaryMin !== null || $salaryMax !== null) ? 'INR' : null,
            'job_type' => null,
            'experience_level' => null,
            'category_id' => null,
            'skills' => [],
            'requirements' => [],
            'benefits' => [],
            'provider_metadata' => isset($item['category']['label']) ? ['category_label' => (string) $item['category']['label']] : null,
            'apply_url' => mb_substr($applyUrl, 0, 1000),
            'provider_posted_at' => $postedAt,
        ];
    }
}
