<?php
declare(strict_types=1);

namespace App\Core;

final class Csrf
{
    public static function token(): string
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            Session::start();
        }
        if (!isset($_SESSION['_csrf']) || !is_string($_SESSION['_csrf']) || $_SESSION['_csrf'] === '') {
            $_SESSION['_csrf'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['_csrf'];
    }

    public static function rotate(): string
    {
        unset($_SESSION['_csrf']);
        return self::token();
    }

    public static function verify(?string $token): bool
    {
        $expected = $_SESSION['_csrf'] ?? null;
        return is_string($expected) && $expected !== '' && is_string($token) && $token !== '' && hash_equals($expected, $token);
    }

    public static function fromRequest(Request $request): ?string
    {
        $header = $request->header('x-csrf-token');
        if ($header !== '') {
            return $header;
        }
        $input = $request->input();
        $value = $input['_csrf'] ?? $input['csrf_token'] ?? null;
        return is_string($value) ? $value : null;
    }
}
