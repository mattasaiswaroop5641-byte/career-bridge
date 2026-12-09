<?php
/**
 * CareerBridge - Unified External Job API Orchestrator
 * Coordinates Jooble & Adzuna independently, deduplicates & upserts permitted normalized
 * records into MySQL `jobs`, and enforces TTL query caching to protect daily API quotas.
 */

declare(strict_types=1);

namespace CareerBridge\Services;

use PDO;
use PDOException;

final class JobApiService
{
    private PDO $pdo;
    private JoobleService $jooble;
    private AdzunaService $adzuna;
    private string $cacheFile;

    public function __construct(
        ?PDO $pdo = null,
        ?JoobleService $jooble = null,
        ?AdzunaService $adzuna = null,
        ?string $cacheFile = null
    ) {
        $this->pdo = $pdo ?? cb_db();
        $this->jooble = $jooble ?? new JoobleService();
        $this->adzuna = $adzuna ?? new AdzunaService();
        $this->cacheFile = $cacheFile ?? (CB_STORAGE_PATH . '/logs/external_job_cache.json');
    }

    /**
     * Fetch external jobs if enabled and cache TTL has expired (or force = true).
     * Never throws to callers on transient provider errors so local/cached jobs still render.
     *
     * @return array{synced: bool, inserted_or_updated: int, providers: array<string, string>}
     */
    public function syncForQuery(
        string $keywords = '',
        string $location = '',
        int $page = 1,
        bool $force = false,
        ?int $hintCategoryId = null
    ): array {
        $joobleEnabled = $this->jooble->isEnabled();
        $adzunaEnabled = $this->adzuna->isEnabled();

        if (!$joobleEnabled && !$adzunaEnabled) {
            return [
                'synced' => false,
                'inserted_or_updated' => 0,
                'providers' => ['jooble' => 'disabled', 'adzuna' => 'disabled'],
            ];
        }

        $cacheKey = sha1(strtolower(trim($keywords)) . '|' . strtolower(trim($location)) . '|' . max(1, $page));
        $ttl = $this->jooble->getCacheTtlSeconds();

        if (!$force && $this->isCacheFresh($cacheKey, $ttl) && $this->hasExternalJobsInDb()) {
            return [
                'synced' => false,
                'inserted_or_updated' => 0,
                'providers' => ['cache' => 'fresh'],
            ];
        }

        $allItems = [];
        $providerStates = [];

        if ($joobleEnabled) {
            $jRes = $this->jooble->fetchJobs($keywords, $location, $page);
            if ($jRes['ok']) {
                $allItems = array_merge($allItems, $jRes['items']);
                $providerStates['jooble'] = 'ok (' . count($jRes['items']) . ')';
            } else {
                $providerStates['jooble'] = 'failed: ' . ($jRes['error'] ?? 'unknown');
            }
        } else {
            $providerStates['jooble'] = 'disabled';
        }

        if ($adzunaEnabled) {
            $aRes = $this->adzuna->fetchJobs($keywords, $location, $page);
            if ($aRes['ok']) {
                $allItems = array_merge($allItems, $aRes['items']);
                $providerStates['adzuna'] = 'ok (' . count($aRes['items']) . ')';
            } else {
                $providerStates['adzuna'] = 'failed: ' . ($aRes['error'] ?? 'unknown');
            }
        } else {
            $providerStates['adzuna'] = 'disabled';
        }

        $deduped = $this->deduplicateNormalizedItems($allItems);
        $persisted = $this->upsertNormalizedJobs($deduped, $hintCategoryId);

        if ($persisted > 0 || ($providerStates['jooble'] ?? '') === 'ok (0)') {
            $this->touchCache($cacheKey);
        }

        return [
            'synced' => true,
            'inserted_or_updated' => $persisted,
            'providers' => $providerStates,
        ];
    }

    /**
     * Deduplicate in-memory normalized listings by (source, external_id) and (title, company_name, location).
     *
     * @param array<int, array<string, mixed>> $items
     * @return array<int, array<string, mixed>>
     */
    public function deduplicateNormalizedItems(array $items): array
    {
        $seenKeys = [];
        $seenSignatures = [];
        $unique = [];

        foreach ($items as $item) {
            $source = (string) ($item['source'] ?? '');
            $extId = (string) ($item['external_id'] ?? '');
            $key = $source . ':' . $extId;
            $signature = strtolower(trim((string) ($item['title'] ?? '')))
                . '|' . strtolower(trim((string) ($item['company_name'] ?? '')))
                . '|' . strtolower(trim((string) ($item['location'] ?? '')));

            if ($extId === '' || isset($seenKeys[$key]) || isset($seenSignatures[$signature])) {
                continue;
            }

            $seenKeys[$key] = true;
            $seenSignatures[$signature] = true;
            $unique[] = $item;
        }

        return $unique;
    }

