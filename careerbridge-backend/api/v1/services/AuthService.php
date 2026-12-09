<?php
/**
 * CareerBridge - Authentication & Session Service
 * Phase 3: Registration, login, rate-limiting, session regeneration, profile hydration,
 * logout, and password resets using PDO transactions and prepared statements.
 */

declare(strict_types=1);

namespace CareerBridge\Services;

use CareerBridge\Middleware\AuthMiddleware;
use CareerBridge\Middleware\CsrfMiddleware;
use PDO;
use PDOException;
use RuntimeException;

final class AuthService
{
    private PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? cb_db();
    }

    /**
     * Register a student or employer account inside a database transaction.
     *
     * @return array{ok: bool, status: int, message: string, data?: array<string, mixed>}
     */
    public function register(array $data): array
    {
        $email = (string) $data['email'];
        $role = (string) $data['role'];

        if (!in_array($role, ['student', 'employer'], true)) {
            return [
                'ok' => false,
                'status' => 422,
                'message' => 'Validation failed',
                'errors' => ['role' => ['Role must be either student or employer.']],
            ];
        }

        // Check existing email before transaction
        $existsStmt = $this->pdo->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
        $existsStmt->execute([':email' => $email]);
        if ($existsStmt->fetchColumn() !== false) {
            return [
                'ok' => false,
                'status' => 409,
                'message' => 'An account with this email already exists',
                'errors' => ['email' => ['Email address is already registered.']],
            ];
        }

        $passwordHash = password_hash((string) $data['password'], PASSWORD_DEFAULT);

        try {
            $this->pdo->beginTransaction();

            $insertUser = $this->pdo->prepare(
                'INSERT INTO users (name, email, password_hash, role, is_active)
                 VALUES (:name, :email, :password_hash, :role, 1)'
            );
            $insertUser->execute([
                ':name' => $data['name'],
                ':email' => $email,
                ':password_hash' => $passwordHash,
                ':role' => $role,
            ]);

            $userId = (int) $this->pdo->lastInsertId();

            if ($role === 'student') {
                $insertProfile = $this->pdo->prepare(
                    'INSERT INTO job_seeker_profiles (user_id, headline, location)
                     VALUES (:user_id, :headline, :location)'
                );
                $insertProfile->execute([
                    ':user_id' => $userId,
                    ':headline' => $data['headline'] ?? null,
                    ':location' => $data['location'] ?? null,
                ]);
            } else {
                $companySlug = $this->generateUniqueCompanySlug((string) $data['company_name']);
                $insertEmployer = $this->pdo->prepare(
                    'INSERT INTO employer_profiles (user_id, company_name, company_slug, industry, website_url, location)
                     VALUES (:user_id, :company_name, :company_slug, :industry, :website_url, :location)'
                );
                $insertEmployer->execute([
                    ':user_id' => $userId,
                    ':company_name' => $data['company_name'],
                    ':company_slug' => $companySlug,
                    ':industry' => $data['industry'] ?? null,
                    ':website_url' => $data['website_url'] ?? null,
                    ':location' => $data['location'] ?? null,
                ]);
            }

            $this->pdo->commit();
        } catch (PDOException $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            // Handle race-condition duplicate key cleanly
            if ((string) $e->getCode() === '23000') {
                return [
                    'ok' => false,
                    'status' => 409,
                    'message' => 'An account with this email already exists',
                    'errors' => ['email' => ['Email address is already registered.']],
                ];
            }

            cb_log_error('auth_register', 'Registration transaction failed', ['error' => $e->getMessage()]);
            throw new RuntimeException('Unable to complete registration at this time.');
        }

        $hydrated = $this->getUserWithProfile($userId);

        return [
            'ok' => true,
            'status' => 201,
            'message' => 'Account registered successfully',
            'data' => ['user' => $hydrated],
        ];
    }

    /**
     * Authenticate a user with rate limiting, timing-safe password check, and session regeneration.
     *
     * @return array{ok: bool, status: int, message: string, data?: array<string, mixed>}
     */
    public function login(string $email, string $password, string $ipAddress): array
    {
        if ($this->isRateLimited($email, $ipAddress)) {
            return [
                'ok' => false,
                'status' => 429,
                'message' => 'Too many failed login attempts. Please try again later.',
            ];
        }

        $stmt = $this->pdo->prepare(
            'SELECT id, name, email, password_hash, role, is_active
             FROM users
             WHERE email = :email
             LIMIT 1'
        );
        $stmt->execute([':email' => $email]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        // Run password_verify even when user is missing to reduce timing discrepancies
        $dummyHash = '$2y$10$usesomesillystringforsalt$abcdefghijklmnopqrstuu';
        $hashToCheck = $user ? (string) $user['password_hash'] : $dummyHash;
        $passwordMatches = password_verify($password, $hashToCheck);

        if (!$user || (int) $user['is_active'] !== 1 || !$passwordMatches) {
            $this->recordLoginAttempt($email, $ipAddress, false);
            return [
                'ok' => false,
                'status' => 401,
                'message' => 'Invalid email or password',
            ];
        }

        // Upgrade password hash transparently if PHP default algorithm/cost changes
        if (password_needs_rehash((string) $user['password_hash'], PASSWORD_DEFAULT)) {
            $newHash = password_hash($password, PASSWORD_DEFAULT);
            $rehashStmt = $this->pdo->prepare('UPDATE users SET password_hash = :hash WHERE id = :id');
            $rehashStmt->execute([
                ':hash' => $newHash,
                ':id' => (int) $user['id'],
            ]);
        }

        $this->recordLoginAttempt($email, $ipAddress, true);

        $updateLogin = $this->pdo->prepare('UPDATE users SET last_login_at = NOW() WHERE id = :id');
        $updateLogin->execute([':id' => (int) $user['id']]);

        // Regenerate session ID to prevent session fixation & rotate CSRF token
        CsrfMiddleware::ensureSession();
        if (session_status() === PHP_SESSION_ACTIVE && !headers_sent()) {
            session_regenerate_id(true);
        }

        $_SESSION['auth_user_id'] = (int) $user['id'];
        $_SESSION['auth_role'] = (string) $user['role'];
        $_SESSION['auth_logged_in_at'] = time();

        $newCsrfToken = CsrfMiddleware::generateToken();
        $hydrated = $this->getUserWithProfile((int) $user['id']);

        return [
            'ok' => true,
            'status' => 200,
            'message' => 'Logged in successfully',
            'data' => [
                'user' => $hydrated,
                'csrf_token' => $newCsrfToken,
            ],
        ];
    }

    /**
     * Destroy server-side session and expire the session cookie cleanly.
     */
    public function logout(): void
    {
        CsrfMiddleware::ensureSession();
        AuthMiddleware::clearSessionState();
        $_SESSION = [];

        if (ini_get('session.use_cookies') && !headers_sent()) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires' => time() - 42000,
                'path' => $params['path'] ?: '/',
                'domain' => $params['domain'] ?: '',
                'secure' => (bool) $params['secure'],
                'httponly' => (bool) $params['httponly'],
                'samesite' => $params['samesite'] ?: 'Lax',
            ]);
        }

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
    }

    /**
     * Fetch sanitized user record joined with role-specific profile details.
     */
    public function getUserWithProfile(int $userId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, name, email, role, is_active, email_verified_at, last_login_at, created_at
             FROM users
             WHERE id = :id
             LIMIT 1'
        );
        $stmt->execute([':id' => $userId]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$user) {
            return null;
        }

        $role = (string) $user['role'];
        $profile = null;

        if ($role === 'student') {
            $pStmt = $this->pdo->prepare(
                'SELECT id, headline, phone, location, bio, education, experience_years,
                        skills, preferred_job_types, portfolio_url, linkedin_url, github_url,
                        created_at, updated_at
                 FROM job_seeker_profiles
                 WHERE user_id = :user_id
                 LIMIT 1'
            );
            $pStmt->execute([':user_id' => $userId]);
            $row = $pStmt->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                $profile = [
                    'id' => (int) $row['id'],
                    'headline' => $row['headline'],
                    'phone' => $row['phone'],
                    'location' => $row['location'],
                    'bio' => $row['bio'],
                    'education' => $this->decodeJsonField($row['education']),
                    'experience_years' => (float) $row['experience_years'],
                    'skills' => $this->decodeJsonField($row['skills']),
                    'preferred_job_types' => $this->decodeJsonField($row['preferred_job_types']),
                    'portfolio_url' => $row['portfolio_url'],
                    'linkedin_url' => $row['linkedin_url'],
                    'github_url' => $row['github_url'],
                    'created_at' => $row['created_at'],
                    'updated_at' => $row['updated_at'],
                ];
            }
        } elseif ($role === 'employer') {
            $eStmt = $this->pdo->prepare(
                'SELECT id, company_name, company_slug, industry, company_size,
                        website_url, location, description, logo_path, is_verified,
                        created_at, updated_at
                 FROM employer_profiles
                 WHERE user_id = :user_id
                 LIMIT 1'
            );
            $eStmt->execute([':user_id' => $userId]);
            $row = $eStmt->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                $profile = [
                    'id' => (int) $row['id'],
                    'company_name' => $row['company_name'],
                    'company_slug' => $row['company_slug'],
                    'industry' => $row['industry'],
                    'company_size' => $row['company_size'],
                    'website_url' => $row['website_url'],
                    'location' => $row['location'],
                    'description' => $row['description'],
                    'logo_path' => $row['logo_path'],
                    'is_verified' => (bool) $row['is_verified'],
                    'created_at' => $row['created_at'],
                    'updated_at' => $row['updated_at'],
                ];
            }
        }

        return [
            'id' => (int) $user['id'],
            'name' => (string) $user['name'],
            'email' => (string) $user['email'],
            'role' => $role,
            'is_active' => (bool) $user['is_active'],
            'email_verified_at' => $user['email_verified_at'],
            'last_login_at' => $user['last_login_at'],
            'created_at' => $user['created_at'],
            'profile' => $profile,
        ];
    }

    /**
     * Request a password reset token using hashed single-use storage.
     * Note: Without SMTP configured, tokens are never fabricated as emailed;
     * in local development only, the reset token is written to storage/logs/dev_password_resets.log.
     *
     * @return array{ok: bool, status: int, message: string, data: array<string, mixed>}
     */
    public function requestPasswordReset(string $email): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, email, is_active FROM users WHERE email = :email LIMIT 1'
        );
        $stmt->execute([':email' => $email]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($user && (int) $user['is_active'] === 1) {
            $rawToken = bin2hex(random_bytes(32));
            $tokenHash = hash('sha256', $rawToken);
            $ttlMinutes = max(5, (int) cb_config('auth.password_reset_ttl_minutes', 30));

            try {
                $this->pdo->beginTransaction();

                // Invalidate previous unused tokens for this user
                $invalidate = $this->pdo->prepare(
                    'UPDATE password_resets SET used_at = NOW() WHERE user_id = :user_id AND used_at IS NULL'
                );
                $invalidate->execute([':user_id' => (int) $user['id']]);

                $insert = $this->pdo->prepare(
                    'INSERT INTO password_resets (user_id, token_hash, expires_at)
                     VALUES (:user_id, :token_hash, DATE_ADD(NOW(), INTERVAL :ttl MINUTE))'
                );
                $insert->bindValue(':user_id', (int) $user['id'], PDO::PARAM_INT);
                $insert->bindValue(':token_hash', $tokenHash, PDO::PARAM_STR);
                $insert->bindValue(':ttl', $ttlMinutes, PDO::PARAM_INT);
                $insert->execute();

                $this->pdo->commit();

                if ((string) cb_config('env', 'local') === 'local') {
                    $this->writeDevPasswordResetLog((string) $user['email'], $rawToken, $ttlMinutes);
                }
            } catch (PDOException $e) {
                if ($this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                }
                cb_log_error('auth_forgot_password', 'Failed creating password reset record', [
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return [
            'ok' => true,
            'status' => 200,
            'message' => 'If an account matches that email address, a password reset token has been generated.',
            'data' => [
                'delivery_method' => 'dev_log_only',
                'smtp_configured' => false,
            ],
        ];
    }

    /**
     * Consume a single-use password reset token and update password hash atomically.
     *
     * @return array{ok: bool, status: int, message: string}
     */
    public function resetPassword(string $rawToken, string $newPassword): array
    {
        $tokenHash = hash('sha256', $rawToken);

        $stmt = $this->pdo->prepare(
            'SELECT pr.id, pr.user_id, pr.expires_at, pr.used_at, u.is_active
             FROM password_resets pr
             INNER JOIN users u ON u.id = pr.user_id
             WHERE pr.token_hash = :token_hash
             LIMIT 1'
        );
        $stmt->execute([':token_hash' => $tokenHash]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row || $row['used_at'] !== null || (int) $row['is_active'] !== 1) {
            return [
                'ok' => false,
                'status' => 400,
                'message' => 'Invalid or already used password reset token.',
            ];
        }

        // Verify expiration against MySQL clock
        $expCheck = $this->pdo->prepare(
            'SELECT 1 FROM password_resets WHERE id = :id AND expires_at > NOW() AND used_at IS NULL LIMIT 1'
        );
        $expCheck->execute([':id' => (int) $row['id']]);
        if ($expCheck->fetchColumn() === false) {
            return [
                'ok' => false,
                'status' => 400,
                'message' => 'Password reset token has expired.',
            ];
        }

        $newHash = password_hash($newPassword, PASSWORD_DEFAULT);

        try {
            $this->pdo->beginTransaction();

            $updateUser = $this->pdo->prepare('UPDATE users SET password_hash = :hash WHERE id = :id');
            $updateUser->execute([
                ':hash' => $newHash,
                ':id' => (int) $row['user_id'],
            ]);

            $markUsed = $this->pdo->prepare(
                'UPDATE password_resets SET used_at = NOW() WHERE user_id = :user_id AND used_at IS NULL'
            );
            $markUsed->execute([':user_id' => (int) $row['user_id']]);

            $this->pdo->commit();
        } catch (PDOException $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            cb_log_error('auth_reset_password', 'Password reset transaction failed', ['error' => $e->getMessage()]);
            throw new RuntimeException('Unable to reset password at this time.');
        }

        return [
            'ok' => true,
            'status' => 200,
            'message' => 'Password has been reset successfully.',
        ];
    }

    /**
     * Check failed login attempts in login_attempts table within configured window.
     */
    public function isRateLimited(string $email, string $ipAddress): bool
    {
        $windowSeconds = max(60, ((int) cb_config('auth.login_window_minutes', 15)) * 60);
        $maxEmail = max(1, (int) cb_config('auth.max_failed_attempts_email', 5));
        $maxIp = max(1, (int) cb_config('auth.max_failed_attempts_ip', 15));

        $emailStmt = $this->pdo->prepare(
            'SELECT COUNT(*) FROM login_attempts
             WHERE email = :email
               AND was_successful = 0
               AND TIMESTAMPDIFF(SECOND, attempted_at, NOW()) < :window_seconds'
        );
        $emailStmt->bindValue(':email', $email, PDO::PARAM_STR);
        $emailStmt->bindValue(':window_seconds', $windowSeconds, PDO::PARAM_INT);
        $emailStmt->execute();
        if ((int) $emailStmt->fetchColumn() >= $maxEmail) {
            return true;
        }

        $ipStmt = $this->pdo->prepare(
            'SELECT COUNT(*) FROM login_attempts
             WHERE ip_address = :ip
               AND was_successful = 0
               AND TIMESTAMPDIFF(SECOND, attempted_at, NOW()) < :window_seconds'
        );
        $ipStmt->bindValue(':ip', $ipAddress, PDO::PARAM_STR);
        $ipStmt->bindValue(':window_seconds', $windowSeconds, PDO::PARAM_INT);
        $ipStmt->execute();

        return (int) $ipStmt->fetchColumn() >= $maxIp;
    }

    private function recordLoginAttempt(string $email, string $ipAddress, bool $wasSuccessful): void
    {
        try {
            $stmt = $this->pdo->prepare(
                'INSERT INTO login_attempts (email, ip_address, was_successful)
                 VALUES (:email, :ip_address, :was_successful)'
            );
            $stmt->execute([
                ':email' => $email,
                ':ip_address' => $ipAddress,
                ':was_successful' => $wasSuccessful ? 1 : 0,
            ]);
        } catch (PDOException $e) {
            cb_log_error('auth_login_attempts', 'Failed recording login attempt', ['error' => $e->getMessage()]);
        }
    }

    private function generateUniqueCompanySlug(string $companyName): string
    {
        $baseSlug = mb_substr(cb_slugify($companyName), 0, 190);
        $candidate = $baseSlug;

        $checkStmt = $this->pdo->prepare('SELECT 1 FROM employer_profiles WHERE company_slug = :slug LIMIT 1');
        $checkStmt->execute([':slug' => $candidate]);

        if ($checkStmt->fetchColumn() === false) {
            return $candidate;
        }

        return $baseSlug . '-' . bin2hex(random_bytes(4));
    }

    private function decodeJsonField(mixed $raw): mixed
    {
        if (!is_string($raw) || $raw === '') {
            return null;
        }

        $decoded = json_decode($raw, true);
        return json_last_error() === JSON_ERROR_NONE ? $decoded : null;
    }

    private function writeDevPasswordResetLog(string $email, string $rawToken, int $ttlMinutes): void
    {
        $logDir = CB_STORAGE_PATH . '/logs';
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0750, true);
        }

        $entry = sprintf(
            "[%s] DEV_PASSWORD_RESET email=%s token=%s expires_in_minutes=%d\n",
            gmdate('Y-m-d\TH:i:s\Z'),
            $email,
            $rawToken,
            $ttlMinutes
        );
        @file_put_contents($logDir . '/dev_password_resets.log', $entry, FILE_APPEND | LOCK_EX);
    }
}
