<?php
declare(strict_types=1);

if (!defined('BASE_PATH')) {
    define('BASE_PATH', __DIR__);
}

require_once BASE_PATH . '/Helper.php';

spl_autoload_register(static function (string $class): void {
    $prefixes = [
        'App\\Controller\\' => BASE_PATH . '/Controller/',
        'App\\Model\\' => BASE_PATH . '/Model/',
        'App\\Core\\' => BASE_PATH . '/Core/',
    ];
    foreach ($prefixes as $prefix => $directory) {
        if (!str_starts_with($class, $prefix)) {
            continue;
        }
        $relative = substr($class, strlen($prefix));
        if (preg_match('/^[A-Za-z0-9_\\\\]+$/', $relative) !== 1) {
            return;
        }
        $file = $directory . str_replace('\\', '/', $relative) . '.php';
        if (is_file($file)) {
            require $file;
        }
        return;
    }
});

load_env(BASE_PATH . '/.env');

$GLOBALS['__config'] = require BASE_PATH . '/config/config.php';

if (!defined('APP_BASE_PATH')) {
    $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    $base = str_ends_with($script, '/index.php') ? substr($script, 0, -strlen('/index.php')) : '';
    define('APP_BASE_PATH', $base === '' || $base === '/' ? '' : rtrim($base, '/'));
}

date_default_timezone_set((string) config('app.timezone', 'UTC'));

$debug = (bool) config('app.debug', false);
ini_set('display_errors', $debug ? '1' : '0');
ini_set('display_startup_errors', $debug ? '1' : '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);
