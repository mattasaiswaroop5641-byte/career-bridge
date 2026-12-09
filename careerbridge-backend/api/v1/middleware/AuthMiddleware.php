<?php
/**
 * CareerBridge - Authentication Middleware
 * Phase 3: Verifies server-side PHP session and active user record in MySQL.
 */

declare(strict_types=1);

namespace CareerBridge\Middleware;

use CareerBridge\Responses\JsonResponse;
use PDO;
use Throwable;

final class AuthMiddleware
{
    /**
     * Attempt to load the currently authenticated user from server-side session.
     * Returns null when unauthenticated or account is inactive.
     */
    public static function currentUser(): ?array
    {
        CsrfMiddleware::ensureSession();

        $userId = $_SESSION['auth_user_id'] ?? null;
        if (!is_int($userId) && !(is_string($userId) && ctype_digit($userId))) {
            return null;
        }

        $numericId = (int) $userId;
        if ($numericId <= 0) {
            return null;
        }

        try {
            $pdo = cb_db();
            $stmt = $pdo->prepare(
                'SELECT id, name, email, role, is_active, email_verified_at, last_login_at, created_at
                 FROM users
                 WHERE id = :id
                 LIMIT 1'
            );
            $stmt->execute([':id' => $numericId]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$user || (int) $user['is_active'] !== 1) {
                self::clearSessionState();
                return null;
            }

            // Keep session role synchronized with database truth (never trust frontend)
            $_SESSION['auth_role'] = (string) $user['role'];

            return [
                'id' => (int) $user['id'],
                'name' => (string) $user['name'],
                'email' => (string) $user['email'],
                'role' => (string) $user['role'],
                'is_active' => (int) $user['is_active'],
                'email_verified_at' => $user['email_verified_at'],
                'last_login_at' => $user['last_login_at'],
                'created_at' => $user['created_at'],
            ];
        } catch (Throwable $e) {
            cb_log_error('auth_middleware', 'Failed to validate authenticated session user', [
                'error' => $e->getMessage(),
            ]);
            return null;
        }
    }

    /**
     * Require a valid authenticated user session or terminate with HTTP 401.
     */
    public static function requireAuth(): array
    {
        $user = self::currentUser();
        if ($user === null) {
            JsonResponse::error('Authentication required', 401);
        }

        return $user;
    }

    /**
     * Clear auth keys from session state when an account is missing or deactivated.
     */
    public static function clearSessionState(): void
    {
        unset($_SESSION['auth_user_id'], $_SESSION['auth_role'], $_SESSION['auth_logged_in_at']);
    }
}
