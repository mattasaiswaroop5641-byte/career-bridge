<?php
/**
 * CareerBridge - CSRF & Secure Session Foundation
 * Phase 2: Secure PHP session initialization, token generation, retrieval, and verification.
 */

declare(strict_types=1);

namespace CareerBridge\Middleware;

use CareerBridge\Responses\JsonResponse;

final class CsrfMiddleware
{
    private const SESSION_KEY = 'csrf_token';
    private const SESSION_TIME_KEY = 'csrf_token_created_at';

    /**
     * Initialize PHP session with HttpOnly, SameSite, and Secure (when HTTPS) flags.
     */
    public static function ensureSession(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        $sessionName = (string) cb_config('session.name', 'CB_SESSION');
        $lifetime = (int) cb_config('session.lifetime', 7200);
        $path = (string) cb_config('session.path', '/');
        $domain = (string) cb_config('session.domain', '');
        $secure = (bool) cb_config('session.secure', false) || cb_is_https();
        $httponly = (bool) cb_config('session.httponly', true);
        $samesite = (string) cb_config('session.samesite', 'Lax');

        // SameSite=None requires Secure=true per modern browser rules
        if (strcasecmp($samesite, 'None') === 0 && !$secure) {
            $samesite = 'Lax';
        }

        if (!headers_sent()) {
            ini_set('session.use_strict_mode', '1');
            ini_set('session.use_only_cookies', '1');
            ini_set('session.gc_maxlifetime', (string) $lifetime);

            session_name($sessionName);
            session_set_cookie_params([
                'lifetime' => 0,
                'path' => $path,
                'domain' => $domain,
                'secure' => $secure,
                'httponly' => $httponly,
                'samesite' => $samesite,
            ]);
        }

        session_start();
    }

    /**
     * Generate and store a cryptographically secure CSRF token in the active session.
     */
    public static function generateToken(): string
    {
        self::ensureSession();

        $token = bin2hex(random_bytes(32));
        $_SESSION[self::SESSION_KEY] = $token;
        $_SESSION[self::SESSION_TIME_KEY] = time();

        return $token;
    }

    /**
     * Retrieve the current session CSRF token, creating one if absent or expired.
     */
    public static function getToken(): string
    {
        self::ensureSession();

        $ttl = (int) cb_config('csrf.token_ttl', 7200);
        $token = $_SESSION[self::SESSION_KEY] ?? null;
        $createdAt = (int) ($_SESSION[self::SESSION_TIME_KEY] ?? 0);

        if (!is_string($token) || $token === '' || ($createdAt > 0 && (time() - $createdAt) > $ttl)) {
            return self::generateToken();
        }

        return $token;
    }

    /**
     * Constant-time validation of a provided CSRF token against the session token.
     */
    public static function validateToken(?string $providedToken): bool
    {
        self::ensureSession();

        $sessionToken = $_SESSION[self::SESSION_KEY] ?? '';
        if (!is_string($sessionToken) || $sessionToken === '' || !is_string($providedToken) || $providedToken === '') {
            return false;
        }

        return hash_equals($sessionToken, trim($providedToken));
    }

    /**
     * Extract CSRF token from request headers or POST body.
     */
    public static function extractTokenFromRequest(): ?string
    {
        $serverHeader = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
        if (is_string($serverHeader) && trim($serverHeader) !== '') {
            return trim($serverHeader);
        }

        if (function_exists('getallheaders')) {
            foreach (getallheaders() as $name => $value) {
                if (strcasecmp((string) $name, 'X-CSRF-Token') === 0 && is_string($value)) {
                    return trim($value);
                }
            }
        }

        return null;
    }

    /**
     * Enforce valid CSRF token on state-changing requests (used in Phase 3+).
     */
    public static function requireValidToken(): void
    {
        $provided = self::extractTokenFromRequest();
        if (!self::validateToken($provided)) {
            JsonResponse::error('Invalid or missing CSRF token', 403);
        }
    }
}
