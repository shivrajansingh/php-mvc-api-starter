<?php
/**
 * Reference configuration for PHP MVC API Starter (documentation only).
 *
 * The application loads config/config.php, which reads these settings from
 * environment variables and an optional .env file. Copy the keys you need
 * into .env and replace every placeholder with your own values.
 * Never commit real credentials.
 */
return [
    'app' => [
        'name' => 'PHP MVC API Starter',
        'env' => 'local', // local | production
        'debug' => false,
        'url' => 'http://localhost:8000',
        'timezone' => 'UTC',
    ],
    'auth' => [
        'mode' => 'auto', // auto | google | demo
        'demo_users' => ['alex@example.com', 'jordan@example.com'],
        'google' => [
            'client_id' => '000000000000-xxxxxxxxxxxxxxxx.apps.googleusercontent.com',
            'client_secret' => 'replace-with-your-google-client-secret',
            'redirect_uri' => 'http://localhost:8000/auth/google/callback',
        ],
    ],
    'database' => [
        'connection' => 'sqlite', // sqlite | mysql
        'database' => 'storage/app.sqlite', // SQLite file path, or MySQL database name
        'host' => '127.0.0.1',
        'port' => 3306,
        'username' => 'your_db_user',
        'password' => 'your_db_password',
        'charset' => 'utf8mb4',
    ],
    'session' => [
        'name' => 'php_mvc_api_session',
        'secure' => null, // null = auto-detect HTTPS, true behind a TLS-terminating proxy
    ],
];
