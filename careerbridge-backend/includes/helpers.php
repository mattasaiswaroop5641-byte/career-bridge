<?php
/**
 * CareerBridge - Shared Backend Helpers
 * Phase 2: Safe logging, PDO singleton connection, JSON input parsing, and sanitization.
 */

declare(strict_types=1);

/**
 * Retrieve application configuration value by dot-notation key.
 */
function cb_config(string $key, mixed $default = null): mixed
{
    static $config = null;

    if ($config === null) {
        $appConfigPath = CB_BASE_PATH . '/config/app.php';
        $config = file_exists($appConfigPath) ? require $appConfigPath : [];
    }

    $segments = explode('.', $key);
    $value = $config;

    foreach ($segments as $segment) {
        if (!is_array($value) || !array_key_exists($segment, $value)) {
            return $default;
        }
        $value = $value[$segment];
    }

    return $value;
}

/**
 * Write structured error/warning entries to storage/logs/app.log.
 * Never outputs sensitive details to HTTP responses.
 */
function cb_log_error(string $context, string $message, array $meta = []): void
{
    $logDir = CB_STORAGE_PATH . '/logs';
    if (!is_dir($logDir)) {
        @mkdir($logDir, 0750, true);
    }

    $logFile = $logDir . '/app.log';
    $sanitizedMeta = $meta;
    foreach (['password', 'password_hash', 'pass', 'api_key', 'token'] as $secretKey) {
        if (array_key_exists($secretKey, $sanitizedMeta)) {
            $sanitizedMeta[$secretKey] = '[REDACTED]';
        }
    }

    $entry = sprintf(
        "[%s] [%s] %s %s\n",
        gmdate('Y-m-d\TH:i:s\Z'),
        $context,
        $message,
        $sanitizedMeta !== [] ? json_encode($sanitizedMeta, JSON_UNESCAPED_SLASHES) : ''
    );

    @file_put_contents($logFile, $entry, FILE_APPEND | LOCK_EX);
}

/**
 * Detect whether the current request is over HTTPS.
 */
function cb_is_https(): bool
{
    if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
        return true;
    }

    if ((int) ($_SERVER['SERVER_PORT'] ?? 0) === 443) {
        return true;
    }

    return false;
}

/**
 * Safely escape HTML output when rendering or normalizing strings.
 */
function cb_escape_html(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Get a PDO MySQL 8 connection instance (singleton per request).
 * Throws RuntimeException with a generic message on failure; logs real details privately.
 */
function cb_db(?array $overrideConfig = null): PDO
{
    static $pdo = null;

    if ($overrideConfig === null && $pdo instanceof PDO) {
        return $pdo;
    }

    $configPath = CB_BASE_PATH . '/config/database.php';
    if ($overrideConfig !== null) {
        $dbConfig = $overrideConfig;
    } elseif (file_exists($configPath)) {
        $dbConfig = require $configPath;
    } else {
        cb_log_error('database', 'Database configuration file missing.');
        throw new RuntimeException('Database service is currently unavailable.');
    }

    $driver = (string) ($dbConfig['driver'] ?? 'mysql');
    $host = (string) ($dbConfig['host'] ?? '127.0.0.1');
    $port = (int) ($dbConfig['port'] ?? 3306);
    $dbname = (string) ($dbConfig['database'] ?? '');
    $charset = (string) ($dbConfig['charset'] ?? 'utf8mb4');
    $username = (string) ($dbConfig['username'] ?? '');
    $password = (string) ($dbConfig['password'] ?? '');
    $options = is_array($dbConfig['options'] ?? null) ? $dbConfig['options'] : [];

    // Enforce safe PDO defaults
    $options[PDO::ATTR_ERRMODE] = PDO::ERRMODE_EXCEPTION;
    $options[PDO::ATTR_DEFAULT_FETCH_MODE] = PDO::FETCH_ASSOC;
    $options[PDO::ATTR_EMULATE_PREPARES] = false;

    $dsn = sprintf('%s:host=%s;port=%d;dbname=%s;charset=%s', $driver, $host, $port, $dbname, $charset);

    try {
        $connection = new PDO($dsn, $username, $password, $options);
        if ($overrideConfig === null) {
            $pdo = $connection;
        }
        return $connection;
    } catch (PDOException $e) {
        cb_log_error('database', 'PDO connection failed', [
            'code' => $e->getCode(),
            'error' => $e->getMessage(),
            'host' => $host,
            'port' => $port,
            'database' => $dbname,
        ]);
        throw new RuntimeException('Database service is currently unavailable.', 0, $e);
    }
}

/**
 * Parse raw JSON request body safely.
 * Throws InvalidArgumentException on malformed JSON or non-object/array payloads.
 */
function cb_parse_json_body(?string $rawInput = null): array
{
    $raw = $rawInput ?? (string) file_get_contents('php://input');
    $trimmed = trim($raw);

    if ($trimmed === '') {
        return [];
    }

    try {
        $decoded = json_decode($trimmed, true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException $e) {
        throw new InvalidArgumentException('Malformed JSON request body.', 400, $e);
    }

    if (!is_array($decoded)) {
        throw new InvalidArgumentException('JSON request body must decode to an object or array.', 400);
    }

    return $decoded;
}

/**
 * Get client IP address safely from REMOTE_ADDR.
 */
function cb_client_ip(): string
{
    $ip = trim((string) ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'));
    return filter_var($ip, FILTER_VALIDATE_IP) !== false ? $ip : '0.0.0.0';
}

/**
 * Generate a URL-safe lowercase slug from text.
 */
function cb_slugify(string $text): string
{
    $slug = strtolower(trim($text));
    $slug = (string) preg_replace('/[^a-z0-9]+/', '-', $slug);
    $slug = trim($slug, '-');
    return $slug !== '' ? $slug : 'company';
}
