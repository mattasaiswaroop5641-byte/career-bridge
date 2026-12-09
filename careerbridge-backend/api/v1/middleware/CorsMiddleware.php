<?php
/**
 * CareerBridge - CORS Middleware
 * Phase 2: Exact-origin CORS policy with credentials support and preflight handling.
 * Never combines wildcard origins (*) with credentialed requests.
 */

declare(strict_types=1);

namespace CareerBridge\Middleware;

use CareerBridge\Responses\JsonResponse;

final class CorsMiddleware
{
    /**
     * Evaluate whether a request Origin is permitted under exact-match rules.
     *
     * @return array{has_origin: bool, allowed: bool, origin: string}
     */
    public static function evaluateOrigin(?string $origin, array $allowedOrigins): array
    {
        $cleanOrigin = trim((string) $origin);
        if ($cleanOrigin === '') {
            return [
                'has_origin' => false,
                'allowed' => true,
                'origin' => '',
            ];
        }

        $normalizedAllowlist = array_values(array_filter(array_map(
            static fn (mixed $item): string => rtrim(trim((string) $item), '/'),
            $allowedOrigins
        )));

        $normalizedOrigin = rtrim($cleanOrigin, '/');
        $isAllowed = $normalizedOrigin !== '*' && in_array($normalizedOrigin, $normalizedAllowlist, true);

        return [
            'has_origin' => true,
            'allowed' => $isAllowed,
            'origin' => $normalizedOrigin,
        ];
    }

    /**
     * Apply CORS headers and handle OPTIONS preflight requests.
     */
    public static function handle(): void
    {
        $allowedOrigins = (array) cb_config('cors.allowed_origins', ['http://localhost:5173']);
        $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
        $evaluation = self::evaluateOrigin($origin, $allowedOrigins);
        $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));

        if ($evaluation['has_origin'] && !$evaluation['allowed']) {
            JsonResponse::error('CORS origin not allowed', 403);
        }

        if ($evaluation['has_origin'] && $evaluation['allowed']) {
            $methods = implode(', ', (array) cb_config('cors.allowed_methods', ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS']));
            $headers = implode(', ', (array) cb_config('cors.allowed_headers', ['Content-Type', 'X-CSRF-Token', 'X-Requested-With', 'Accept']));
            $exposed = implode(', ', (array) cb_config('cors.exposed_headers', ['X-CSRF-Token']));
            $maxAge = (int) cb_config('cors.max_age', 86400);

            header('Access-Control-Allow-Origin: ' . $evaluation['origin']);
            header('Vary: Origin');
            if ((bool) cb_config('cors.allow_credentials', true)) {
                header('Access-Control-Allow-Credentials: true');
            }
            header('Access-Control-Allow-Methods: ' . $methods);
            header('Access-Control-Allow-Headers: ' . $headers);
            if ($exposed !== '') {
                header('Access-Control-Expose-Headers: ' . $exposed);
            }
            header('Access-Control-Max-Age: ' . $maxAge);
        }

        if ($method === 'OPTIONS') {
            JsonResponse::noContent();
        }
    }
}
