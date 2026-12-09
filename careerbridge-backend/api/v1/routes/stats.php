<?php
/**
 * CareerBridge - Public Statistics Routes
 */

declare(strict_types=1);

use CareerBridge\Controllers\StatsController;
use CareerBridge\Routes\Router;

return static function (Router $router): void {
    $controller = new StatsController();

    $router->get('/stats', static fn (): never => $controller->index());
};
