<?php
/**
 * CareerBridge - Student / Job Seeker Routes
 * Phase D: Profile, private resume management, job applications, saved jobs, and dashboard.
 */

declare(strict_types=1);

use CareerBridge\Controllers\StudentController;
use CareerBridge\Routes\Router;

return static function (Router $router): void {
    $controller = new StudentController();

    $router->get('/student/dashboard', static fn (): never => $controller->dashboard());

    $router->get('/student/profile', static fn (): never => $controller->getProfile());
    $router->put('/student/profile', static fn (array $params, array $body): never => $controller->updateProfile($params, $body));
    $router->post('/student/achievements/file', static fn (): never => $controller->uploadAchievementFile());
    $router->get('/student/achievements/file/{filename}', static fn (array $params): never => $controller->downloadAchievementFile($params));

    $router->post('/student/resume', static fn (): never => $controller->uploadResume());
    $router->get('/student/resumes', static fn (): never => $controller->listResumes());
    $router->get('/student/resume/{id}/download', static fn (array $params): never => $controller->downloadResume($params));
    $router->get('/student/resume/{id}/score', static fn (array $params): never => $controller->scoreResume($params));
    $router->delete('/student/resume/{id}', static fn (array $params): never => $controller->deleteResume($params));

    $router->post('/jobs/{id}/apply', static fn (array $params, array $body): never => $controller->applyToJob($params, $body));
    $router->get('/student/applications', static fn (): never => $controller->listApplications());
    $router->get('/student/applications/{id}', static fn (array $params): never => $controller->showApplication($params));
    $router->get('/student/applications/{id}/interview-chat', static fn (array $params): never => $controller->getInterviewChat($params));
    $router->post('/student/applications/{id}/interview-chat', static fn (array $params, array $body): never => $controller->sendInterviewMessage($params, $body));

    $router->get('/student/saved-jobs', static fn (): never => $controller->listSavedJobs());
    $router->post('/jobs/{id}/save', static fn (array $params): never => $controller->saveJob($params));
    $router->delete('/jobs/{id}/save', static fn (array $params): never => $controller->unsaveJob($params));
};
