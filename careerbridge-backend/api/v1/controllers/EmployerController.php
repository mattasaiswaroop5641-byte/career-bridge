<?php
/**
 * CareerBridge - Employer Controller
 * Enforces employer role, CSRF protection on mutations, and strict listing ownership.
 */

declare(strict_types=1);

namespace CareerBridge\Controllers;

use CareerBridge\Middleware\CsrfMiddleware;
use CareerBridge\Middleware\RoleMiddleware;
use CareerBridge\Responses\JsonResponse;
use CareerBridge\Services\EmployerService;
use CareerBridge\Services\InterviewChatService;
use CareerBridge\Validators\EmployerValidator;
use CareerBridge\Validators\JobQueryValidator;
use Throwable;

final class EmployerController
{
    public function dashboard(): never
    {
        $user = RoleMiddleware::requireEmployer();

        try {
            $service = new EmployerService();
            $data = $service->getDashboard((int) $user['id']);
        } catch (Throwable $e) {
            cb_log_error('employer_dashboard', 'Failed loading employer dashboard', ['error' => $e->getMessage()]);
            JsonResponse::error('Unable to load employer dashboard at this time', 503);
        }

        if ($data === null) {
            JsonResponse::error('Employer profile not found', 404);
        }

        JsonResponse::success($data, 'Employer dashboard retrieved successfully');
    }

    public function getProfile(): never
    {
        $user = RoleMiddleware::requireEmployer();

        try {
            $service = new EmployerService();
            $profile = $service->getEmployerProfile((int) $user['id']);
        } catch (Throwable $e) {
            cb_log_error('employer_profile', 'Failed retrieving employer profile', ['error' => $e->getMessage()]);
            JsonResponse::error('Unable to retrieve company profile at this time', 503);
        }

        if ($profile === null) {
            JsonResponse::error('Employer profile not found', 404);
        }

        JsonResponse::success($profile, 'Employer profile retrieved successfully');
    }

    public function updateProfile(array $params, array $body): never
    {
        $user = RoleMiddleware::requireEmployer();
        CsrfMiddleware::requireValidToken();

        $validation = EmployerValidator::validateProfileUpdate($body);
        if (!$validation['valid']) {
            JsonResponse::validationError($validation['errors']);
        }

        try {
            $service = new EmployerService();
            $updated = $service->updateEmployerProfile((int) $user['id'], $validation['data']);
        } catch (Throwable $e) {
            cb_log_error('employer_profile', 'Failed updating employer profile', ['error' => $e->getMessage()]);
            JsonResponse::error('Unable to update company profile at this time', 503);
        }

        JsonResponse::success($updated, 'Company profile updated successfully');
    }

    public function listJobs(): never
    {
        $user = RoleMiddleware::requireEmployer();
        $modFilter = isset($_GET['moderation_status']) ? strtolower(trim((string) $_GET['moderation_status'])) : null;

        try {
            $service = new EmployerService();
            $jobs = $service->listEmployerJobs((int) $user['id'], $modFilter !== '' ? $modFilter : null);
        } catch (Throwable $e) {
            cb_log_error('employer_jobs', 'Failed listing employer jobs', ['error' => $e->getMessage()]);
            JsonResponse::error('Unable to retrieve job listings at this time', 503);
        }

        if ($jobs === null) {
            JsonResponse::error('Employer profile not found', 404);
        }

        JsonResponse::list($jobs, 'Employer job listings retrieved successfully');
    }

    public function showJob(array $params): never
    {
        $user = RoleMiddleware::requireEmployer();
        $jobId = JobQueryValidator::parsePositiveId((string) ($params['id'] ?? ''));
        if ($jobId === null) {
            JsonResponse::error('Job listing not found', 404);
        }

        try {
            $service = new EmployerService();
            $job = $service->getOwnedJobById((int) $user['id'], $jobId);
        } catch (Throwable $e) {
            cb_log_error('employer_show_job', 'Failed retrieving employer job', ['error' => $e->getMessage()]);
            JsonResponse::error('Unable to retrieve job listing at this time', 503);
        }

        if ($job === null) {
            JsonResponse::error('Job listing not found', 404);
        }

        JsonResponse::success($job, 'Employer job listing retrieved successfully');
    }

