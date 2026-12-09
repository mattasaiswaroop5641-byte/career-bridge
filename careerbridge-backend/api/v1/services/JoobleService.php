<?php
/**
 * CareerBridge - Jooble India API Service
 * Executes server-side PHP cURL requests to https://in.jooble.org/api/{apiKey},
 * validates responses, and normalizes listings without fabricating unavailable fields.
 */

declare(strict_types=1);

namespace CareerBridge\Services;

use RuntimeException;

final class JoobleService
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
        $this->config = is_array($all['jooble'] ?? null) ? $all['jooble'] : [];
    }

    public function isEnabled(): bool
    {
        return (bool) ($this->config['enabled'] ?? false);
    }

    public function getCacheTtlSeconds(): int
    {
        return max(60, (int) ($this->config['cache_ttl_seconds'] ?? 1800));
    }

    /**
     * Build the official Jooble India POST URL: https://in.jooble.org/api/{apiKey}.
     * Keeps API key strictly on the PHP backend.
     */
    public function buildRequestUrl(): string
    {
        $base = rtrim(trim((string) ($this->config['endpoint_base'] ?? '')), '/');
        $apiKey = trim((string) ($this->config['api_key'] ?? ''));

        if ($base === '' || !str_starts_with($base, 'https://')) {
            throw new RuntimeException('Jooble endpoint base URL is missing or insecure.');
        }

        if ($apiKey === '' || str_contains($apiKey, 'YOUR_')) {
            throw new RuntimeException('Jooble API key is not configured.');
        }

        return $base . '/' . rawurlencode($apiKey);
    }

    /**
     * Fetch and normalize live job vacancies from Jooble India via PHP cURL.
     *
     * @return array{ok: bool, items: array<int, array<string, mixed>>, error: ?string}
     */
    public function fetchJobs(string $keywords = '', string $location = '', int $page = 1): array
    {
        if (!$this->isEnabled()) {
            return [
                'ok' => false,
                'items' => [],
                'error' => 'Jooble provider integration is disabled.',
            ];
        }

        try {
            $url = $this->buildRequestUrl();
        } catch (RuntimeException $e) {
            return [
                'ok' => false,
                'items' => [],
                'error' => $e->getMessage(),
            ];
        }

        $effectiveKeywords = trim($keywords);
        $effectiveLocation = trim($location) !== ''
            ? trim($location)
            : (string) ($this->config['default_location'] ?? 'India');

        $payload = [
            'keywords' => $effectiveKeywords,
            'location' => $effectiveLocation,
            'page' => max(1, $page),
            'ResultOnPage' => min(30, max(1, (int) ($this->config['default_results_per_page'] ?? 20))),
        ];

        $timeout = max(3, min(20, (int) ($this->config['timeout_seconds'] ?? 10)));

        $ch = curl_init($url);
        if ($ch === false) {
            cb_log_error('jooble_api', 'Failed initializing cURL handle');
            return ['ok' => false, 'items' => [], 'error' => 'Unable to initialize Jooble request.'];
        }

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Accept: application/json',
            ],
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CONNECTTIMEOUT => min(5, $timeout),
        ]);

        $raw = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErrno = curl_errno($ch);
        $curlError = curl_error($ch);
        curl_close($ch);

        if ($curlErrno !== 0 || $raw === false) {
            // Never log the full URL containing the API key
            cb_log_error('jooble_api', 'Jooble cURL request failed', [
                'errno' => $curlErrno,
                'error' => $this->redactSecrets($curlError),
            ]);
            return ['ok' => false, 'items' => [], 'error' => 'Jooble provider request failed.'];
        }

        if ($httpCode < 200 || $httpCode >= 300) {
            cb_log_error('jooble_api', 'Jooble API returned non-2xx HTTP status', ['status' => $httpCode]);
            return ['ok' => false, 'items' => [], 'error' => 'Jooble provider returned HTTP ' . $httpCode];
        }

        $decoded = json_decode((string) $raw, true);
        if (!is_array($decoded) || !isset($decoded['jobs']) || !is_array($decoded['jobs'])) {
            cb_log_error('jooble_api', 'Jooble API returned unexpected JSON structure');
            return ['ok' => false, 'items' => [], 'error' => 'Invalid response structure from Jooble.'];
        }

        $normalized = [];
        foreach ($decoded['jobs'] as $rawItem) {
            if (!is_array($rawItem)) {
                continue;
            }
            $item = $this->normalizeItem($rawItem);
            if ($item !== null) {
                $normalized[] = $item;
            }
        }

        return [
            'ok' => true,
            'items' => $normalized,
            'error' => null,
        ];
    }

    /**
     * Normalize one Jooble API item based on verified Jooble India fields:
     * id, title, location, snippet, salary, source, type, link, company, updated.
     *
     * @param array<string, mixed> $item
     * @return array<string, mixed>|null
     */
    public function normalizeItem(array $item): ?array
    {
        $rawId = $item['id'] ?? null;
        $externalId = ($rawId !== null && (string) $rawId !== '') ? (string) $rawId : null;
        $title = $this->cleanText((string) ($item['title'] ?? ''));
        $rawLink = isset($item['link']) ? trim((string) $item['link']) : null;
        $applyUrl = JobService::sanitizeExternalApplyUrl($rawLink, 'jooble');

        // Skip records without identifier, title, or valid external application link
        if ($externalId === null || $title === '' || $applyUrl === null) {
            return null;
        }

        $company = $this->cleanText((string) ($item['company'] ?? ''));
        if ($company === '') {
            $company = 'Company not specified';
        }

        $location = $this->cleanText((string) ($item['location'] ?? ''));
        if ($location === '') {
            $location = 'India';
        }

        $description = $this->cleanHtmlSnippet((string) ($item['snippet'] ?? ''));
        if ($description === '') {
            $description = 'View the original listing on Jooble for full job details and application instructions.';
        }

        $jobType = $this->mapJobType((string) ($item['type'] ?? ''));
        $postedAt = $this->parseIsoTimestamp($item['updated'] ?? null);

        $metadata = [];
        if (!empty($item['source']) && is_string($item['source'])) {
            $metadata['origin_site'] = mb_substr(trim($item['source']), 0, 120);
        }
        if (!empty($item['salary']) && is_string($item['salary']) && trim($item['salary']) !== '') {
            $metadata['salary_text'] = mb_substr(trim($item['salary']), 0, 120);
        }

        return [
            'source' => 'jooble',
            'external_id' => mb_substr($externalId, 0, 191),
            'title' => mb_substr($title, 0, 255),
            'company_name' => mb_substr($company, 0, 200),
            'location' => mb_substr($location, 0, 200),
            'description' => $description,
            'salary_min' => null,
            'salary_max' => null,
            'currency' => null,
            'job_type' => $jobType,
            'experience_level' => null,
            'category_id' => null,
            'skills' => [],
            'requirements' => [],
            'benefits' => [],
            'provider_metadata' => $metadata !== [] ? $metadata : null,
            'apply_url' => mb_substr($applyUrl, 0, 1000),
            'provider_posted_at' => $postedAt,
        ];
    }

    private function mapJobType(string $rawType): ?string
    {
        $normalized = strtolower(trim($rawType));
        if ($normalized === '') {
            return null;
        }
        if (str_contains($normalized, 'full')) return 'full-time';
        if (str_contains($normalized, 'part')) return 'part-time';
        if (str_contains($normalized, 'intern')) return 'internship';
        if (str_contains($normalized, 'contract') || str_contains($normalized, 'temp')) return 'contract';
        if (str_contains($normalized, 'remote')) return 'remote';
        if (str_contains($normalized, 'freelance')) return 'freelance';
        return null;
    }

    private function parseIsoTimestamp(mixed $raw): ?string
    {
        if (!is_string($raw) || trim($raw) === '') {
            return null;
        }
        $ts = strtotime(trim($raw));
        return $ts !== false ? gmdate('Y-m-d H:i:s', $ts) : null;
    }

    private function cleanHtmlSnippet(string $raw): string
    {
        $noTags = strip_tags($raw);
        $decoded = html_entity_decode($noTags, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $collapsed = (string) preg_replace('/\s+/u', ' ', $decoded);
        return trim($collapsed);
    }

    private function cleanText(string $raw): string
    {
        $decoded = html_entity_decode(strip_tags($raw), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return trim((string) preg_replace('/\s+/u', ' ', $decoded));
    }

    private function redactSecrets(string $text): string
    {
        $apiKey = trim((string) ($this->config['api_key'] ?? ''));
        if ($apiKey !== '') {
            return str_replace($apiKey, '[REDACTED]', $text);
        }
        return $text;
    }
}
