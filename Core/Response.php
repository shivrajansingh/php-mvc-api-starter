<?php
declare(strict_types=1);

namespace App\Core;

final class Response
{
    public static function json(mixed $data, int $status = 200, array $headers = []): void
    {
        http_response_code($status);
        self::securityHeaders();
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        foreach ($headers as $name => $value) {
            header($name . ': ' . $value);
        }
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        echo $json === false ? '{"error":{"code":"encoding_error","message":"Response could not be encoded."}}' : $json;
    }

    public static function html(string $html, int $status = 200): void
    {
        http_response_code($status);
        self::securityHeaders();
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: no-store');
        header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; base-uri 'self'; form-action 'self'; frame-ancestors 'none'");
        header('Referrer-Policy: same-origin');
        header('X-Frame-Options: DENY');
        echo $html;
    }

    public static function redirect(string $location, int $status = 302): void
    {
        http_response_code($status);
        self::securityHeaders();
        header('Cache-Control: no-store');
        header('Location: ' . $location);
    }

    public static function noContent(): void
    {
        http_response_code(204);
        self::securityHeaders();
        header('Cache-Control: no-store');
    }

    private static function securityHeaders(): void
    {
        header('X-Content-Type-Options: nosniff');
    }
}
