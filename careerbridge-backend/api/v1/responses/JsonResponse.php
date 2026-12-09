<?php
/**
 * CareerBridge - Standardized JSON Response Helper
 * Phase 2: Consistent API response contract & HTTP status codes.
 */

declare(strict_types=1);

namespace CareerBridge\Responses;

use stdClass;

final class JsonResponse
{
    /**
     * Build a standardized success payload.
     *
     * @param mixed $data Object/array payload; null or empty array renders as {}
     */
    public static function buildSuccess(mixed $data = null, string $message = 'Request completed successfully'): array
    {
        if ($data === null || $data === []) {
            $data = new stdClass();
        }

        return [
            'success' => true,
            'message' => $message,
            'data' => $data,
        ];
    }

    /**
     * Build a standardized list payload where an empty array stays [] (never {}).
     *
     * @param array<int, mixed> $items
     */
    public static function buildList(array $items, string $message = 'Items retrieved successfully'): array
    {
        return [
            'success' => true,
            'message' => $message,
            'data' => array_values($items),
        ];
    }

    /**
     * Build a standardized error payload.
     */
    public static function buildError(string $message = 'Request failed', array $errors = []): array
    {
        return [
            'success' => false,
            'message' => $message,
            'errors' => $errors === [] ? new stdClass() : $errors,
        ];
    }

    /**
     * Build a standardized paginated response payload.
     */
    public static function buildPaginated(
        array $items,
        int $currentPage,
        int $perPage,
        int $total,
        string $message = 'Items retrieved successfully'
    ): array {
        $safePerPage = max(1, $perPage);
        $safeTotal = max(0, $total);
        $totalPages = $safeTotal > 0 ? (int) ceil($safeTotal / $safePerPage) : 0;

        return [
            'success' => true,
            'message' => $message,
            'data' => [
                'items' => array_values($items),
                'pagination' => [
                    'current_page' => max(1, $currentPage),
                    'per_page' => $safePerPage,
                    'total' => $safeTotal,
                    'total_pages' => $totalPages,
                ],
            ],
        ];
    }

    /**
     * Emit a JSON response with proper headers and status code.
     */
    public static function emit(array $payload, int $statusCode = 200, array $extraHeaders = []): never
    {
        if (!headers_sent()) {
            http_response_code($statusCode);
            header('Content-Type: application/json; charset=utf-8');
            header('X-Content-Type-Options: nosniff');
            foreach ($extraHeaders as $name => $value) {
                header($name . ': ' . $value);
            }
        }

        echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        exit;
    }

    public static function success(
        mixed $data = null,
        string $message = 'Request completed successfully',
        int $statusCode = 200,
        array $extraHeaders = []
    ): never {
        self::emit(self::buildSuccess($data, $message), $statusCode, $extraHeaders);
    }

    /**
     * Emit a JSON array response (preserving [] when empty).
     *
     * @param array<int, mixed> $items
     */
    public static function list(
        array $items,
        string $message = 'Items retrieved successfully',
        int $statusCode = 200,
        array $extraHeaders = []
    ): never {
        self::emit(self::buildList($items, $message), $statusCode, $extraHeaders);
    }

    public static function error(
        string $message = 'Request failed',
        int $statusCode = 400,
        array $errors = [],
        array $extraHeaders = []
    ): never {
        self::emit(self::buildError($message, $errors), $statusCode, $extraHeaders);
    }

    public static function validationError(
        array $errors,
        string $message = 'Validation failed'
    ): never {
        self::error($message, 422, $errors);
    }

    public static function paginated(
        array $items,
        int $currentPage,
        int $perPage,
        int $total,
        string $message = 'Items retrieved successfully'
    ): never {
        self::emit(self::buildPaginated($items, $currentPage, $perPage, $total, $message), 200);
    }

    public static function noContent(array $extraHeaders = []): never
    {
        if (!headers_sent()) {
            http_response_code(204);
            foreach ($extraHeaders as $name => $value) {
                header($name . ': ' . $value);
            }
        }
        exit;
    }
}
