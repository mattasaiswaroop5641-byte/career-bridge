<?php
/**
 * CareerBridge - REST API v1 Router
 * Phase 2: Clean URI normalization, method matching, 404/405 handling, and parameter extraction.
 */

declare(strict_types=1);

namespace CareerBridge\Routes;

use CareerBridge\Responses\JsonResponse;

final class Router
{
    /** @var array<int, array{method: string, pattern: string, regex: string, handler: callable}> */
    private array $routes = [];

    public function get(string $pattern, callable $handler): void
    {
        $this->addRoute('GET', $pattern, $handler);
    }

    public function post(string $pattern, callable $handler): void
    {
        $this->addRoute('POST', $pattern, $handler);
    }

    public function put(string $pattern, callable $handler): void
    {
        $this->addRoute('PUT', $pattern, $handler);
    }

    public function patch(string $pattern, callable $handler): void
    {
        $this->addRoute('PATCH', $pattern, $handler);
    }

    public function delete(string $pattern, callable $handler): void
    {
        $this->addRoute('DELETE', $pattern, $handler);
    }

    public function addRoute(string $method, string $pattern, callable $handler): void
    {
        $normalizedPattern = '/' . trim($pattern, '/');
        if ($normalizedPattern === '//') {
            $normalizedPattern = '/';
        }

        $regex = preg_replace_callback(
            '/\{([a-zA-Z_][a-zA-Z0-9_]*)\}/',
            static fn (array $matches): string => '(?P<' . $matches[1] . '>[^/]+)',
            $normalizedPattern
        );

        $this->routes[] = [
            'method' => strtoupper($method),
            'pattern' => $normalizedPattern,
            'regex' => '#^' . $regex . '$#',
            'handler' => $handler,
        ];
    }

    /**
     * Normalize an incoming REQUEST_URI into a route path relative to /api/v1.
     */
    public static function normalizePath(string $requestUri, string $apiPrefix = '/api/v1'): string
    {
        $path = parse_url($requestUri, PHP_URL_PATH);
        if (!is_string($path) || $path === '') {
            return '/';
        }

        // Strip everything up to and including /api/v1 (works for /careerbridge-backend/api/v1/... and /api/v1/...)
        $pos = strpos($path, $apiPrefix);
        if ($pos !== false) {
            $path = substr($path, $pos + strlen($apiPrefix));
        }

        // Strip /index.php if accessed directly without mod_rewrite
        if (str_starts_with($path, '/index.php')) {
            $path = substr($path, strlen('/index.php'));
        }

        $clean = '/' . trim($path, '/');
        return $clean === '' ? '/' : $clean;
    }

    /**
     * Resolve an HTTP method + normalized route path without executing side effects.
     *
     * @return array{status: int, handler?: callable, params?: array<string, string>, allowed_methods?: array<int, string>}
     */
    public function resolve(string $method, string $routePath): array
    {
        $upperMethod = strtoupper($method);
        $matchedMethods = [];

        foreach ($this->routes as $route) {
            if (preg_match($route['regex'], $routePath, $matches) === 1) {
                $matchedMethods[] = $route['method'];

                if ($route['method'] === $upperMethod) {
                    $params = [];
                    foreach ($matches as $key => $value) {
                        if (is_string($key)) {
                            $params[$key] = urldecode((string) $value);
                        }
                    }

                    return [
                        'status' => 200,
                        'handler' => $route['handler'],
                        'params' => $params,
                    ];
                }
            }
        }

        if ($matchedMethods !== []) {
            return [
                'status' => 405,
                'allowed_methods' => array_values(array_unique($matchedMethods)),
            ];
        }

        return ['status' => 404];
    }

    /**
     * Dispatch the current HTTP request through the matched handler.
     */
    public function dispatch(?string $method = null, ?string $requestUri = null): never
    {
        $httpMethod = strtoupper($method ?? (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        $supportedMethods = ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'];

        if (!in_array($httpMethod, $supportedMethods, true)) {
            JsonResponse::error('HTTP method not supported', 405, [], [
                'Allow' => implode(', ', $supportedMethods),
            ]);
        }

        // Validate JSON payload early for body-carrying methods (unless multipart/form-data)
        $jsonBody = [];
        if (in_array($httpMethod, ['POST', 'PUT', 'PATCH'], true)) {
            $contentType = strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? ''));
            if (!str_contains($contentType, 'multipart/form-data')) {
                try {
                    $jsonBody = cb_parse_json_body();
                } catch (\InvalidArgumentException $e) {
                    JsonResponse::error($e->getMessage(), 400);
                }
            }
        }

        $uri = $requestUri ?? (string) ($_SERVER['REQUEST_URI'] ?? '/');
        $routePath = self::normalizePath($uri, (string) cb_config('api_prefix', '/api/v1'));
        $resolution = $this->resolve($httpMethod, $routePath);

        if ($resolution['status'] === 404) {
            JsonResponse::error('API endpoint not found', 404);
        }

        if ($resolution['status'] === 405) {
            $allowed = implode(', ', $resolution['allowed_methods'] ?? []);
            JsonResponse::error('Method not allowed for this endpoint', 405, [], [
                'Allow' => $allowed,
            ]);
        }

        $handler = $resolution['handler'];
        $params = $resolution['params'] ?? [];

        $handler($params, $jsonBody);

        // Fallback safety in case a handler returns without calling JsonResponse
        JsonResponse::error('No response generated by handler', 500);
    }
}
