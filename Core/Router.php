<?php
declare(strict_types=1);

namespace App\Core;

use Throwable;

final class Router
{
    /** @var array<int, array{method: string, regex: string, handler: array{0: class-string, 1: string}}> */
    private array $routes = [];

    public function add(string|array $methods, string $pattern, array $handler): void
    {
        foreach ((array) $methods as $method) {
            $this->routes[] = [
                'method' => strtoupper((string) $method),
                'regex' => $this->compile($pattern),
                'handler' => $handler,
            ];
        }
    }

    public function get(string $pattern, array $handler): void
    {
        $this->add('GET', $pattern, $handler);
    }

    public function post(string $pattern, array $handler): void
    {
        $this->add('POST', $pattern, $handler);
    }

    public function put(string $pattern, array $handler): void
    {
        $this->add('PUT', $pattern, $handler);
    }

    public function patch(string $pattern, array $handler): void
    {
        $this->add('PATCH', $pattern, $handler);
    }

    public function delete(string $pattern, array $handler): void
    {
        $this->add('DELETE', $pattern, $handler);
    }

    private function compile(string $pattern): string
    {
        $regex = '';
        $offset = 0;
        preg_match_all('#\{([A-Za-z_][A-Za-z0-9_]*)\}#', $pattern, $matches, PREG_OFFSET_CAPTURE);
        foreach ($matches[0] as $index => $match) {
            $regex .= preg_quote(substr($pattern, $offset, $match[1] - $offset), '#');
            $regex .= '(?P<' . $matches[1][$index][0] . '>[^/]+)';
            $offset = $match[1] + strlen($match[0]);
        }
        $regex .= preg_quote(substr($pattern, $offset), '#');
        return '#^' . $regex . '$#';
    }

    public function dispatch(Request $request): void
    {
        $allowed = [];
        foreach ($this->routes as $route) {
            if (preg_match($route['regex'], $request->path, $matches) !== 1) {
                continue;
            }
            if ($route['method'] !== $request->method) {
                $allowed[] = $route['method'];
                continue;
            }
            $params = array_filter($matches, 'is_string', ARRAY_FILTER_USE_KEY);
            try {
                [$class, $method] = $route['handler'];
                $controller = new $class();
                $controller->$method($request, $params);
            } catch (Throwable $e) {
                $this->handleException($e, $request);
            }
            return;
        }

        if ($allowed !== []) {
            $allowed = array_values(array_unique($allowed));
            header('Allow: ' . implode(', ', $allowed));
            if (str_starts_with($request->path, '/api/')) {
                Response::json(['error' => ['code' => 'method_not_allowed', 'message' => 'This method is not allowed for the requested endpoint.']], 405);
            } else {
                Response::html(view('error', [
                    'title' => 'Method not allowed',
                    'code' => 405,
                    'message' => 'This request method is not supported for the page you requested.',
                    'authenticated' => false,
                ]), 405);
            }
            return;
        }

        if (str_starts_with($request->path, '/api/')) {
            Response::json(['error' => ['code' => 'not_found', 'message' => 'The requested endpoint does not exist.']], 404);
            return;
        }
        Response::html(view('error', [
            'title' => 'Page not found',
            'code' => 404,
            'message' => 'The page you requested could not be found.',
            'authenticated' => false,
        ]), 404);
    }

    private function handleException(Throwable $e, Request $request): void
    {
        error_log(sprintf(
            '[php-mvc-api-starter] %s: %s in %s:%d',
            $e::class,
            $e->getMessage(),
            $e->getFile(),
            $e->getLine()
        ));
        $debug = (bool) config('app.debug', false);
        $message = $debug ? $e->getMessage() : 'An unexpected error occurred.';
        if (str_starts_with($request->path, '/api/')) {
            Response::json(['error' => ['code' => 'server_error', 'message' => $message]], 500);
            return;
        }
        Response::html(view('error', [
            'title' => 'Server error',
            'code' => 500,
            'message' => $message,
            'authenticated' => false,
        ]), 500);
    }
}
