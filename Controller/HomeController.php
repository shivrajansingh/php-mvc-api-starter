<?php
declare(strict_types=1);

namespace App\Controller;

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Request;
use App\Core\Response;
use App\Model\User;

final class HomeController extends BaseController
{
    public function index(Request $request): void
    {
        $user = Auth::user();
        $auth = [
            'mode' => (string) config('auth.mode', 'auto'),
            'google_enabled' => Auth::googleEnabled(),
            'demo_enabled' => Auth::demoEnabled(),
            'google_url' => url('/auth/google'),
            'demo_url' => url('/auth/demo'),
        ];
        $demoUsers = [];
        if ($auth['demo_enabled']) {
            foreach ((array) config('auth.demo_users', []) as $email) {
                $demo = User::findByEmail((string) $email);
                if ($demo !== null && $demo['google_sub'] === null) {
                    $demoUsers[] = ['email' => (string) $demo['email'], 'name' => (string) $demo['name']];
                }
            }
        }
        Response::html(view('home', [
            'title' => $user === null ? 'Welcome' : 'Your notes',
            'user' => $user,
            'authenticated' => $user !== null,
            'csrf' => Csrf::token(),
            'auth' => $auth,
            'demoUsers' => $demoUsers,
        ]));
    }

    public function health(Request $request): void
    {
        Response::json([
            'data' => [
                'status' => 'ok',
                'app' => (string) config('app.name'),
                'time' => gmdate('c'),
            ],
        ]);
    }
}
