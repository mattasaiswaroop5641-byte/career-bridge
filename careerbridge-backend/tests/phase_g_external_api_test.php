<?php
/**
 * CareerBridge - Phase G External Job API Integration Tests
 * Verifies Jooble normalization, Adzuna independent disabled handling, deduplication,
 * HTTP GET /api/v1/jobs live Jooble feed, availability_status='unverified', and key isolation.
 *
 * Run:
 *   C:\xampp\php\php.exe tests\phase_g_external_api_test.php
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

use CareerBridge\Services\AdzunaService;
use CareerBridge\Services\JobApiService;
use CareerBridge\Services\JoobleService;

$results = [];
$record = static function (string $name, bool $pass, string $detail = '') use (&$results): void {
    $status = $pass ? 'PASS' : 'FAIL';
    $results[] = ['name' => $name, 'status' => $status, 'detail' => $detail];
    echo sprintf("[%s] %s%s\n", $status, $name, $detail !== '' ? ' - ' . $detail : '');
};

$pdo = cb_db();

// 1. Adzuna disabled/unconfigured fails independently without throwing
$adzuna = new AdzunaService();
$adzRes = $adzuna->fetchJobs('developer', 'India', 1);
$record('1. Adzuna disabled/unconfigured handled independently', !$adzRes['ok'] && $adzRes['items'] === []);

// 2. Jooble normalization & bare-homepage rejection
$jooble = new JoobleService();
$validNorm = $jooble->normalizeItem([
    'id' => -123456,
    'title' => 'Backend Engineer',
    'location' => 'Bengaluru',
    'snippet' => '<b>PHP</b> &amp; MySQL development',
    'company' => '',
    'type' => 'Full-time',
    'link' => 'https://in.jooble.org/jdp/-123456',
    'updated' => '2026-12-07T10:00:00.0000000',
    'source' => 'example_board',
]);
$badLinkNorm = $jooble->normalizeItem([
    'id' => 999,
    'title' => 'Bad Link Job',
    'link' => 'https://in.jooble.org/',
]);
$record(
    '2. Jooble normalization & homepage URL rejection',
    $validNorm !== null
        && $validNorm['external_id'] === '-123456'
        && $validNorm['company_name'] === 'Company not specified'
        && $validNorm['description'] === 'PHP & MySQL development'
        && $validNorm['job_type'] === 'full-time'
        && $badLinkNorm === null
);

// 3. Deduplication removes duplicate (source, external_id) and identical signatures
$apiService = new JobApiService($pdo);
$deduped = $apiService->deduplicateNormalizedItems([
    $validNorm,
    $validNorm,
    array_merge($validNorm, ['external_id' => '-999999']), // same title/company/location signature
]);
$record('3. In-memory deduplication', count($deduped) === 1);

// 4. Live HTTP GET /api/v1/jobs?source=jooble triggers Jooble sync, stores real jobs with availability_status='unverified', and never leaks API key
$ch = curl_init('http://localhost/careerbridge-backend/api/v1/jobs?source=jooble');
curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20]);
$raw = (string) curl_exec($ch);
$httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

$decoded = json_decode($raw, true);
$items = $decoded['data']['items'] ?? [];
$total = (int) ($decoded['data']['pagination']['total'] ?? 0);
$apiConfig = require CB_BASE_PATH . '/config/api_config.php';
$secretKey = (string) ($apiConfig['jooble']['api_key'] ?? '');

$noKeyLeak = $secretKey === '' || !str_contains($raw, $secretKey);
$firstItem = $items[0] ?? [];
$hasValidJoobleJob = $httpCode === 200
    && $total > 0
    && !empty($firstItem['id'])
    && ($firstItem['source'] ?? '') === 'jooble'
    && ($firstItem['availability_status'] ?? '') === 'unverified'
    && !empty($firstItem['apply_url'])
    && str_starts_with((string) $firstItem['apply_url'], 'https://');

$record('4. Live HTTP GET /jobs returns genuine Jooble listings without exposing API key', $hasValidJoobleJob && $noKeyLeak, "HTTP $httpCode, total=$total");

// 5. Verify GET /api/v1/jobs/{id} returns full details for a synced Jooble job
$firstId = (int) ($firstItem['id'] ?? 0);
$detailCh = curl_init("http://localhost/careerbridge-backend/api/v1/jobs/{$firstId}");
curl_setopt_array($detailCh, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10]);
$detailRaw = (string) curl_exec($detailCh);
$detailCode = (int) curl_getinfo($detailCh, CURLINFO_HTTP_CODE);
curl_close($detailCh);
$detailData = json_decode($detailRaw, true)['data'] ?? [];
$record(
    '5. Live HTTP GET /jobs/{id} returns Jooble job details with last_checked_at & apply_url',
    $detailCode === 200
        && ($detailData['source'] ?? '') === 'jooble'
        && !empty($detailData['last_checked_at'])
        && !empty($detailData['apply_url'])
        && ($secretKey === '' || !str_contains($detailRaw, $secretKey))
);

// 6. Verify Jooble failure handling does not crash JobApiService
$failingJooble = new JoobleService([
    'enabled' => true,
    'endpoint_base' => 'https://127.0.0.1:65430/api',
    'api_key' => 'test-key-should-not-leak',
    'timeout_seconds' => 3,
]);
$failOrchestrator = new JobApiService($pdo, $failingJooble, $adzuna, sys_get_temp_dir() . '/cb_fail_cache.json');
$failResult = $failOrchestrator->syncForQuery('php', 'India', 1, true);
$record(
    '6. Independent provider failure handled gracefully without throwing',
    $failResult['synced'] === true && str_starts_with($failResult['providers']['jooble'] ?? '', 'failed:')
);

$failed = count(array_filter($results, static fn (array $r): bool => $r['status'] === 'FAIL'));
$passed = count(array_filter($results, static fn (array $r): bool => $r['status'] === 'PASS'));
echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
