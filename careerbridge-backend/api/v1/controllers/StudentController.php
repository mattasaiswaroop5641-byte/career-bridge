<?php
/**
 * CareerBridge - Student Controller
 * Phase D: Profile, private resumes, job applications, saved jobs, and student dashboard.
 * Enforces student role, CSRF protection on mutations, and strict user ownership.
 */

declare(strict_types=1);

namespace CareerBridge\Controllers;

use CareerBridge\Middleware\CsrfMiddleware;
use CareerBridge\Middleware\RoleMiddleware;
use CareerBridge\Responses\JsonResponse;
use CareerBridge\Services\ApplicationService;
use CareerBridge\Services\InterviewChatService;
use CareerBridge\Services\ResumeService;
use CareerBridge\Services\StudentService;
use CareerBridge\Validators\JobQueryValidator;
use CareerBridge\Validators\StudentValidator;
use Throwable;

final class StudentController
{
    public function dashboard(): never
    {
        $user = RoleMiddleware::requireStudent();

        try {
            $service = new StudentService();
            $data = $service->getDashboard((int) $user['id']);
        } catch (Throwable $e) {
            cb_log_error('student_dashboard', 'Failed loading student dashboard', ['error' => $e->getMessage()]);
            JsonResponse::error('Unable to load student dashboard at this time', 503);
        }

        JsonResponse::success($data, 'Student dashboard retrieved successfully');
    }

    public function getProfile(): never
    {
        $user = RoleMiddleware::requireStudent();

        try {
            $service = new StudentService();
            $profile = $service->getProfile((int) $user['id']);
        } catch (Throwable $e) {
            cb_log_error('student_profile', 'Failed retrieving student profile', ['error' => $e->getMessage()]);
            JsonResponse::error('Unable to retrieve profile at this time', 503);
        }

        if ($profile === null) {
            JsonResponse::error('Student profile not found', 404);
        }

        JsonResponse::success($profile, 'Student profile retrieved successfully');
    }

    public function updateProfile(array $params, array $body): never
    {
        $user = RoleMiddleware::requireStudent();
        CsrfMiddleware::requireValidToken();

        $validation = StudentValidator::validateProfileUpdate($body);
        if (!$validation['valid']) {
            JsonResponse::validationError($validation['errors']);
        }

        try {
            $service = new StudentService();
            $updated = $service->updateProfile((int) $user['id'], $validation['data']);
        } catch (Throwable $e) {
            cb_log_error('student_profile', 'Failed updating student profile', ['error' => $e->getMessage()]);
            JsonResponse::error('Unable to update profile at this time', 503);
        }

        JsonResponse::success($updated, 'Student profile updated successfully');
    }

    public function listResumes(): never
    {
        $user = RoleMiddleware::requireStudent();

        try {
            $service = new ResumeService();
            $resumes = $service->listByUser((int) $user['id']);
        } catch (Throwable $e) {
            cb_log_error('student_resumes', 'Failed listing resumes', ['error' => $e->getMessage()]);
            JsonResponse::error('Unable to retrieve resumes at this time', 503);
        }

        JsonResponse::list($resumes, 'Resumes retrieved successfully');
    }

    public function uploadResume(): never
    {
        $user = RoleMiddleware::requireStudent();
        CsrfMiddleware::requireValidToken();

        if (!isset($_FILES['resume']) || !is_array($_FILES['resume'])) {
            JsonResponse::validationError(['resume' => ['Please select a PDF or DOCX resume file to upload.']]);
        }

        $makePrimary = filter_var($_POST['is_primary'] ?? 'true', FILTER_VALIDATE_BOOLEAN);

        try {
            $service = new ResumeService();
            $result = $service->upload((int) $user['id'], $_FILES['resume'], $makePrimary, true);
        } catch (Throwable $e) {
            cb_log_error('student_resume_upload', 'Resume upload failed', ['error' => $e->getMessage()]);
            JsonResponse::error('Unable to upload resume at this time', 503);
        }

        if (!$result['ok']) {
            JsonResponse::error($result['message'], $result['status'], $result['errors'] ?? []);
        }

        JsonResponse::success($result['data'] ?? null, $result['message'], $result['status']);
    }

