<?php
/**
 * CareerBridge - Public Job Controller
 * Handles GET /jobs, GET /jobs/featured, and GET /jobs/{id}.
 */

declare(strict_types=1);

namespace CareerBridge\Controllers;

use CareerBridge\Responses\JsonResponse;
use CareerBridge\Services\JobService;
use CareerBridge\Validators\JobQueryValidator;
use Throwable;

final class JobController
{
    public function index(): never
    {
        $validation = JobQueryValidator::validateSearch($_GET);
        if (!$validation['valid']) {
            JsonResponse::validationError($validation['errors']);
        }

        try {
            $service = new JobService();
            $result = $service->searchJobs($validation['filters'], true);
        } catch (Throwable $e) {
            cb_log_error('job_controller', 'GET /jobs failed', ['error' => $e->getMessage()]);
            JsonResponse::error('Unable to retrieve jobs at this time', 503);
        }

        JsonResponse::paginated(
            $result['items'],
            $result['page'],
            $result['per_page'],
            $result['total'],
            'Jobs retrieved successfully'
        );
    }

    public function featured(): never
    {
        try {
            $service = new JobService();
            $jobs = $service->getFeaturedJobs(6, true);
        } catch (Throwable $e) {
            cb_log_error('job_controller', 'GET /jobs/featured failed', ['error' => $e->getMessage()]);
            JsonResponse::error('Unable to retrieve featured jobs at this time', 503);
        }

        JsonResponse::list($jobs, 'Featured jobs retrieved successfully');
    }

    public function show(array $params): never
    {
        $jobId = JobQueryValidator::parsePositiveId((string) ($params['id'] ?? ''));
        if ($jobId === null) {
            JsonResponse::error('Job not found', 404);
        }

        try {
            $service = new JobService();
            $job = $service->getPublicJobById($jobId);
        } catch (Throwable $e) {
            cb_log_error('job_controller', 'GET /jobs/{id} failed', [
                'job_id' => $jobId,
                'error' => $e->getMessage(),
            ]);
            JsonResponse::error('Unable to retrieve job details at this time', 503);
        }

        if ($job === null) {
            JsonResponse::error('Job not found', 404);
        }

        JsonResponse::success($job, 'Job retrieved successfully');
    }
}
