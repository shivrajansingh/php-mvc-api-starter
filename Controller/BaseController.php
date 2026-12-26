<?php
declare(strict_types=1);

namespace App\Controller;

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Request;
use App\Core\Response;

abstract class BaseController
{
    /**
     * Return the signed-in user or respond with HTTP 401 for JSON API routes.
     */
    protected function requireUser(Request $request): ?array
    {
        $user = Auth::user();
        if ($user === null) {
            Response::json(['error' => ['code' => 'unauthenticated', 'message' => 'Sign in to access this resource.']], 401);
            return null;
        }
        return $user;
    }

    /**
     * Verify the session CSRF token for state-changing requests.
     */
    protected function requireCsrf(Request $request): bool
    {
        if (Csrf::verify(Csrf::fromRequest($request))) {
            return true;
        }
        $this->fail(
            $request,
            403,
            'Request rejected',
            'Your session token is missing or invalid. Reload the page and try again.',
            'csrf_failed'
        );
        return false;
    }

    protected function fail(Request $request, int $status, string $title, string $message, string $apiCode = 'error'): void
    {
        if (str_starts_with($request->path, '/api/')) {
            Response::json(['error' => ['code' => $apiCode, 'message' => $message]], $status);
            return;
        }
        Response::html(view('error', [
            'title' => $title,
            'code' => $status,
            'message' => $message,
            'authenticated' => false,
        ]), $status);
    }

    protected function publicUser(array $user): array
    {
        return [
            'id' => (int) $user['id'],
            'email' => (string) $user['email'],
            'name' => (string) $user['name'],
        ];
    }
}
