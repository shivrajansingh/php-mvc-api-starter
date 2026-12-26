<?php
declare(strict_types=1);

// When served by the PHP built-in server as a router script, let real static
// files under public/ be served directly by the web server.
if (PHP_SAPI === 'cli-server') {
    $requestPath = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
    $requestPath = is_string($requestPath) ? rawurldecode($requestPath) : '/';
    $docRoot = realpath(__DIR__);
    $candidate = realpath(__DIR__ . $requestPath);
    if ($docRoot !== false && $candidate !== false && is_file($candidate) && str_starts_with($candidate, $docRoot . DIRECTORY_SEPARATOR)) {
        return false;
    }
}

require dirname(__DIR__) . '/bootstrap.php';

use App\Core\Csrf;
use App\Core\Request;
use App\Core\Router;
use App\Core\Session;

Session::start();
Csrf::token();

$router = new Router();
require BASE_PATH . '/routes.php';
$router->dispatch(Request::capture());
