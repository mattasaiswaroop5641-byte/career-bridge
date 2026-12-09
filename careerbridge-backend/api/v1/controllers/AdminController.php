<?php
/**
 * CareerBridge - Administrator Controller
 * Enforces admin role and CSRF protection on moderation mutations.
 */

declare(strict_types=1);

namespace CareerBridge\Controllers;

use CareerBridge\Middleware\CsrfMiddleware;
use CareerBridge\Middleware\RoleMiddleware;
use CareerBridge\Responses\JsonResponse;
use CareerBridge\Services\AdminService;
use CareerBridge\Validators\AdminValidator;
use CareerBridge\Validators\JobQueryValidator;
use Throwable;

final class AdminController
{
    public function dashboard(): never
    {
        RoleMiddleware::requireAdmin();

        try {
            $service = new AdminService();
            $data = $service->getDashboard();
        } catch (Throwable $e) {
            cb_log_error('admin_dashboard', 'Failed loading admin dashboard', ['error' => $e->getMessage()]);
            JsonResponse::error('Unable to load administrator dashboard at this time', 503);
        }

        JsonResponse::success($data, 'Administrator dashboard retrieved successfully');
    }

    public function listJobs(): never
    {
        RoleMiddleware::requireAdmin();

        $modStatus = isset($_GET['moderation_status']) ? strtolower(trim((string) $_GET['moderation_status'])) : null;
        $source = isset($_GET['source']) ? strtolower(trim((string) $_GET['source'])) : null;
        $keyword = isset($_GET['keyword']) ? trim((string) $_GET['keyword']) : '';
        $page = isset($_GET['page']) && ctype_digit((string) $_GET['page']) ? max(1, (int) $_GET['page']) : 1;
        $perPage = isset($_GET['per_page']) && ctype_digit((string) $_GET['per_page']) ? (int) $_GET['per_page'] : 20;

        try {
            $service = new AdminService();
            $result = $service->listJobs(
                $modStatus !== '' ? $modStatus : null,
                $source !== '' ? $source : null,
                $keyword,
                $page,
                $perPage
            );
        } catch (Throwable $e) {
            cb_log_error('admin_jobs', 'Failed listing jobs for moderation', ['error' => $e->getMessage()]);
            JsonResponse::error('Unable to retrieve jobs at this time', 503);
        }

        JsonResponse::paginated(
            $result['items'],
            $result['page'],
            $result['per_page'],
            $result['total'],
            'Moderation job listings retrieved successfully'
        );
    }

    public function showJob(array $params): never
    {
        RoleMiddleware::requireAdmin();

        $jobId = JobQueryValidator::parsePositiveId((string) ($params['id'] ?? ''));
        if ($jobId === null) {
            JsonResponse::error('Job listing not found', 404);
        }

        try {
            $service = new AdminService();
            $job = $service->getJobById($jobId);
        } catch (Throwable $e) {
            cb_log_error('admin_show_job', 'Failed retrieving job details for admin', ['error' => $e->getMessage()]);
            JsonResponse::error('Unable to retrieve job listing at this time', 503);
        }

        if ($job === null) {
            JsonResponse::error('Job listing not found', 404);
        }

        JsonResponse::success($job, 'Job listing retrieved successfully');
    }

    public function moderateJob(array $params, array $body): never
    {
        $admin = RoleMiddleware::requireAdmin();
        CsrfMiddleware::requireValidToken();

        $jobId = JobQueryValidator::parsePositiveId((string) ($params['id'] ?? ''));
        if ($jobId === null) {
            JsonResponse::error('Job listing not found', 404);
        }

        $validation = AdminValidator::validateModeration($body);
        if (!$validation['valid']) {
            JsonResponse::validationError($validation['errors']);
        }

        try {
            $service = new AdminService();
            $result = $service->moderateJob(
                (int) $admin['id'],
                $jobId,
                $validation['data']['action'],
                $validation['data']['moderation_notes'],
                cb_client_ip(),
                $_SERVER['HTTP_USER_AGENT'] ?? null
            );
        } catch (Throwable $e) {
            cb_log_error('admin_moderate', 'Moderation request failed', ['error' => $e->getMessage()]);
            JsonResponse::error('Unable to moderate job listing at this time', 503);
        }

        if (!$result['ok']) {
            JsonResponse::error($result['message'], $result['status']);
        }

        JsonResponse::success($result['data'] ?? null, $result['message'], $result['status']);
    }
}
