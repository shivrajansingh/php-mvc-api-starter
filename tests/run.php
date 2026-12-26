<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$root = dirname(__DIR__);
$tempDb = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'php-mvc-unit-' . bin2hex(random_bytes(6)) . '.sqlite';
putenv('DB_CONNECTION=sqlite');
putenv('DB_DATABASE=' . $tempDb);
putenv('APP_ENV=local');
putenv('AUTH_MODE=auto');
putenv('GOOGLE_CLIENT_ID=');
putenv('GOOGLE_CLIENT_SECRET=');
putenv('DEMO_USERS=alex@example.com,jordan@example.com');

require $root . '/bootstrap.php';

use App\Core\Auth;
use App\Core\GoogleClient;
use App\Model\Database;
use App\Model\Note;
use App\Model\User;

$passed = 0;
$failures = [];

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

try {
    echo "Helpers\n";
    check(e('<script>alert("x")</script>') === '&lt;script&gt;alert(&quot;x&quot;)&lt;/script&gt;', 'e() escapes HTML special characters');
    check(e("O'Reilly & Sons") === 'O&#039;Reilly &amp; Sons', 'e() escapes quotes and ampersands');
    check(e(null) === '', 'e() renders null as empty string');
    check(valid_email('alex@example.com') === true, 'valid_email() accepts a normal address');
    check(valid_email('not-an-email') === false, 'valid_email() rejects malformed input');
    check(str_len('hello') === 5, 'str_len() counts ASCII characters');
    check(url('/') === '/', 'url() resolves the site root with an empty base path');
    check(url('/api/notes') === '/api/notes', 'url() prefixes a leading slash once');
    check(url('assets/app.css') === '/assets/app.css', 'url() normalises paths without a leading slash');

    check(is_safe_redirect('/') === true, 'redirect: / is allowed');
    check(is_safe_redirect('/notes?filter=recent#top') === true, 'redirect: local path with query and fragment is allowed');
    check(is_safe_redirect('//evil.example') === false, 'redirect: protocol-relative URL is rejected');
    check(is_safe_redirect('https://evil.example') === false, 'redirect: absolute URL is rejected');
    check(is_safe_redirect('javascript:alert(1)') === false, 'redirect: javascript scheme is rejected');
    check(is_safe_redirect('/\\evil.example') === false, 'redirect: backslash path is rejected');
    check(is_safe_redirect("/notes\r\nX-Injected: 1") === false, 'redirect: header injection characters are rejected');
    check(is_safe_redirect('notes') === false, 'redirect: relative path without leading slash is rejected');
    check(is_safe_redirect('') === false, 'redirect: empty target is rejected');

    $envFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'php-mvc-env-' . bin2hex(random_bytes(4)) . '.env';
    file_put_contents($envFile, implode("\n", [
        '# comment line',
        'PLAIN=value',
        'QUOTED="value with spaces # not a comment"',
        "SINGLE='single value'",
        'WITH_COMMENT=value # trailing comment',
        'export EXPORTED=exported-value',
        'EQUALS=a=b=c',
        'EMPTY=',
        'not a valid line',
    ]));
    $parsed = parse_env_file($envFile);
    check(($parsed['PLAIN'] ?? null) === 'value', 'env parser reads plain values');
    check(($parsed['QUOTED'] ?? null) === 'value with spaces # not a comment', 'env parser keeps hashes inside double quotes');
    check(($parsed['SINGLE'] ?? null) === 'single value', 'env parser reads single-quoted values');
    check(($parsed['WITH_COMMENT'] ?? null) === 'value', 'env parser strips trailing comments');
    check(($parsed['EXPORTED'] ?? null) === 'exported-value', 'env parser accepts the export prefix');
    check(($parsed['EQUALS'] ?? null) === 'a=b=c', 'env parser keeps equals signs in values');
    check(($parsed['EMPTY'] ?? null) === '', 'env parser keeps empty values');
    check(count($parsed) === 7, 'env parser ignores comments and malformed lines');

    putenv('EXISTING_KEY=keep');
    putenv('NEW_KEY');
    file_put_contents($envFile, "EXISTING_KEY=override\nNEW_KEY=added\n");
    load_env($envFile);
    check(env('EXISTING_KEY') === 'keep', 'load_env() never overrides a real environment variable');
    check(env('NEW_KEY') === 'added', 'load_env() loads keys that are not set yet');
    putenv('NEW_KEY');
    unset($_ENV['NEW_KEY'], $_SERVER['NEW_KEY']);
    @unlink($envFile);

    check(config('app.name') === 'PHP MVC API Starter', 'default application name is the generic brand');
    check(config('database.connection') === 'sqlite', 'SQLite is the default database driver');
    check(is_file(Database::sqlitePath()) === false, 'SQLite file is not created before the first query');

    echo "Authentication mode resolution\n";
    check(Auth::googleEnabled() === false, 'Google sign-in is disabled without credentials');
    check(Auth::demoEnabled() === true, 'demo sign-in is enabled in local auto mode without credentials');
    $saved = $GLOBALS['__config'];
    $GLOBALS['__config']['app']['env'] = 'production';
    check(Auth::demoEnabled() === false, 'production auto mode disables demo sign-in without credentials');
    $GLOBALS['__config']['auth']['mode'] = 'demo';
    check(Auth::demoEnabled() === true, 'explicit demo mode is honoured even in production');
    $GLOBALS['__config']['auth']['mode'] = 'google';
    check(Auth::demoEnabled() === false, 'explicit google mode disables demo sign-in');
    $GLOBALS['__config']['auth']['mode'] = 'auto';
    $GLOBALS['__config']['auth']['google']['client_id'] = 'test-client-id';
    $GLOBALS['__config']['auth']['google']['client_secret'] = 'test-client-secret';
    check(Auth::googleEnabled() === true, 'Google sign-in turns on when a client ID and secret are present');
    check(Auth::demoEnabled() === false, 'demo sign-in turns off when Google credentials are present in auto mode');
    $GLOBALS['__config'] = $saved;

    echo "Google OAuth URL\n";
    $google = new GoogleClient('test-client-id', 'test-client-secret', 'http://localhost:8000/auth/google/callback');
    $verifier = $google->generateCodeVerifier();
    check(strlen($verifier) >= 43 && preg_match('/^[A-Za-z0-9\-_]+$/', $verifier) === 1, 'PKCE verifier is URL-safe and long enough');
    $authorize = $google->authorizeUrl('state-value', $verifier);
    $parts = parse_url($authorize);
    parse_str($parts['query'] ?? '', $query);
    check(($parts['scheme'] ?? '') === 'https' && ($parts['host'] ?? '') === 'accounts.google.com', 'authorize URL targets Google over HTTPS');
    check(($query['response_type'] ?? '') === 'code', 'authorize URL requests an authorization code');
    check(($query['code_challenge_method'] ?? '') === 'S256' && ($query['code_challenge'] ?? '') !== '', 'authorize URL uses PKCE S256');
    check(($query['state'] ?? '') === 'state-value', 'authorize URL carries the OAuth state');
    check(($query['redirect_uri'] ?? '') === 'http://localhost:8000/auth/google/callback', 'authorize URL carries the configured redirect URI');
    check(($query['scope'] ?? '') === 'openid email profile', 'authorize URL requests minimal OpenID scopes');
    check(!isset($query['client_secret']) && !str_contains($authorize, 'test-client-secret'), 'client secret is never placed in the authorize URL');

    echo "Database, users and notes (SQLite)\n";
    $alex = User::findByEmail('alex@example.com');
    $jordan = User::findByEmail('jordan@example.com');
    check($alex !== null && $alex['name'] === 'Alex Morgan', 'seed user Alex Morgan exists');
    check($jordan !== null && $jordan['name'] === 'Jordan Lee', 'seed user Jordan Lee exists');
    check($alex['google_sub'] === null, 'seed users are not linked to Google');
    check(User::findByEmail("' OR '1'='1") === null, 'email lookup is injection-safe');
    check(count(Note::forUser((int) $alex['id'])) === 2, 'Alex owns two seeded notes');
    check(count(Note::forUser((int) $jordan['id'])) === 1, 'Jordan owns one seeded note');

    $note = Note::create((int) $alex['id'], 'Unit note', 'Body text');
    check((int) $note['id'] > 0 && $note['title'] === 'Unit note', 'note can be created');
    check(Note::findForUser((int) $note['id'], (int) $jordan['id']) === null, 'notes are scoped to their owner');
    $updated = Note::update((int) $note['id'], (int) $alex['id'], 'Unit note v2', 'Body v2');
    check($updated !== null && $updated['title'] === 'Unit note v2' && $updated['body'] === 'Body v2', 'owner can update a note');
    check(Note::update((int) $note['id'], (int) $jordan['id'], 'Hijacked', 'Hijacked') === null, 'another user cannot update the note');
    check(Note::delete((int) $note['id'], (int) $jordan['id']) === false, 'another user cannot delete the note');
    check(Note::delete((int) $note['id'], (int) $alex['id']) === true, 'owner can delete the note');
    check(Note::findForUser((int) $note['id'], (int) $alex['id']) === null, 'deleted note is gone');

    $googleUser = User::findOrCreateFromGoogle(['sub' => 'google-sub-1', 'email' => 'casey@example.org', 'name' => 'Casey Example', 'email_verified' => true]);
    $googleAgain = User::findOrCreateFromGoogle(['sub' => 'google-sub-1', 'email' => 'casey@example.org', 'name' => 'Casey Renamed', 'email_verified' => true]);
    check((int) $googleAgain['id'] === (int) $googleUser['id'] && $googleAgain['name'] === 'Casey Renamed', 'Google subject match logs in the same user and syncs the name');
    $linkedJordan = User::findOrCreateFromGoogle(['sub' => 'google-sub-2', 'email' => 'jordan@example.com', 'name' => 'Jordan Lee', 'email_verified' => true]);
    check((int) $linkedJordan['id'] === (int) $jordan['id'] && $linkedJordan['google_sub'] === 'google-sub-2', 'verified Google email links to an existing unlinked account');

    $unverifiedRejected = false;
    try {
        User::findOrCreateFromGoogle(['sub' => 'google-sub-3', 'email' => 'unverified@example.org', 'name' => 'Unverified', 'email_verified' => false]);
    } catch (RuntimeException $e) {
        $unverifiedRejected = true;
    }
    check($unverifiedRejected === true, 'unverified Google email addresses are rejected');

    $conflictRejected = false;
    try {
        User::findOrCreateFromGoogle(['sub' => 'google-sub-9', 'email' => 'jordan@example.com', 'name' => 'Jordan Lee', 'email_verified' => true]);
    } catch (RuntimeException $e) {
        $conflictRejected = true;
    }
    check($conflictRejected === true, 'email already linked to another Google account is rejected');
} catch (Throwable $e) {
    $failures[] = 'unexpected exception: ' . $e->getMessage();
    echo ' FAIL unexpected exception: ' . $e->getMessage() . "\n";
}

Database::reset();
foreach ([$tempDb, $tempDb . '-journal', $tempDb . '-wal', $tempDb . '-shm'] as $file) {
    if (is_file($file)) {
        @unlink($file);
    }
}

echo "\n" . $passed . ' passed, ' . count($failures) . " failed\n";
exit($failures === [] ? 0 : 1);
