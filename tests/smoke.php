<?php
declare(strict_types=1);

/**
 * End-to-end HTTP smoke test. Starts the app with PHP's built-in server on a
 * free local port, using a temporary SQLite database, and exercises the main
 * flows: demo auth, CSRF, notes CRUD, ownership checks, open-redirect and
 * XSS/injection probes, security headers, static files, and production mode.
 *
 * Requires the curl extension. Usage: php tests/smoke.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$root = dirname(__DIR__);
$php = PHP_BINARY;
$passed = 0;
$failures = [];
$browsers = [];
$servers = [];

function check(bool $condition, string $label): void
{
    global $passed, $failures;
    if ($condition) {
        $passed++;
        echo "  ok  {$label}\n";
        return;
    }
    $failures[] = $label;
    echo " FAIL {$label}\n";
}

final class Browser
{
    private string $cookieJar;

    public function __construct(public readonly string $baseUrl)
    {
        $this->cookieJar = (string) tempnam(sys_get_temp_dir(), 'php-mvc-cookie-');
    }

    public function request(string $method, string $path, array $options = []): array
    {
        $headers = $options['headers'] ?? [];
        $curlOptions = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_COOKIEJAR => $this->cookieJar,
            CURLOPT_COOKIEFILE => $this->cookieJar,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_CONNECTTIMEOUT => 5,
        ];
        if (defined('CURLOPT_PATH_AS_IS')) {
            $curlOptions[CURLOPT_PATH_AS_IS] = true;
        }
        if (array_key_exists('json', $options)) {
            $headers[] = 'Content-Type: application/json';
            $curlOptions[CURLOPT_POSTFIELDS] = json_encode($options['json']);
        } elseif (array_key_exists('form', $options)) {
            $curlOptions[CURLOPT_POSTFIELDS] = http_build_query($options['form']);
            $headers[] = 'Content-Type: application/x-www-form-urlencoded';
        }
        $responseHeaders = [];
        $curlOptions[CURLOPT_HTTPHEADER] = $headers;
        $curlOptions[CURLOPT_HEADERFUNCTION] = static function ($handle, string $line) use (&$responseHeaders): int {
            $separator = strpos($line, ':');
            if ($separator !== false) {
                $responseHeaders[strtolower(trim(substr($line, 0, $separator)))] = trim(substr($line, $separator + 1));
            }
            return strlen($line);
        };
        $handle = curl_init($this->baseUrl . $path);
        curl_setopt_array($handle, $curlOptions);
        curl_setopt($handle, CURLOPT_CUSTOMREQUEST, $method);
        $body = curl_exec($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        $error = curl_error($handle);
        curl_close($handle);
        $body = is_string($body) ? $body : '';
        return [
            'status' => $status,
            'body' => $body,
            'json' => json_decode($body, true),
            'headers' => $responseHeaders,
            'error' => $error,
        ];
    }

    public function cookie(string $name): ?string
    {
        $lines = @file($this->cookieJar, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
        $value = null;
        foreach ($lines as $line) {
            $line = ltrim($line, '#');
            if (str_starts_with($line, 'HttpOnly_')) {
                $line = substr($line, 9);
            }
            $parts = explode("\t", $line);
            if (count($parts) >= 7 && $parts[5] === $name) {
                $value = $parts[6];
            }
        }
        return $value;
    }

    public function close(): void
    {
        if (is_file($this->cookieJar)) {
            @unlink($this->cookieJar);
        }
    }
}

function csrf_from_html(string $html): string
{
    if (preg_match('/<meta name="csrf-token" content="([^"]+)"/', $html, $matches) === 1) {
        return html_entity_decode($matches[1], ENT_QUOTES);
    }
    return '';
}

function start_server(string $php, string $root, array $overrides = []): array
{
    $probe = @stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
    if ($probe === false) {
        throw new RuntimeException('Could not reserve a local port: ' . $errstr);
    }
    $name = (string) stream_socket_get_name($probe, false);
    fclose($probe);
    $port = (int) substr($name, (int) strrpos($name, ':') + 1);

    $token = bin2hex(random_bytes(6));
    $temp = sys_get_temp_dir() . DIRECTORY_SEPARATOR;
    $dbPath = $temp . 'php-mvc-smoke-' . $token . '.sqlite';
    $logOut = $temp . 'php-mvc-smoke-' . $token . '.out.log';
    $logErr = $temp . 'php-mvc-smoke-' . $token . '.err.log';

    $baseEnv = getenv();
    if (!is_array($baseEnv)) {
        $baseEnv = [];
    }
    $childEnv = array_merge($baseEnv, [
        'APP_ENV' => 'local',
        'APP_DEBUG' => 'false',
        'APP_URL' => 'http://127.0.0.1:' . $port,
        'AUTH_MODE' => 'auto',
        'DEMO_USERS' => 'alex@example.com,jordan@example.com',
        'GOOGLE_CLIENT_ID' => '',
        'GOOGLE_CLIENT_SECRET' => '',
        'GOOGLE_REDIRECT_URI' => 'http://127.0.0.1:' . $port . '/auth/google/callback',
        'DB_CONNECTION' => 'sqlite',
        'DB_DATABASE' => $dbPath,
        'SESSION_NAME' => 'php_mvc_api_session',
        'SESSION_SECURE' => 'false',
    ], $overrides);

    $command = [
        $php,
        '-d', 'display_errors=0',
        '-d', 'log_errors=1',
        '-S', '127.0.0.1:' . $port,
        '-t', $root . DIRECTORY_SEPARATOR . 'public',
        $root . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'index.php',
    ];
    $descriptors = [
        0 => ['pipe', 'r'],
        1 => ['file', $logOut, 'w'],
        2 => ['file', $logErr, 'w'],
    ];
    $process = proc_open($command, $descriptors, $pipes, $root, $childEnv);
    if (!is_resource($process)) {
        throw new RuntimeException('Could not start the PHP built-in server.');
    }
    fclose($pipes[0]);

    $deadline = microtime(true) + 8.0;
    $ready = false;
    while (microtime(true) < $deadline) {
        $status = proc_get_status($process);
        if (!$status['running']) {
            break;
        }
        $socket = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.2);
        if (is_resource($socket)) {
            fclose($socket);
            $ready = true;
            break;
        }
        usleep(100000);
    }
    $server = [
        'process' => $process,
        'base_url' => 'http://127.0.0.1:' . $port,
        'db' => $dbPath,
        'logs' => [$logOut, $logErr],
    ];
    if (!$ready) {
        $log = @file_get_contents($logErr) ?: '';
        stop_server($server);
        throw new RuntimeException('PHP built-in server did not start: ' . $log);
    }
    return $server;
}

function stop_server(array $server): string
{
    $status = proc_get_status($server['process']);
    if ($status['running']) {
        proc_terminate($server['process']);
        $deadline = microtime(true) + 3.0;
        while (microtime(true) < $deadline) {
            $status = proc_get_status($server['process']);
            if (!$status['running']) {
                break;
            }
            usleep(50000);
        }
    }
    proc_close($server['process']);
    $log = '';
    foreach ($server['logs'] as $file) {
        $log .= (string) @file_get_contents($file);
        if (is_file($file)) {
            @unlink($file);
        }
    }
    foreach ([$server['db'], $server['db'] . '-journal', $server['db'] . '-wal', $server['db'] . '-shm'] as $file) {
        if (is_file($file)) {
            @unlink($file);
        }
    }
    return $log;
}

if (!function_exists('curl_init')) {
    fwrite(STDERR, "The curl extension is required to run tests/smoke.php.\n");
    exit(1);
}

try {
    echo "Local demo server (APP_ENV=local, AUTH_MODE=auto, no Google credentials)\n";
    $server = start_server($php, $root);
    $servers[] = $server;
    $b = new Browser($server['base_url']);
    $browsers[] = $b;

    $r = $b->request('GET', '/api/health');
    check($r['status'] === 200, 'GET /api/health returns 200');
    check(($r['json']['data']['status'] ?? null) === 'ok', 'health payload reports status ok');
    check(($r['json']['data']['app'] ?? null) === 'PHP MVC API Starter', 'health payload reports the generic app name');
    check(($r['headers']['x-content-type-options'] ?? '') === 'nosniff', 'nosniff header is sent');
    check(!preg_match('/(Warning|Notice|Fatal error|Deprecated):/', $r['body']), 'health response has no PHP diagnostics');

    $r = $b->request('GET', '/');
    check($r['status'] === 200, 'GET / returns 200');
    check(str_contains($r['body'], 'PHP MVC API Starter'), 'home page shows the generic brand');
    check(str_contains($r['body'], 'Continue in demo mode'), 'home page offers demo sign-in');
    check(!str_contains($r['body'], 'Continue with Google'), 'Google button is hidden without credentials');
    check(str_contains(strtolower($r['headers']['content-security-policy'] ?? ''), "default-src 'self'"), 'CSP header is sent on HTML pages');
    check(($r['headers']['x-frame-options'] ?? '') === 'DENY', 'X-Frame-Options DENY is sent on HTML pages');
    check(!preg_match('/(Warning|Notice|Fatal error|Deprecated):/', $r['body']), 'home page has no PHP diagnostics');
    $sessionBefore = $b->cookie('php_mvc_api_session');
    check(is_string($sessionBefore) && $sessionBefore !== '', 'session cookie is issued');
    $guestCsrf = csrf_from_html($r['body']);
    check(strlen($guestCsrf) === 64, 'CSRF token is rendered in the page meta tag');

    $r = $b->request('POST', '/auth/demo', ['form' => ['email' => 'alex@example.com']]);
    check($r['status'] === 403, 'demo login without a CSRF token is rejected');

    $r = $b->request('GET', '/api/notes');
    check($r['status'] === 401 && ($r['json']['error']['code'] ?? '') === 'unauthenticated', 'guests cannot list notes');
    $r = $b->request('POST', '/api/notes', ['json' => ['title' => 'x', 'body' => 'y']]);
    check($r['status'] === 401, 'guests cannot create notes');

    $r = $b->request('GET', '/api/auth/me');
    check($r['status'] === 200 && is_array($r['json']) && array_key_exists('user', $r['json']['data'] ?? []) && $r['json']['data']['user'] === null, 'GET /api/auth/me returns a null user for guests');
    check(($r['json']['data']['auth']['demo_enabled'] ?? false) === true, 'demo mode is enabled in local auto mode');
    check(($r['json']['data']['auth']['google_enabled'] ?? true) === false, 'Google sign-in is disabled without credentials');
    $guestCsrf = (string) ($r['json']['data']['csrf_token'] ?? $guestCsrf);

    $r = $b->request('POST', '/auth/demo', ['form' => ['_csrf' => $guestCsrf, 'email' => 'mallory@example.com']]);
    check($r['status'] === 422, 'unknown demo account is rejected');

    $r = $b->request('POST', '/auth/demo', ['form' => ['_csrf' => $guestCsrf, 'email' => 'alex@example.com', 'redirect' => '/']]);
    check($r['status'] === 303 && ($r['headers']['location'] ?? '') === '/', 'demo login redirects home with 303');
    check($b->cookie('php_mvc_api_session') !== $sessionBefore, 'session ID is rotated on login');

    $r = $b->request('GET', '/api/auth/me');
    $alex = $r['json']['data']['user'] ?? [];
    $alexCsrf = (string) ($r['json']['data']['csrf_token'] ?? '');
    check(($alex['email'] ?? '') === 'alex@example.com' && ($alex['name'] ?? '') === 'Alex Morgan', 'signed-in user is the demo account');
    check($alexCsrf !== '' && $alexCsrf !== $guestCsrf, 'CSRF token is rotated after login');

    $r = $b->request('GET', '/');
    check($r['status'] === 200 && str_contains($r['body'], 'Alex Morgan') && str_contains($r['body'], 'data-authenticated="1"'), 'home page shows the signed-in user');
    check(str_contains($r['body'], 'id="note-form"'), 'home page renders the notes demo form');

    $r = $b->request('GET', '/api/notes');
    $notes = $r['json']['data'] ?? [];
    check($r['status'] === 200 && count($notes) === 2, 'Alex sees exactly the two seeded notes');

    $r = $b->request('GET', '/api/notes/3');
    check($r['status'] === 404, 'ownership: Alex cannot read Jordan\'s note');
    $r = $b->request('GET', '/api/notes/abc');
    check($r['status'] === 404, 'non-numeric note id returns 404');
    $r = $b->request('GET', '/api/notes/1%20OR%201%3D1');
    check($r['status'] === 404, 'SQL injection probe in the note id returns 404');

    $r = $b->request('POST', '/api/notes', ['json' => ['title' => 'No token', 'body' => 'x']]);
    check($r['status'] === 403 && ($r['json']['error']['code'] ?? '') === 'csrf_failed', 'API write without the CSRF header is rejected');
    $r = $b->request('POST', '/api/notes', ['headers' => ['X-CSRF-Token: wrong-token'], 'json' => ['title' => 'Wrong token', 'body' => 'x']]);
    check($r['status'] === 403, 'API write with a wrong CSRF token is rejected');
    $r = $b->request('POST', '/api/notes', ['headers' => ['X-CSRF-Token: ' . $alexCsrf], 'json' => ['title' => '   ', 'body' => 'x']]);
    check($r['status'] === 422 && isset($r['json']['error']['fields']['title']), 'blank title is rejected with field errors');
    $r = $b->request('POST', '/api/notes', ['headers' => ['X-CSRF-Token: ' . $alexCsrf], 'json' => ['title' => str_repeat('a', 121), 'body' => 'x']]);
    check($r['status'] === 422, 'overlong title is rejected');

    $payloadTitle = 'Smoke <script>alert("x")</script> note';
    $r = $b->request('POST', '/api/notes', ['headers' => ['X-CSRF-Token: ' . $alexCsrf], 'json' => ['title' => $payloadTitle, 'body' => 'Created by tests']]);
    $newId = (int) ($r['json']['data']['id'] ?? 0);
    check($r['status'] === 201 && $newId > 0, 'authenticated create returns 201 with an id');
    check(($r['json']['data']['title'] ?? '') === $payloadTitle, 'created note round-trips text in JSON');
    check(($r['headers']['location'] ?? '') === '/api/notes/' . $newId, 'create response includes a Location header');

    $r = $b->request('GET', '/api/notes/' . $newId);
    check($r['status'] === 200 && ($r['json']['data']['id'] ?? 0) === $newId, 'owner can read the created note');

    $r = $b->request('PATCH', '/api/notes/' . $newId, ['headers' => ['X-CSRF-Token: ' . $alexCsrf], 'json' => ['title' => 'Updated title']]);
    check($r['status'] === 200 && ($r['json']['data']['title'] ?? '') === 'Updated title' && ($r['json']['data']['body'] ?? '') === 'Created by tests', 'PATCH updates the title and keeps the body');
    $r = $b->request('PUT', '/api/notes/' . $newId, ['headers' => ['X-CSRF-Token: ' . $alexCsrf], 'json' => ['body' => 'Updated body']]);
    check($r['status'] === 200 && ($r['json']['data']['body'] ?? '') === 'Updated body' && ($r['json']['data']['title'] ?? '') === 'Updated title', 'PUT updates the body and keeps the title');
    $r = $b->request('PATCH', '/api/notes/' . $newId, ['headers' => ['X-CSRF-Token: ' . $alexCsrf], 'json' => ['unexpected' => 'field']]);
    check($r['status'] === 422, 'update without title or body is rejected');

    $r = $b->request('DELETE', '/api/notes/' . $newId);
    check($r['status'] === 403, 'delete without the CSRF header is rejected');
    $r = $b->request('DELETE', '/api/notes/' . $newId, ['headers' => ['X-CSRF-Token: ' . $alexCsrf]]);
    check($r['status'] === 204, 'owner can delete the note');
    $r = $b->request('GET', '/api/notes/' . $newId);
    check($r['status'] === 404, 'deleted note returns 404');

    $r = $b->request('GET', '/api/notes/1');
    check($r['status'] === 200 && str_contains($r['body'], 'Welcome to the starter'), 'seeded note still readable');
    check(!preg_match('/(Warning|Notice|Fatal error|Deprecated):/', $r['body']), 'JSON responses have no PHP diagnostics');

    $r = $b->request('DELETE', '/api/notes', ['headers' => ['X-CSRF-Token: ' . $alexCsrf]]);
    check($r['status'] === 405 && str_contains($r['headers']['allow'] ?? '', 'POST') && str_contains($r['headers']['allow'] ?? '', 'GET'), 'wrong method returns 405 with an Allow header');

    $r = $b->request('GET', '/api/unknown');
    check($r['status'] === 404 && ($r['json']['error']['code'] ?? '') === 'not_found', 'unknown API route returns JSON 404');
    $r = $b->request('GET', '/no-such-page');
    check($r['status'] === 404 && str_contains($r['body'], 'Page not found'), 'unknown page returns an HTML 404');

    $r = $b->request('GET', '/auth/google');
    check($r['status'] === 404, 'Google sign-in start is unavailable without credentials');
    $r = $b->request('GET', '/auth/google/callback?state=abc&code=xyz');
    check($r['status'] === 404, 'Google sign-in callback is unavailable without credentials');

    $r = $b->request('GET', '/assets/app.css');
    check($r['status'] === 200 && str_contains($r['headers']['content-type'] ?? '', 'text/css'), 'static CSS is served');
    $r = $b->request('GET', '/assets/app.js');
    check($r['status'] === 200 && str_contains($r['headers']['content-type'] ?? '', 'javascript'), 'static JavaScript is served');

    $r1 = $b->request('GET', '/../config/config.php');
    $r2 = $b->request('GET', '/%2e%2e/config/config.php');
    $r3 = $b->request('GET', '/.env');
    check($r1['status'] === 404 && $r2['status'] === 404 && $r3['status'] === 404, 'sensitive files outside public/ are not reachable');
    check(!str_contains($r1['body'] . $r2['body'] . $r3['body'], 'client_secret'), 'traversal probes do not leak configuration');

    $r = $b->request('POST', '/auth/logout');
    check($r['status'] === 403, 'logout requires a CSRF token');
    $r = $b->request('POST', '/auth/logout', ['form' => ['_csrf' => $alexCsrf]]);
    check($r['status'] === 303 && ($r['headers']['location'] ?? '') === '/', 'logout redirects home with 303');
    $r = $b->request('GET', '/api/notes');
    check($r['status'] === 401, 'notes require authentication after logout');

    $r = $b->request('GET', '/');
    $guestCsrf = csrf_from_html($r['body']);
    $r = $b->request('POST', '/auth/demo', ['form' => ['_csrf' => $guestCsrf, 'email' => 'jordan@example.com', 'redirect' => '//evil.example']]);
    check($r['status'] === 303 && ($r['headers']['location'] ?? '') === '/', 'external redirect target is ignored after login');
    $r = $b->request('GET', '/api/auth/me');
    $jordanCsrf = (string) ($r['json']['data']['csrf_token'] ?? '');
    check(($r['json']['data']['user']['email'] ?? '') === 'jordan@example.com', 'second demo account can sign in');
    $r = $b->request('GET', '/api/notes');
    $jordanNotes = $r['json']['data'] ?? [];
    check($r['status'] === 200 && count($jordanNotes) === 1 && ($jordanNotes[0]['title'] ?? '') === 'Jordan\'s private note', 'Jordan sees only the Jordan note');

    $r = $b->request('DELETE', '/api/notes/1', ['headers' => ['X-CSRF-Token: ' . $jordanCsrf]]);
    check($r['status'] === 404, 'ownership: Jordan cannot delete Alex\'s note');
    $r = $b->request('PATCH', '/api/notes/1', ['headers' => ['X-CSRF-Token: ' . $jordanCsrf], 'json' => ['title' => 'Hijacked']]);
    check($r['status'] === 404, 'ownership: Jordan cannot update Alex\'s note');

    $logs = stop_server($server);
    array_pop($servers);
    check(!preg_match('/PHP (Warning|Notice|Fatal error|Deprecated)|Uncaught/i', $logs), 'server log contains no PHP warnings or fatal errors');

    echo "\nGoogle configured mode (fake credentials, no network calls)\n";
    $googleServer = start_server($php, $root, [
        'APP_ENV' => 'local',
        'GOOGLE_CLIENT_ID' => 'test-client-id.apps.googleusercontent.com',
        'GOOGLE_CLIENT_SECRET' => 'test-client-secret',
    ]);
    $servers[] = $googleServer;
    $gb = new Browser($googleServer['base_url']);
    $browsers[] = $gb;
    $r = $gb->request('GET', '/api/auth/me');
    check(($r['json']['data']['auth']['google_enabled'] ?? false) === true, 'Google sign-in is enabled when credentials are present');
    check(($r['json']['data']['auth']['demo_enabled'] ?? true) === false, 'demo sign-in is disabled when Google credentials are present in auto mode');
    $r = $gb->request('GET', '/');
    check($r['status'] === 200 && str_contains($r['body'], 'Continue with Google') && !str_contains($r['body'], 'Continue in demo mode'), 'home page offers Google and hides the demo form');
    $csrf = csrf_from_html($r['body']);
    $r = $gb->request('POST', '/auth/demo', ['form' => ['_csrf' => $csrf, 'email' => 'alex@example.com']]);
    check($r['status'] === 403, 'demo login endpoint refuses sign-in while Google mode is active');
    $r = $gb->request('GET', '/auth/google');
    $location = (string) ($r['headers']['location'] ?? '');
    $parts = parse_url($location);
    parse_str($parts['query'] ?? '', $query);
    $googlePort = parse_url($googleServer['base_url'], PHP_URL_PORT);
    check($r['status'] === 302 && ($parts['host'] ?? '') === 'accounts.google.com', 'GET /auth/google redirects to Google');
    check(($query['client_id'] ?? '') === 'test-client-id.apps.googleusercontent.com' && ($query['redirect_uri'] ?? '') === 'http://127.0.0.1:' . $googlePort . '/auth/google/callback', 'authorize redirect carries the client id and callback URI');
    check(($query['code_challenge_method'] ?? '') === 'S256' && strlen((string) ($query['code_challenge'] ?? '')) >= 43 && strlen((string) ($query['state'] ?? '')) >= 32, 'authorize redirect uses PKCE S256 and a random state');
    check(!str_contains($location, 'test-client-secret') && !isset($query['client_secret']), 'authorize redirect never exposes the client secret');
    $state = (string) ($query['state'] ?? '');
    $r = $gb->request('GET', '/auth/google/callback?state=wrong-state&code=fake-code');
    check($r['status'] === 400, 'OAuth callback rejects a mismatched state before any token exchange');
    $r = $gb->request('GET', '/auth/google/callback?state=' . rawurlencode($state) . '&code=fake-code');
    check($r['status'] === 400, 'OAuth state is single-use and rejected after a failed attempt');
    $r = $gb->request('GET', '/api/notes');
    check($r['status'] === 401, 'failed OAuth callback does not create a session');
    $logs = stop_server($googleServer);
    array_pop($servers);
    check(!preg_match('/PHP (Warning|Notice|Fatal error|Deprecated)|Uncaught/i', $logs), 'Google-mode server log contains no PHP warnings or fatal errors');

    echo "\nProduction mode without Google credentials (APP_ENV=production, AUTH_MODE=auto)\n";
    $prodServer = start_server($php, $root, ['APP_ENV' => 'production']);
    $servers[] = $prodServer;
    $pb = new Browser($prodServer['base_url']);
    $browsers[] = $pb;

    $r = $pb->request('GET', '/api/auth/me');
    check($r['status'] === 200, 'production health: auth endpoint responds');
    check(($r['json']['data']['auth']['demo_enabled'] ?? true) === false, 'production auto mode disables demo sign-in without Google credentials');
    check(($r['json']['data']['auth']['google_enabled'] ?? true) === false, 'production auto mode reports Google sign-in disabled');
    $r = $pb->request('GET', '/');
    check($r['status'] === 200 && str_contains($r['body'], 'Authentication is not configured'), 'production home page explains that auth is not configured');
    check(!str_contains($r['body'], 'Continue in demo mode'), 'production home page does not offer demo sign-in');
    $prodCsrf = csrf_from_html($r['body']);
    $r = $pb->request('POST', '/auth/demo', ['form' => ['_csrf' => $prodCsrf, 'email' => 'alex@example.com']]);
    check($r['status'] === 403, 'production auto mode refuses demo login even with a valid CSRF token');
    $r = $pb->request('GET', '/api/notes');
    check($r['status'] === 401, 'production auto mode grants no session');
    $logs = stop_server($prodServer);
    array_pop($servers);
    check(!preg_match('/PHP (Warning|Notice|Fatal error|Deprecated)|Uncaught/i', $logs), 'production server log contains no PHP warnings or fatal errors');
} catch (Throwable $e) {
    $failures[] = 'unexpected exception: ' . $e->getMessage();
    echo ' FAIL unexpected exception: ' . $e->getMessage() . "\n";
} finally {
    foreach ($browsers as $browser) {
        $browser->close();
    }
    foreach ($servers as $server) {
        stop_server($server);
    }
}

echo "\n" . $passed . ' passed, ' . count($failures) . " failed\n";
exit($failures === [] ? 0 : 1);