    public function createJob(array $params, array $body): never
    {
        $user = RoleMiddleware::requireEmployer();
        CsrfMiddleware::requireValidToken();

        $validation = EmployerValidator::validateJobPayload($body);
        if (!$validation['valid']) {
            JsonResponse::validationError($validation['errors']);
        }

        try {
            $service = new EmployerService();
            $result = $service->createJob((int) $user['id'], $validation['data']);
        } catch (Throwable $e) {
            cb_log_error('employer_create_job', 'Failed creating employer job', ['error' => $e->getMessage()]);
            JsonResponse::error('Unable to create job listing at this time', 503);
        }

        if (!$result['ok']) {
            JsonResponse::error($result['message'], $result['status'], $result['errors'] ?? []);
        }

        JsonResponse::success($result['data'] ?? null, $result['message'], $result['status']);
    }

    public function updateJob(array $params, array $body): never
    {
        $user = RoleMiddleware::requireEmployer();
        CsrfMiddleware::requireValidToken();

        $jobId = JobQueryValidator::parsePositiveId((string) ($params['id'] ?? ''));
        if ($jobId === null) {
            JsonResponse::error('Job listing not found', 404);
        }

        $validation = EmployerValidator::validateJobPayload($body);
        if (!$validation['valid']) {
            JsonResponse::validationError($validation['errors']);
        }

        try {
            $service = new EmployerService();
            $result = $service->updateOwnedJob((int) $user['id'], $jobId, $validation['data']);
        } catch (Throwable $e) {
            cb_log_error('employer_update_job', 'Failed updating employer job', ['error' => $e->getMessage()]);
            JsonResponse::error('Unable to update job listing at this time', 503);
        }

        if (!$result['ok']) {
            JsonResponse::error($result['message'], $result['status'], $result['errors'] ?? []);
        }

        JsonResponse::success($result['data'] ?? null, $result['message'], $result['status']);
    }

    public function closeJob(array $params): never
    {
        $user = RoleMiddleware::requireEmployer();
        CsrfMiddleware::requireValidToken();

        $jobId = JobQueryValidator::parsePositiveId((string) ($params['id'] ?? ''));
        if ($jobId === null) {
            JsonResponse::error('Job listing not found', 404);
        }

        try {
            $service = new EmployerService();
            $result = $service->closeOwnedJob((int) $user['id'], $jobId);
        } catch (Throwable $e) {
            cb_log_error('employer_close_job', 'Failed closing employer job', ['error' => $e->getMessage()]);
            JsonResponse::error('Unable to close job listing at this time', 503);
        }

        if (!$result['ok']) {
            JsonResponse::error($result['message'], $result['status']);
        }

        JsonResponse::success($result['data'] ?? null, $result['message'], $result['status']);
    }

    public function listJobApplicants(array $params): never
    {
        $user = RoleMiddleware::requireEmployer();
        $jobId = JobQueryValidator::parsePositiveId((string) ($params['id'] ?? ''));
        if ($jobId === null) {
            JsonResponse::error('Job listing not found', 404);
        }

        try {
            $service = new EmployerService();
            $applicants = $service->listJobApplicants((int) $user['id'], $jobId);
        } catch (Throwable $e) {
            cb_log_error('employer_applicants', 'Failed listing job applicants', ['error' => $e->getMessage()]);
            JsonResponse::error('Unable to load job applicants at this time', 503);
        }

        if ($applicants === null) {
            JsonResponse::error('Job listing not found', 404);
        }

        JsonResponse::list($applicants, 'Job applicants retrieved successfully');
    }

    public function updateApplicationStatus(array $params, array $body): never
    {
        $user = RoleMiddleware::requireEmployer();
        CsrfMiddleware::requireValidToken();

        $appId = JobQueryValidator::parsePositiveId((string) ($params['id'] ?? ''));
        if ($appId === null) {
            JsonResponse::error('Application not found', 404);
        }

        $status = (string) ($body['status'] ?? '');
        $notes = isset($body['employer_notes']) && is_string($body['employer_notes'])
            ? $body['employer_notes']
            : null;

        try {
            $service = new EmployerService();
            $result = $service->updateApplicationStatus((int) $user['id'], $appId, $status, $notes);
        } catch (Throwable $e) {
            cb_log_error('employer_app_status', 'Failed updating application status', ['error' => $e->getMessage()]);
            JsonResponse::error('Unable to update application status at this time', 503);
        }

        if (!$result['ok']) {
            JsonResponse::error($result['message'], $result['status'], $result['errors'] ?? []);
        }

        JsonResponse::success($result['data'] ?? null, $result['message'], $result['status']);
    }

