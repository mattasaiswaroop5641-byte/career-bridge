<?php
/**
 * CareerBridge - Admin Input Validator
 * Validates job moderation actions and admin listing filters.
 */

declare(strict_types=1);

namespace CareerBridge\Validators;

final class AdminValidator
{
    public const ALLOWED_MODERATION_STATUSES = ['pending', 'approved', 'rejected'];
    public const ALLOWED_ACTIONS = ['approve', 'reject'];

    /**
     * Validate PATCH /admin/jobs/{id}/moderation payload.
     *
     * @return array{valid: bool, errors: array<string, array<int, string>>, data: array<string, mixed>}
     */
    public static function validateModeration(array $input): array
    {
        $errors = [];

        $action = strtolower(trim((string) ($input['action'] ?? '')));
        if (!in_array($action, self::ALLOWED_ACTIONS, true)) {
            $errors['action'][] = 'Action must be either approve or reject.';
        }

        $notes = trim((string) ($input['moderation_notes'] ?? ''));
        if ($action === 'reject' && $notes === '') {
            $errors['moderation_notes'][] = 'Moderation notes are required when rejecting a job listing.';
        }
        if (mb_strlen($notes) > 500) {
            $errors['moderation_notes'][] = 'Moderation notes must not exceed 500 characters.';
        }

        return [
            'valid' => $errors === [],
            'errors' => $errors,
            'data' => [
                'action' => $action,
                'moderation_notes' => $notes !== '' ? $notes : null,
            ],
        ];
    }
}
