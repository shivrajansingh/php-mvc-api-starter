<?php
declare(strict_types=1);

namespace App\Core;

use App\Model\User;

final class Auth
{
    private static ?array $user = null;
    private static bool $resolved = false;

    public static function user(): ?array
    {
        if (self::$resolved) {
            return self::$user;
        }
        self::$resolved = true;
        $id = $_SESSION['user_id'] ?? null;
        if (!is_int($id) && !(is_string($id) && ctype_digit($id))) {
            return self::$user = null;
        }
        $user = User::find((int) $id);
        if ($user === null) {
            unset($_SESSION['user_id']);
            return self::$user = null;
        }
        return self::$user = $user;
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function login(array $user): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            Session::start();
        }
        session_regenerate_id(true);
        $_SESSION['user_id'] = (int) $user['id'];
        Csrf::rotate();
        self::$user = $user;
        self::$resolved = true;
    }

    public static function logout(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            Session::start();
        }
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires' => time() - 42000,
                'path' => $params['path'],
                'domain' => $params['domain'],
                'secure' => $params['secure'],
                'httponly' => $params['httponly'],
                'samesite' => $params['samesite'] ?? 'Lax',
            ]);
        }
        session_destroy();
        self::$user = null;
        self::$resolved = true;
    }

    public static function googleConfigured(): bool
    {
        return trim((string) config('auth.google.client_id')) !== ''
            && trim((string) config('auth.google.client_secret')) !== '';
    }

    public static function googleEnabled(): bool
    {
        if ((string) config('auth.mode', 'auto') === 'demo') {
            return false;
        }
        return self::googleConfigured();
    }

    /**
     * Demo sign-in is available when explicitly requested, or in "auto" mode
     * without Google credentials outside production.
     */
    public static function demoEnabled(): bool
    {
        $mode = (string) config('auth.mode', 'auto');
        if ($mode === 'google') {
            return false;
        }
        if ($mode === 'demo') {
            return true;
        }
        return !self::googleConfigured() && (string) config('app.env', 'local') !== 'production';
    }
}
