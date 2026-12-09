<?php
/**
 * CareerBridge - Role-Based Authorization Middleware
 * Phase 3: Enforces student, employer, and admin permissions using server-side session/DB roles.
 */

declare(strict_types=1);

namespace CareerBridge\Middleware;

use CareerBridge\Responses\JsonResponse;

final class RoleMiddleware
{
    /**
     * Pure authorization check for unit testing and middleware reuse.
     *
     * @param array<string, mixed>|null $user
     * @param array<int, string> $allowedRoles
     * @return array{allowed: bool, status: int, message: string}
     */
    public static function evaluateAccess(?array $user, array $allowedRoles): array
    {
        if ($user === null || empty($user['role'])) {
            return [
                'allowed' => false,
                'status' => 401,
                'message' => 'Authentication required',
            ];
        }

        $role = strtolower((string) $user['role']);
        $normalizedAllowed = array_map('strtolower', $allowedRoles);

        if (!in_array($role, $normalizedAllowed, true)) {
            return [
                'allowed' => false,
                'status' => 403,
                'message' => 'Insufficient permissions',
            ];
        }

        return [
            'allowed' => true,
            'status' => 200,
            'message' => 'Authorized',
        ];
    }

    /**
     * Require authenticated user possessing one of the permitted roles.
     *
     * @param string|array<int, string> $allowedRoles
     */
    public static function requireRole(string|array $allowedRoles): array
    {
        $user = AuthMiddleware::requireAuth();
        $roles = is_array($allowedRoles) ? $allowedRoles : [$allowedRoles];

        $decision = self::evaluateAccess($user, $roles);
        if (!$decision['allowed']) {
            JsonResponse::error($decision['message'], $decision['status']);
        }

        return $user;
    }

    public static function requireStudent(): array
    {
        return self::requireRole('student');
    }

    public static function requireEmployer(): array
    {
        return self::requireRole('employer');
    }

    public static function requireAdmin(): array
    {
        return self::requireRole('admin');
    }
}