    public function downloadApplicantResume(array $params): never
    {
        $user = RoleMiddleware::requireEmployer();
        $appId = JobQueryValidator::parsePositiveId((string) ($params['id'] ?? ''));
        if ($appId === null) {
            JsonResponse::error('Resume not found', 404);
        }

        try {
            $service = new EmployerService();
            $file = $service->getApplicantResumeFile((int) $user['id'], $appId);
        } catch (Throwable $e) {
            cb_log_error('employer_resume_dl', 'Failed downloading applicant resume', ['error' => $e->getMessage()]);
            JsonResponse::error('Unable to retrieve applicant resume at this time', 503);
        }

        if ($file === null) {
            JsonResponse::error('Resume not found', 404);
        }

        $safeFilename = str_replace(['"', "\r", "\n"], '', $file['original_filename']);
        header('Content-Type: ' . $file['mime_type']);
        header('Content-Length: ' . $file['file_size']);
        header('Content-Disposition: attachment; filename="' . $safeFilename . '"');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store, max-age=0');

        readfile($file['absolute_path']);
        exit;
    }

    public function downloadApplicantAchievementFile(array $params): never
    {
        $user = RoleMiddleware::requireEmployer();
        $appId = JobQueryValidator::parsePositiveId((string) ($params['id'] ?? ''));
        $filename = (string) ($params['filename'] ?? '');
        if ($appId === null || $filename === '') {
            JsonResponse::error('Achievement file not found', 404);
        }

        try {
            $service = new EmployerService();
            $file = $service->getApplicantAchievementFile((int) $user['id'], $appId, $filename);
        } catch (Throwable $e) {
            cb_log_error('employer_ach_dl', 'Failed downloading applicant achievement file', ['error' => $e->getMessage()]);
            JsonResponse::error('Unable to retrieve achievement file at this time', 503);
        }

        if ($file === null) {
            JsonResponse::error('Achievement file not found', 404);
        }

        $safeFilename = str_replace(['"', "\r", "\n"], '', $file['original_filename']);
        header('Content-Type: ' . $file['mime_type']);
        header('Content-Length: ' . $file['file_size']);
        header('Content-Disposition: attachment; filename="' . $safeFilename . '"');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store, max-age=0');

        readfile($file['absolute_path']);
        exit;
    }

    public function getInterviewChat(array $params): never
    {
        $user = RoleMiddleware::requireEmployer();
        $appId = JobQueryValidator::parsePositiveId((string) ($params['id'] ?? ''));
        if ($appId === null) {
            JsonResponse::error('Application not found', 404);
        }

        try {
            $chat = new InterviewChatService();
            $thread = $chat->getThreadForEmployer((int) $user['id'], $appId);
        } catch (Throwable $e) {
            cb_log_error('employer_chat_get', 'Failed loading interview chat', ['error' => $e->getMessage()]);
            JsonResponse::error('Unable to load interview chat at this time', 503);
        }

        if ($thread === null) {
            JsonResponse::error('Application not found', 404);
        }

        JsonResponse::success($thread, 'Interview chat retrieved successfully');
    }

    public function sendInterviewMessage(array $params, array $body): never
    {
        $user = RoleMiddleware::requireEmployer();
        CsrfMiddleware::requireValidToken();

        $appId = JobQueryValidator::parsePositiveId((string) ($params['id'] ?? ''));
        if ($appId === null) {
            JsonResponse::error('Application not found', 404);
        }

        $message = is_string($body['message'] ?? null) ? $body['message'] : '';

        try {
            $chat = new InterviewChatService();
            $result = $chat->sendMessageAsEmployer((int) $user['id'], $appId, $message);
        } catch (Throwable $e) {
            cb_log_error('employer_chat_send', 'Failed sending interview message', ['error' => $e->getMessage()]);
            JsonResponse::error('Unable to send interview message at this time', 503);
        }

        if (!$result['ok']) {
            JsonResponse::error($result['message'], $result['status'], $result['errors'] ?? []);
        }

        JsonResponse::success($result['data'] ?? null, $result['message'], $result['status']);
    }
}
