<?php
declare(strict_types=1);

/**
 * Escape a value for safe output in HTML.
 */
function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Read a configuration value using dot notation, e.g. config('app.name').
 */
function config(string $key, mixed $default = null): mixed
{
    $value = $GLOBALS['__config'] ?? [];
    foreach (explode('.', $key) as $segment) {
        if (!is_array($value) || !array_key_exists($segment, $value)) {
            return $default;
        }
        $value = $value[$segment];
    }
    return $value;
}

/**
 * Read an environment variable. Real environment variables take precedence
 * over values loaded from the optional .env file.
 */
function env(string $key, mixed $default = null): mixed
{
    foreach ([$_ENV, $_SERVER] as $source) {
        if (array_key_exists($key, $source) && $source[$key] !== '' && $source[$key] !== null) {
            return (string) $source[$key];
        }
    }
    $value = getenv($key);
    if ($value === false || $value === '') {
        return $default;
    }
    return (string) $value;
}

/**
 * Parse a .env file into an associative array without touching the environment.
 *
 * @return array<string, string>
 */
function parse_env_file(string $path): array
{
    $values = [];
    if (!is_file($path) || !is_readable($path)) {
        return $values;
    }
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) {
        return $values;
    }
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }
        if (str_starts_with($line, 'export ')) {
            $line = trim(substr($line, 7));
        }
        $separator = strpos($line, '=');
        if ($separator === false) {
            continue;
        }
        $key = trim(substr($line, 0, $separator));
        $value = trim(substr($line, $separator + 1));
        if ($key === '' || preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $key) !== 1) {
            continue;
        }
        if ($value !== '' && ($value[0] === '"' || $value[0] === "'")) {
            $quote = $value[0];
            if (strlen($value) >= 2 && str_ends_with($value, $quote)) {
                $value = substr($value, 1, -1);
                if ($quote === '"') {
                    $value = str_replace(['\\n', '\\r', '\\"', '\\\\'], ["\n", "\r", '"', '\\'], $value);
                }
            }
        } else {
            $comment = strpos($value, ' #');
            if ($comment !== false) {
                $value = rtrim(substr($value, 0, $comment));
            }
        }
        $values[$key] = $value;
    }
    return $values;
}

/**
 * Load key/value pairs from a .env file. Existing environment variables win.
 */
function load_env(string $path): void
{
    foreach (parse_env_file($path) as $key => $value) {
        if (env($key) !== null) {
            continue;
        }
        $_ENV[$key] = $value;
        $_SERVER[$key] = $value;
        putenv($key . '=' . $value);
    }
}

/**
 * Build an application URL, honouring the base path when the app is served
 * from a subdirectory.
 */
function url(string $path = '/'): string
{
    $base = defined('APP_BASE_PATH') ? APP_BASE_PATH : '';
    if ($path === '' || $path === '/') {
        return $base . '/';
    }
    return $base . '/' . ltrim($path, '/');
}

/**
 * Render a view file from view/ and return the HTML.
 */
function view(string $filePath, array $variables = []): string
{
    if (preg_match('/^[A-Za-z0-9_\/-]+$/', $filePath) !== 1 || str_contains($filePath, '..')) {
        throw new InvalidArgumentException('Invalid view name.');
    }
    $file = BASE_PATH . '/view/' . $filePath . '.php';
    if (!is_file($file)) {
        throw new RuntimeException('View not found: ' . $filePath);
    }
    extract($variables, EXTR_SKIP);
    ob_start();
    try {
        include $file;
    } catch (Throwable $e) {
        ob_end_clean();
        throw $e;
    }
    return (string) ob_get_clean();
}

/**
 * Only same-origin absolute paths are accepted as post-login redirect targets.
 */
function is_safe_redirect(string $path): bool
{
    if ($path === '' || strlen($path) > 2048) {
        return false;
    }
    if ($path[0] !== '/' || str_starts_with($path, '//') || str_contains($path, '\\')) {
        return false;
    }
    if (preg_match('/[\x00-\x1F\x7F]/', $path) === 1) {
        return false;
    }
    $parts = parse_url($path);
    if ($parts === false || isset($parts['scheme']) || isset($parts['host'])) {
        return false;
    }
    return true;
}

function valid_email(string $email): bool
{
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

function str_len(string $value): int
{
    return function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
}

function csrf_token(): string
{
    return App\Core\Csrf::token();
}
