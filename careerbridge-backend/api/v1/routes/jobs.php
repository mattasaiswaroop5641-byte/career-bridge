<?php
/**
 * CareerBridge - Public Job Routes
 * Note: /jobs/featured must be registered before /jobs/{id}.
 */

declare(strict_types=1);

use CareerBridge\Controllers\JobController;
use CareerBridge\Routes\Router;

return static function (Router $router): void {
    $controller = new JobController();

    $router->get('/jobs', static fn (): never => $controller->index());
    $router->get('/jobs/featured', static fn (): never => $controller->featured());
    $router->get('/jobs/{id}', static fn (array $params): never => $controller->show($params));
};
