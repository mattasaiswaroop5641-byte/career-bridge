<?php
/**
 * CareerBridge - Public Category Routes
 */

declare(strict_types=1);

use CareerBridge\Controllers\CategoryController;
use CareerBridge\Routes\Router;

return static function (Router $router): void {
    $controller = new CategoryController();

    $router->get('/categories', static fn (): never => $controller->index());
};
