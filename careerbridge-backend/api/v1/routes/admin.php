<?php
/**
 * CareerBridge - Administrator Moderation Routes
 */

declare(strict_types=1);

use CareerBridge\Controllers\AdminController;
use CareerBridge\Routes\Router;

return static function (Router $router): void {
    $controller = new AdminController();

    $router->get('/admin/dashboard', static fn (): never => $controller->dashboard());
    $router->get('/admin/jobs', static fn (): never => $controller->listJobs());
    $router->get('/admin/jobs/{id}', static fn (array $params): never => $controller->showJob($params));
    $router->patch('/admin/jobs/{id}/moderation', static fn (array $params, array $body): never => $controller->moderateJob($params, $body));
};
