<?php
declare(strict_types=1);

namespace App\Controller;

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\GoogleClient;
use App\Core\Request;
use App\Core\Response;
use App\Model\User;
use Throwable;

final class AuthController extends BaseController
{
    public function me(Request $request): void
    {
        $user = Auth::user();
        Response::json([
            'data' => [
                'user' => $user === null ? null : $this->publicUser($user),
                'csrf_token' => Csrf::token(),
                'auth' => [
                    'mode' => (string) config('auth.mode', 'auto'),
                    'google_enabled' => Auth::googleEnabled(),
                    'demo_enabled' => Auth::demoEnabled(),
                ],
                'google_login_url' => Auth::googleEnabled() ? url('/auth/google') : null,
            ],
        ]);
    }

    public function demoLogin(Request $request): void
    {
        if (!$this->requireCsrf($request)) {
            return;
        }
        if (!Auth::demoEnabled()) {
            $this->fail(
                $request,
                403,
                'Demo sign-in is disabled',
                'Configure Google OAuth credentials, or set AUTH_MODE=demo to use demo sign-in.',
                'demo_disabled'
            );
            return;
        }
        $email = strtolower(trim($request->inputString('email', 'alex@example.com')));
        $allowed = array_map(
            static fn (mixed $value): string => strtolower(trim((string) $value)),
            (array) config('auth.demo_users', [])
        );
        $user = in_array($email, $allowed, true) ? User::findByEmail($email) : null;
        if ($user === null || $user['google_sub'] !== null) {
            $this->fail(
                $request,
                422,
                'Demo account unavailable',
                'Choose one of the listed demo accounts, or run "php database/setup.php" to seed the demo data.',
                'demo_user_unavailable'
            );
            return;
        }
        Auth::login($user);
        $this->redirectAfterLogin($request);
    }

    public function logout(Request $request): void
    {
        if (!$this->requireCsrf($request)) {
            return;
        }
        Auth::logout();
        Response::redirect(url('/'), 303);
    }

    public function googleStart(Request $request): void
    {
        if (!Auth::googleEnabled()) {
            $this->fail($request, 404, 'Google sign-in unavailable', 'Google OAuth is not configured for this application.', 'google_unavailable');
            return;
        }
        $client = new GoogleClient();
        $state = bin2hex(random_bytes(24));
        $redirect = $request->query('redirect', '/');
        $_SESSION['oauth'] = [
            'state' => $state,
            'verifier' => $client->generateCodeVerifier(),
            'redirect' => is_string($redirect) && is_safe_redirect($redirect) ? $redirect : '/',
            'started_at' => time(),
        ];
        Response::redirect($client->authorizeUrl($state, $_SESSION['oauth']['verifier']), 302);
    }

    public function googleCallback(Request $request): void
    {
        if (!Auth::googleEnabled()) {
            $this->fail($request, 404, 'Google sign-in unavailable', 'Google OAuth is not configured for this application.', 'google_unavailable');
            return;
        }
        $pending = $_SESSION['oauth'] ?? null;
        unset($_SESSION['oauth']);

        $state = $request->query('state');
        $code = $request->query('code');
        $error = $request->query('error');
        if (is_string($error) && $error !== '') {
            $this->fail($request, 400, 'Google sign-in cancelled', 'Google returned an authorization error. Please try again.', 'oauth_denied');
            return;
        }
        if (!is_array($pending) || !is_string($state) || $state === '' || !hash_equals((string) ($pending['state'] ?? ''), $state)) {
            $this->fail($request, 400, 'Sign-in could not be verified', 'The sign-in attempt expired or the security state did not match. Please try again.', 'oauth_state_mismatch');
            return;
        }
        if ((time() - (int) ($pending['started_at'] ?? 0)) > 300) {
            $this->fail($request, 400, 'Sign-in timed out', 'The sign-in attempt took too long. Please try again.', 'oauth_expired');
            return;
        }
        if (!is_string($code) || $code === '') {
            $this->fail($request, 400, 'Missing authorization code', 'Google did not return an authorization code. Please try again.', 'oauth_missing_code');
            return;
        }
        try {
            $profile = (new GoogleClient())->fetchProfile($code, (string) ($pending['verifier'] ?? ''));
            $user = User::findOrCreateFromGoogle($profile);
        } catch (Throwable $e) {
            error_log('[php-mvc-api-starter] Google sign-in failed: ' . $e->getMessage());
            $this->fail($request, 502, 'Google sign-in failed', 'We could not verify your Google account. Please try again.', 'oauth_failed');
            return;
        }
        Auth::login($user);
        $redirect = $pending['redirect'] ?? '/';
        Response::redirect(url(is_string($redirect) && is_safe_redirect($redirect) ? $redirect : '/'), 303);
    }

    private function redirectAfterLogin(Request $request): void
    {
        $redirect = $request->inputString('redirect', '/');
        if (!is_safe_redirect($redirect)) {
            $redirect = '/';
        }
        Response::redirect(url($redirect), 303);
    }
}
