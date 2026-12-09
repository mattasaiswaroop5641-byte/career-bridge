<?php
/**
 * CareerBridge - Authentication Input Validator
 * Phase 3: Server-side validation for registration, login, and password resets.
 */

declare(strict_types=1);

namespace CareerBridge\Validators;

final class AuthValidator
{
    /**
     * Validate public registration payload (student and employer roles only).
     *
     * @return array{valid: bool, errors: array<string, array<int, string>>, data: array<string, mixed>}
     */
    public static function validateRegister(array $input): array
    {
        $errors = [];

        $name = trim((string) ($input['name'] ?? ''));
        $email = strtolower(trim((string) ($input['email'] ?? '')));
        $role = strtolower(trim((string) ($input['role'] ?? '')));
        $password = (string) ($input['password'] ?? '');
        $passwordConfirmation = (string) ($input['password_confirmation'] ?? '');

        if ($name === '' || mb_strlen($name) < 2 || mb_strlen($name) > 150) {
            $errors['name'][] = 'Name must be between 2 and 150 characters.';
        }

        if ($email === '' || mb_strlen($email) > 191 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $errors['email'][] = 'A valid email address (max 191 characters) is required.';
        }

        if (!in_array($role, ['student', 'employer'], true)) {
            $errors['role'][] = 'Role must be either student or employer.';
        }

        $passwordErrors = self::validatePasswordStrength($password);
        if ($passwordErrors !== []) {
            $errors['password'] = $passwordErrors;
        }

        if ($passwordConfirmation === '' || !hash_equals($password, $passwordConfirmation)) {
            $errors['password_confirmation'][] = 'Password confirmation does not match.';
        }

        $companyName = trim((string) ($input['company_name'] ?? ''));
        $location = trim((string) ($input['location'] ?? ''));
        $industry = trim((string) ($input['industry'] ?? ''));
        $websiteUrl = trim((string) ($input['website_url'] ?? ''));
        $headline = trim((string) ($input['headline'] ?? ''));

        if ($role === 'employer') {
            if ($companyName === '' || mb_strlen($companyName) < 2 || mb_strlen($companyName) > 200) {
                $errors['company_name'][] = 'Company name is required for employers (2 to 200 characters).';
            }
            if ($websiteUrl !== '' && filter_var($websiteUrl, FILTER_VALIDATE_URL) === false) {
                $errors['website_url'][] = 'Website URL must be a valid URL.';
            }
            if (mb_strlen($industry) > 120) {
                $errors['industry'][] = 'Industry must not exceed 120 characters.';
            }
        }

        if ($location !== '' && mb_strlen($location) > 150) {
            $errors['location'][] = 'Location must not exceed 150 characters.';
        }

        if ($headline !== '' && mb_strlen($headline) > 200) {
            $errors['headline'][] = 'Headline must not exceed 200 characters.';
        }

        return [
            'valid' => $errors === [],
            'errors' => $errors,
            'data' => [
                'name' => $name,
                'email' => $email,
                'role' => $role,
                'password' => $password,
                'company_name' => $companyName,
                'location' => $location !== '' ? $location : null,
                'industry' => $industry !== '' ? $industry : null,
                'website_url' => $websiteUrl !== '' ? $websiteUrl : null,
                'headline' => $headline !== '' ? $headline : null,
            ],
        ];
    }

    /**
     * Validate login credentials presence and email syntax.
     *
     * @return array{valid: bool, errors: array<string, array<int, string>>, data: array<string, string>}
     */
    public static function validateLogin(array $input): array
    {
        $errors = [];
        $email = strtolower(trim((string) ($input['email'] ?? '')));
        $password = (string) ($input['password'] ?? '');

        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $errors['email'][] = 'A valid email address is required.';
        }

        if ($password === '') {
            $errors['password'][] = 'Password is required.';
        }

        return [
            'valid' => $errors === [],
            'errors' => $errors,
            'data' => [
                'email' => $email,
                'password' => $password,
            ],
        ];
    }

    /**
     * Validate forgot-password request payload.
     *
     * @return array{valid: bool, errors: array<string, array<int, string>>, data: array<string, string>}
     */
    public static function validateForgotPassword(array $input): array
    {
        $errors = [];
        $email = strtolower(trim((string) ($input['email'] ?? '')));

        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $errors['email'][] = 'A valid email address is required.';
        }

        return [
            'valid' => $errors === [],
            'errors' => $errors,
            'data' => ['email' => $email],
        ];
    }

    /**
     * Validate reset-password payload.
     *
     * @return array{valid: bool, errors: array<string, array<int, string>>, data: array<string, string>}
     */
    public static function validateResetPassword(array $input): array
    {
        $errors = [];
        $token = trim((string) ($input['token'] ?? ''));
        $password = (string) ($input['password'] ?? '');
        $passwordConfirmation = (string) ($input['password_confirmation'] ?? '');

        if ($token === '' || !preg_match('/^[a-f0-9]{64}$/i', $token)) {
            $errors['token'][] = 'A valid reset token is required.';
        }

        $passwordErrors = self::validatePasswordStrength($password);
        if ($passwordErrors !== []) {
            $errors['password'] = $passwordErrors;
        }

        if ($passwordConfirmation === '' || !hash_equals($password, $passwordConfirmation)) {
            $errors['password_confirmation'][] = 'Password confirmation does not match.';
        }

        return [
            'valid' => $errors === [],
            'errors' => $errors,
            'data' => [
                'token' => strtolower($token),
                'password' => $password,
            ],
        ];
    }

    /**
     * Enforce strong password policy:
     * 8–128 chars, >=1 uppercase, >=1 lowercase, >=1 digit, >=1 special char.
     *
     * @return array<int, string>
     */
    public static function validatePasswordStrength(string $password): array
    {
        $errors = [];
        $len = strlen($password);

        if ($len < 8 || $len > 128) {
            $errors[] = 'Password must be between 8 and 128 characters.';
        }
        if (!preg_match('/[A-Z]/', $password)) {
            $errors[] = 'Password must contain at least one uppercase letter.';
        }
        if (!preg_match('/[a-z]/', $password)) {
            $errors[] = 'Password must contain at least one lowercase letter.';
        }
        if (!preg_match('/[0-9]/', $password)) {
            $errors[] = 'Password must contain at least one number.';
        }
        if (!preg_match('/[^a-zA-Z0-9]/', $password)) {
            $errors[] = 'Password must contain at least one special character.';
        }

        return $errors;
    }
}