    /**
     * Upsert normalized external jobs into `jobs` using UNIQUE (source, external_id).
     * External jobs are marked moderation_status = 'approved' and availability_status = 'unverified'.
     *
     * @param array<int, array<string, mixed>> $items
     */
    public function upsertNormalizedJobs(array $items, ?int $hintCategoryId = null): int
    {
        if ($items === []) {
            return 0;
        }

        $classifier = new CategoryClassifier();
        $slugMap = $classifier->loadSlugIdMap($this->pdo);

        $sql = "
            INSERT INTO jobs (
                employer_id, source, external_id, title, company_name, location, description,
                salary_min, salary_max, currency, job_type, experience_level, category_id,
                skills, requirements, benefits, provider_metadata, apply_url,
                moderation_status, availability_status, provider_posted_at, fetched_at, last_checked_at
            ) VALUES (
                NULL, ?, ?, ?, ?, ?, ?,
                ?, ?, ?, ?, ?, ?,
                ?, ?, ?, ?, ?,
                'approved', 'unverified', ?, NOW(), NOW()
            )
            ON DUPLICATE KEY UPDATE
                title = VALUES(title),
                company_name = VALUES(company_name),
                location = VALUES(location),
                description = VALUES(description),
                salary_min = COALESCE(VALUES(salary_min), salary_min),
                salary_max = COALESCE(VALUES(salary_max), salary_max),
                currency = COALESCE(VALUES(currency), currency),
                job_type = COALESCE(VALUES(job_type), job_type),
                category_id = COALESCE(category_id, VALUES(category_id)),
                provider_metadata = VALUES(provider_metadata),
                apply_url = VALUES(apply_url),
                provider_posted_at = COALESCE(VALUES(provider_posted_at), provider_posted_at),
                last_checked_at = NOW()
        ";

        $stmt = $this->pdo->prepare($sql);
        $count = 0;

        foreach ($items as $item) {
            try {
                $resolvedCategoryId = $item['category_id'] !== null
                    ? (int) $item['category_id']
                    : $classifier->classifyId(
                        (string) ($item['title'] ?? ''),
                        (string) ($item['description'] ?? ''),
                        $slugMap,
                        $hintCategoryId
                    );

                $stmt->execute([
                    $item['source'],
                    $item['external_id'],
                    $item['title'],
                    $item['company_name'],
                    $item['location'],
                    $item['description'],
                    $item['salary_min'],
                    $item['salary_max'],
                    $item['currency'],
                    $item['job_type'],
                    $item['experience_level'],
                    $resolvedCategoryId,
                    json_encode($item['skills'] ?? [], JSON_UNESCAPED_UNICODE),
                    json_encode($item['requirements'] ?? [], JSON_UNESCAPED_UNICODE),
                    json_encode($item['benefits'] ?? [], JSON_UNESCAPED_UNICODE),
                    $item['provider_metadata'] !== null ? json_encode($item['provider_metadata'], JSON_UNESCAPED_UNICODE) : null,
                    $item['apply_url'],
                    $item['provider_posted_at'],
                ]);
                $count++;
            } catch (PDOException $e) {
                cb_log_error('job_api_upsert', 'Failed upserting external job', [
                    'source' => $item['source'] ?? 'unknown',
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $count;
    }

    private function hasExternalJobsInDb(): bool
    {
        try {
            $val = $this->pdo->query("SELECT 1 FROM jobs WHERE source IN ('jooble', 'adzuna') LIMIT 1")->fetchColumn();
            return $val !== false;
        } catch (PDOException) {
            return false;
        }
    }

    private function isCacheFresh(string $key, int $ttlSeconds): bool
    {
        if (!is_file($this->cacheFile)) {
            return false;
        }
        $raw = @file_get_contents($this->cacheFile);
        $data = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($data) || !isset($data[$key])) {
            return false;
        }
        return (time() - (int) $data[$key]) < $ttlSeconds;
    }

    private function touchCache(string $key): void
    {
        $dir = dirname($this->cacheFile);
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }
        $data = [];
        if (is_file($this->cacheFile)) {
            $decoded = json_decode((string) @file_get_contents($this->cacheFile), true);
            if (is_array($decoded)) {
                $data = $decoded;
            }
        }
        $data[$key] = time();
        // Keep cache file compact (max 100 recent query entries)
        if (count($data) > 100) {
            asort($data);
            $data = array_slice($data, -100, null, true);
        }
        @file_put_contents($this->cacheFile, json_encode($data), LOCK_EX);
    }
}