    public function downloadResume(array $params): never
    {
        $user = RoleMiddleware::requireStudent();
        $resumeId = JobQueryValidator::parsePositiveId((string) ($params['id'] ?? ''));
        if ($resumeId === null) {
            JsonResponse::error('Resume not found', 404);
        }

        $service = new ResumeService();
        $file = $service->getOwnedResumeFile((int) $user['id'], $resumeId);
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

    public function deleteResume(array $params): never
    {
        $user = RoleMiddleware::requireStudent();
        CsrfMiddleware::requireValidToken();

        $resumeId = JobQueryValidator::parsePositiveId((string) ($params['id'] ?? ''));
        if ($resumeId === null) {
            JsonResponse::error('Resume not found', 404);
        }

        try {
            $service = new ResumeService();
            $deleted = $service->deleteOwned((int) $user['id'], $resumeId);
        } catch (Throwable $e) {
            cb_log_error('student_resume_delete', 'Failed deleting resume', ['error' => $e->getMessage()]);
            JsonResponse::error('Unable to delete resume at this time', 503);
        }

        if (!$deleted) {
            JsonResponse::error('Resume not found', 404);
        }

        JsonResponse::success(null, 'Resume deleted successfully');
    }

    public function scoreResume(array $params): never
    {
        $user = RoleMiddleware::requireStudent();
        $resumeId = JobQueryValidator::parsePositiveId((string) ($params['id'] ?? ''));
        if ($resumeId === null) {
            JsonResponse::error('Resume not found', 404);
        }

        $jobId = null;
        if (isset($_GET['job_id']) && trim((string) $_GET['job_id']) !== '') {
            $jobId = JobQueryValidator::parsePositiveId((string) $_GET['job_id']);
            if ($jobId === null) {
                JsonResponse::error('Invalid job ID', 422);
            }
        }

        try {
            $service = new ApplicationService();
            $result = $service->previewResumeScore((int) $user['id'], $resumeId, $jobId);
        } catch (Throwable $e) {
            cb_log_error('student_resume_score', 'Failed scoring resume', ['error' => $e->getMessage()]);
            JsonResponse::error('Unable to score resume at this time', 503);
        }

        if (!$result['ok']) {
            JsonResponse::error($result['message'], $result['status']);
        }

        JsonResponse::success($result['data'] ?? null, $result['message'], $result['status']);
    }

    public function applyToJob(array $params, array $body): never
    {
        $user = RoleMiddleware::requireStudent();
        CsrfMiddleware::requireValidToken();

        $jobId = JobQueryValidator::parsePositiveId((string) ($params['id'] ?? ''));
        if ($jobId === null) {
            JsonResponse::error('Job not found', 404);
        }

        $validation = StudentValidator::validateApplication($body);
        if (!$validation['valid']) {
            JsonResponse::validationError($validation['errors']);
        }

        try {
            $service = new ApplicationService();
            $result = $service->applyToJob(
                (int) $user['id'],
                $jobId,
                $validation['data']['resume_id'],
                $validation['data']['cover_letter']
            );
        } catch (Throwable $e) {
            cb_log_error('student_apply', 'Failed submitting application', ['error' => $e->getMessage()]);
            JsonResponse::error('Unable to submit application at this time', 503);
        }

        if (!$result['ok']) {
            JsonResponse::error($result['message'], $result['status'], $result['errors'] ?? []);
        }

        JsonResponse::success($result['data'] ?? null, $result['message'], $result['status']);
    }

    public function listApplications(): never
    {
        $user = RoleMiddleware::requireStudent();
        $status = isset($_GET['status']) ? strtolower(trim((string) $_GET['status'])) : null;

        try {
            $service = new ApplicationService();
            $items = $service->getStudentApplications((int) $user['id'], $status !== '' ? $status : null);
        } catch (Throwable $e) {
            cb_log_error('student_applications', 'Failed listing applications', ['error' => $e->getMessage()]);
            JsonResponse::error('Unable to retrieve applications at this time', 503);
        }

        JsonResponse::list($items, 'Applications retrieved successfully');
    }

    public function showApplication(array $params): never
    {
        $user = RoleMiddleware::requireStudent();
        $appId = JobQueryValidator::parsePositiveId((string) ($params['id'] ?? ''));
        if ($appId === null) {
            JsonResponse::error('Application not found', 404);
        }

        try {
            $service = new ApplicationService();
            $application = $service->getStudentApplicationById((int) $user['id'], $appId);
        } catch (Throwable $e) {
            cb_log_error('student_application_detail', 'Failed retrieving application', ['error' => $e->getMessage()]);
            JsonResponse::error('Unable to retrieve application details at this time', 503);
        }

        if ($application === null) {
            JsonResponse::error('Application not found', 404);
        }

        JsonResponse::success($application, 'Application retrieved successfully');
    }

    public function listSavedJobs(): never
    {
        $user = RoleMiddleware::requireStudent();

        try {
            $service = new StudentService();
            $items = $service->getSavedJobs((int) $user['id']);
        } catch (Throwable $e) {
            cb_log_error('student_saved_jobs', 'Failed retrieving saved jobs', ['error' => $e->getMessage()]);
            JsonResponse::error('Unable to retrieve saved jobs at this time', 503);
        }

        JsonResponse::list($items, 'Saved jobs retrieved successfully');
    }

    public function saveJob(array $params): never
    {
        $user = RoleMiddleware::requireStudent();
        CsrfMiddleware::requireValidToken();

        $jobId = JobQueryValidator::parsePositiveId((string) ($params['id'] ?? ''));
        if ($jobId === null) {
            JsonResponse::error('Job not found', 404);
        }

        try {
            $service = new StudentService();
            $result = $service->saveJob((int) $user['id'], $jobId);
        } catch (Throwable $e) {
            cb_log_error('student_save_job', 'Failed saving job', ['error' => $e->getMessage()]);
            JsonResponse::error('Unable to save job at this time', 503);
        }

        if (!$result['ok']) {
            JsonResponse::error($result['message'], $result['status']);
        }

        JsonResponse::success(null, $result['message'], $result['status']);
    }

    public function unsaveJob(array $params): never
    {
        $user = RoleMiddleware::requireStudent();
        CsrfMiddleware::requireValidToken();

        $jobId = JobQueryValidator::parsePositiveId((string) ($params['id'] ?? ''));
        if ($jobId === null) {
            JsonResponse::error('Job not found', 404);
        }

        try {
            $service = new StudentService();
            $removed = $service->unsaveJob((int) $user['id'], $jobId);
        } catch (Throwable $e) {
            cb_log_error('student_unsave_job', 'Failed unsaving job', ['error' => $e->getMessage()]);
            JsonResponse::error('Unable to remove saved job at this time', 503);
        }

        if (!$removed) {
            JsonResponse::error('Saved job not found', 404);
        }

        JsonResponse::success(null, 'Job removed from saved list');
    }

    public function uploadAchievementFile(): never
    {
        $user = RoleMiddleware::requireStudent();
        CsrfMiddleware::requireValidToken();

        if (!isset($_FILES['file']) || !is_array($_FILES['file'])) {
            JsonResponse::validationError(['file' => ['Please select a certificate or achievement file (PDF, DOCX, PNG, JPG, TXT).']]);
        }

        try {
            $service = new StudentService();
            $result = $service->uploadAchievementFile((int) $user['id'], $_FILES['file'], true);
        } catch (Throwable $e) {
            cb_log_error('student_achievement_upload', 'Achievement file upload failed', ['error' => $e->getMessage()]);
            JsonResponse::error('Unable to upload achievement file at this time', 503);
        }

        if (!$result['ok']) {
            JsonResponse::error($result['message'], $result['status'], $result['errors'] ?? []);
        }

        JsonResponse::success($result['data'] ?? null, $result['message'], $result['status']);
    }

    public function downloadAchievementFile(array $params): never
    {
        $user = RoleMiddleware::requireStudent();
        $filename = (string) ($params['filename'] ?? '');

        $service = new StudentService();
        $file = $service->getOwnedAchievementFile((int) $user['id'], $filename);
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
        $user = RoleMiddleware::requireStudent();
        $appId = JobQueryValidator::parsePositiveId((string) ($params['id'] ?? ''));
        if ($appId === null) {
            JsonResponse::error('Application not found', 404);
        }

        try {
            $chat = new InterviewChatService();
            $thread = $chat->getThreadForStudent((int) $user['id'], $appId);
        } catch (Throwable $e) {
            cb_log_error('student_chat_get', 'Failed loading interview chat', ['error' => $e->getMessage()]);
            JsonResponse::error('Unable to load interview chat at this time', 503);
        }

        if ($thread === null) {
            JsonResponse::error('Application not found', 404);
        }

        JsonResponse::success($thread, 'Interview chat retrieved successfully');
    }

    public function sendInterviewMessage(array $params, array $body): never
    {
        $user = RoleMiddleware::requireStudent();
        CsrfMiddleware::requireValidToken();

        $appId = JobQueryValidator::parsePositiveId((string) ($params['id'] ?? ''));
        if ($appId === null) {
            JsonResponse::error('Application not found', 404);
        }

        $message = is_string($body['message'] ?? null) ? $body['message'] : '';

        try {
            $chat = new InterviewChatService();
            $result = $chat->sendMessageAsStudent((int) $user['id'], $appId, $message);
        } catch (Throwable $e) {
            cb_log_error('student_chat_send', 'Failed sending interview message', ['error' => $e->getMessage()]);
            JsonResponse::error('Unable to send interview message at this time', 503);
        }

        if (!$result['ok']) {
            JsonResponse::error($result['message'], $result['status'], $result['errors'] ?? []);
        }

        JsonResponse::success($result['data'] ?? null, $result['message'], $result['status']);
    }
}
