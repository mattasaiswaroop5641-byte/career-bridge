<?php
/**
 * CareerBridge - Authentication Controller
 * Phase 3: Handles /auth/csrf, /auth/register, /auth/login, /auth/me, /auth/logout,
 * /auth/forgot-password, and /auth/reset-password.
 */

declare(strict_types=1);

namespace CareerBridge\Controllers;

use CareerBridge\Middleware\AuthMiddleware;
use CareerBridge\Middleware\CsrfMiddleware;
use CareerBridge\Responses\JsonResponse;
use CareerBridge\Services\AuthService;
use CareerBridge\Validators\AuthValidator;

final class AuthController
{
    public function csrf(): never
    {
        $token = CsrfMiddleware::getToken();
        JsonResponse::success([
            'csrf_token' => $token,
            'header_name' => (string) cb_config('csrf.header_name', 'X-CSRF-Token'),
        ], 'CSRF token issued successfully');
    }

    public function register(array $params, array $body): never
    {
        $validation = AuthValidator::validateRegister($body);
        if (!$validation['valid']) {
            JsonResponse::validationError($validation['errors']);
        }

        $service = new AuthService();
        $result = $service->register($validation['data']);

        if (!$result['ok']) {
            JsonResponse::error(
                $result['message'],
                $result['status'],
                $result['errors'] ?? []
            );
        }

        JsonResponse::success($result['data'] ?? null, $result['message'], $result['status']);
    }

    public function login(array $params, array $body): never
    {
        $validation = AuthValidator::validateLogin($body);
        if (!$validation['valid']) {
            JsonResponse::validationError($validation['errors']);
        }

        $service = new AuthService();
        $result = $service->login(
            $validation['data']['email'],
            $validation['data']['password'],
            cb_client_ip()
        );

        if (!$result['ok']) {
            JsonResponse::error($result['message'], $result['status']);
        }

        JsonResponse::success($result['data'] ?? null, $result['message'], $result['status']);
    }

    public function me(): never
    {
        $user = AuthMiddleware::requireAuth();
        $service = new AuthService();
        $hydrated = $service->getUserWithProfile((int) $user['id']);

        if ($hydrated === null) {
            JsonResponse::error('Authentication required', 401);
        }

        JsonResponse::success([
            'user' => $hydrated,
            'csrf_token' => CsrfMiddleware::getToken(),
        ], 'Authenticated user retrieved successfully');
    }

    public function logout(): never
    {
        AuthMiddleware::requireAuth();
        CsrfMiddleware::requireValidToken();

        $service = new AuthService();
        $service->logout();

        JsonResponse::success(null, 'Logged out successfully');
    }

    public function forgotPassword(array $params, array $body): never
    {
        $validation = AuthValidator::validateForgotPassword($body);
        if (!$validation['valid']) {
            JsonResponse::validationError($validation['errors']);
        }

        $service = new AuthService();
        $result = $service->requestPasswordReset($validation['data']['email']);

        JsonResponse::success($result['data'], $result['message'], $result['status']);
    }

    public function resetPassword(array $params, array $body): never
    {
        $validation = AuthValidator::validateResetPassword($body);
        if (!$validation['valid']) {
            JsonResponse::validationError($validation['errors']);
        }

        $service = new AuthService();
        $result = $service->resetPassword(
            $validation['data']['token'],
            $validation['data']['password']
        );

        if (!$result['ok']) {
            JsonResponse::error($result['message'], $result['status']);
        }

        JsonResponse::success(null, $result['message'], $result['status']);
    }
}
