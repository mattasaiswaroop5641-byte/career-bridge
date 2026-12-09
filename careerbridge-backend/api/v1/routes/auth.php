<?php
/**
 * CareerBridge - Authentication Routes
 * Phase 3: /auth/csrf, /auth/register, /auth/login, /auth/me, /auth/logout,
 * /auth/forgot-password, and /auth/reset-password.
 */

declare(strict_types=1);

use CareerBridge\Controllers\AuthController;
use CareerBridge\Routes\Router;

return static function (Router $router): void {
    $controller = new AuthController();

    $router->get('/auth/csrf', static fn (): never => $controller->csrf());
    $router->post('/auth/register', static fn (array $params, array $body): never => $controller->register($params, $body));
    $router->post('/auth/login', static fn (array $params, array $body): never => $controller->login($params, $body));
    $router->get('/auth/me', static fn (): never => $controller->me());
    $router->post('/auth/logout', static fn (): never => $controller->logout());
    $router->post('/auth/forgot-password', static fn (array $params, array $body): never => $controller->forgotPassword($params, $body));
    $router->post('/auth/reset-password', static fn (array $params, array $body): never => $controller->resetPassword($params, $body));
};
