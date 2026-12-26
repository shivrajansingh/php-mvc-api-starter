<?php
declare(strict_types=1);

$bool = static function (string $key, bool $default): bool {
    $value = env($key);
    if ($value === null) {
        return $default;
    }
    $parsed = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
    return $parsed ?? $default;
};

$appEnv = (string) env('APP_ENV', 'local');
if (!in_array($appEnv, ['local', 'production'], true)) {
    $appEnv = 'production';
}

$authMode = strtolower((string) env('AUTH_MODE', 'auto'));
if (!in_array($authMode, ['auto', 'google', 'demo'], true)) {
    $authMode = 'auto';
}

$demoUsers = env('DEMO_USERS');
if ($demoUsers === null) {
    $demoUsers = ['alex@example.com', 'jordan@example.com'];
} else {
    $demoUsers = array_values(array_filter(array_map(
        static fn (string $email): string => strtolower(trim($email)),
        explode(',', $demoUsers)
    ), static fn (string $email): bool => $email !== ''));
}

$appUrl = rtrim((string) env('APP_URL', 'http://localhost:8000'), '/');

return [
    'app' => [
        'name' => (string) env('APP_NAME', 'PHP MVC API Starter'),
        'env' => $appEnv,
        'debug' => $bool('APP_DEBUG', false),
        'url' => $appUrl,
        'timezone' => (string) env('APP_TIMEZONE', 'UTC'),
    ],
    'auth' => [
        'mode' => $authMode,
        'demo_users' => $demoUsers,
        'google' => [
            'client_id' => (string) env('GOOGLE_CLIENT_ID', ''),
            'client_secret' => (string) env('GOOGLE_CLIENT_SECRET', ''),
            'redirect_uri' => (string) env('GOOGLE_REDIRECT_URI', $appUrl . '/auth/google/callback'),
        ],
    ],
    'database' => [
        'connection' => strtolower((string) env('DB_CONNECTION', 'sqlite')),
        'database' => (string) env('DB_DATABASE', 'storage/app.sqlite'),
        'host' => (string) env('DB_HOST', '127.0.0.1'),
        'port' => (int) env('DB_PORT', '3306'),
        'username' => (string) env('DB_USERNAME', ''),
        'password' => (string) env('DB_PASSWORD', ''),
        'charset' => (string) env('DB_CHARSET', 'utf8mb4'),
    ],
    'session' => [
        'name' => (string) env('SESSION_NAME', 'php_mvc_api_session'),
        'secure' => env('SESSION_SECURE'),
    ],
];
