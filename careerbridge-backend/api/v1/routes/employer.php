<?php
/**
 * CareerBridge - Employer Job Management Routes
 */

declare(strict_types=1);

use CareerBridge\Controllers\EmployerController;
use CareerBridge\Routes\Router;

return static function (Router $router): void {
    $controller = new EmployerController();

    $router->get('/employer/dashboard', static fn (): never => $controller->dashboard());
    $router->get('/employer/profile', static fn (): never => $controller->getProfile());
    $router->put('/employer/profile', static fn (array $params, array $body): never => $controller->updateProfile($params, $body));

    $router->get('/employer/jobs', static fn (): never => $controller->listJobs());
    $router->post('/employer/jobs', static fn (array $params, array $body): never => $controller->createJob($params, $body));
    $router->get('/employer/jobs/{id}', static fn (array $params): never => $controller->showJob($params));
    $router->put('/employer/jobs/{id}', static fn (array $params, array $body): never => $controller->updateJob($params, $body));
    $router->patch('/employer/jobs/{id}/close', static fn (array $params): never => $controller->closeJob($params));

    $router->get('/employer/jobs/{id}/applicants', static fn (array $params): never => $controller->listJobApplicants($params));
    $router->patch('/employer/applications/{id}/status', static fn (array $params, array $body): never => $controller->updateApplicationStatus($params, $body));
    $router->get('/employer/applications/{id}/resume', static fn (array $params): never => $controller->downloadApplicantResume($params));
    $router->get('/employer/applications/{id}/achievement-file/{filename}', static fn (array $params): never => $controller->downloadApplicantAchievementFile($params));
    $router->get('/employer/applications/{id}/interview-chat', static fn (array $params): never => $controller->getInterviewChat($params));
    $router->post('/employer/applications/{id}/interview-chat', static fn (array $params, array $body): never => $controller->sendInterviewMessage($params, $body));
};
