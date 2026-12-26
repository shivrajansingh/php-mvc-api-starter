<?php
declare(strict_types=1);

namespace App\Core;

final class Request
{
    private ?array $input = null;

    private function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly array $query,
        private readonly array $headers,
    ) {
    }

    public static function capture(): self
    {
        $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
        $path = parse_url($uri, PHP_URL_PATH);
        $path = is_string($path) ? $path : '/';
        $base = defined('APP_BASE_PATH') ? APP_BASE_PATH : '';
        if ($base !== '' && ($path === $base || str_starts_with($path, $base . '/'))) {
            $path = substr($path, strlen($base));
        }
        $path = '/' . trim($path, '/');
        return new self($method, $path, $_GET, self::collectHeaders());
    }

    private static function collectHeaders(): array
    {
        $headers = [];
        foreach ($_SERVER as $key => $value) {
            if (str_starts_with((string) $key, 'HTTP_') && is_string($value)) {
                $headers[strtolower(str_replace('_', '-', substr((string) $key, 5)))] = $value;
            }
        }
        if (isset($_SERVER['CONTENT_TYPE'])) {
            $headers['content-type'] = (string) $_SERVER['CONTENT_TYPE'];
        }
        if (isset($_SERVER['CONTENT_LENGTH'])) {
            $headers['content-length'] = (string) $_SERVER['CONTENT_LENGTH'];
        }
        return $headers;
    }

    public function query(string $key, mixed $default = null): mixed
    {
        return $this->query[$key] ?? $default;
    }

    public function header(string $name, string $default = ''): string
    {
        $value = $this->headers[strtolower($name)] ?? $default;
        return is_string($value) ? $value : $default;
    }

    public function input(): array
    {
        if ($this->input !== null) {
            return $this->input;
        }
        $contentType = strtolower($this->header('content-type'));
        if (str_contains($contentType, 'application/json')) {
            $raw = file_get_contents('php://input');
            $decoded = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
            return $this->input = is_array($decoded) ? $decoded : [];
        }
        if ($_POST !== []) {
            return $this->input = $_POST;
        }
        $raw = file_get_contents('php://input');
        if (is_string($raw) && $raw !== '') {
            parse_str($raw, $parsed);
            if (is_array($parsed)) {
                return $this->input = $parsed;
            }
        }
        return $this->input = [];
    }

    public function inputString(string $key, string $default = ''): string
    {
        $value = $this->input()[$key] ?? $default;
        return is_string($value) || is_numeric($value) ? (string) $value : $default;
    }
}
