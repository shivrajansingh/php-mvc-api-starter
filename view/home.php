<?php
/** @var array|null $user */
/** @var bool $authenticated */
/** @var string $csrf */
/** @var array $auth */
/** @var array $demoUsers */
include BASE_PATH . '/template/header.php';
?>
<main class="container page">
<?php if (!$authenticated): ?>
    <section class="hero">
        <p class="eyebrow">Core PHP · MVC · JSON API</p>
        <h1>PHP MVC API Starter</h1>
        <p class="lead">A small, framework-free PHP 8 starter for JSON APIs and server-rendered pages: explicit routing, PDO prepared statements, session auth with CSRF protection, optional Google OAuth 2.0, and a demo sign-in mode you can try without any credentials.</p>
        <div class="hero-actions">
            <a class="btn btn-primary" href="#sign-in">Get started</a>
            <a class="btn btn-ghost" href="#api">View API</a>
        </div>
    </section>

    <section class="grid features" aria-label="Features">
        <article class="card">
            <h2>Explicit routing</h2>
            <p>One front controller maps method and path to controller actions through a small route table. No dynamic class loading from request input.</p>
        </article>
        <article class="card">
            <h2>PDO data layer</h2>
            <p>Prepared statements everywhere, a zero-config SQLite database for local work, and a MySQL schema for production hosting.</p>
        </article>
        <article class="card">
            <h2>Hardened sessions</h2>
            <p>HttpOnly, SameSite cookies, strict session mode, ID regeneration on sign-in, CSRF tokens on every state-changing request, and ownership checks on records.</p>
        </article>
        <article class="card">
            <h2>Google OAuth 2.0</h2>
            <p>Authorization Code flow with PKCE, one-time state validation, verified-email checks, and server-side code exchange. Credentials stay in environment variables.</p>
        </article>
        <article class="card">
            <h2>Demo mode</h2>
            <p>No OAuth credentials yet? Local auto mode signs you in as a seeded example account so you can explore the API immediately.</p>
        </article>
        <article class="card">
            <h2>Tests included</h2>
            <p>Unit and end-to-end HTTP tests run on plain PHP. No Composer, no build step, no external services required.</p>
        </article>
    </section>

    <section class="grid two-col">
        <article class="card" id="sign-in">
            <p class="eyebrow">Authentication</p>
            <h2>Sign in to try the notes API</h2>
            <?php if ($auth['google_enabled']): ?>
                <p>Use a Google account to create a session. The callback verifies the OAuth state and PKCE verifier before issuing a session cookie.</p>
                <p><a class="btn btn-primary btn-block" href="<?= e($auth['google_url']) ?>">Continue with Google</a></p>
            <?php endif; ?>
            <?php if ($auth['demo_enabled']): ?>
                <?php if ($auth['google_enabled']): ?><p class="divider"><span>or</span></p><?php endif; ?>
                <form method="post" action="<?= e($auth['demo_url']) ?>" class="stack">
                    <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                    <input type="hidden" name="redirect" value="/">
                    <label for="demo-email">Demo account</label>
                    <select id="demo-email" name="email">
                        <?php foreach ($demoUsers as $demo): ?>
                            <option value="<?= e($demo['email']) ?>"><?= e($demo['name']) ?> (<?= e($demo['email']) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit" class="btn btn-secondary">Continue in demo mode</button>
                </form>
                <p class="hint">Demo mode signs you in as a seeded example user without a password. It is meant for local evaluation and is disabled automatically when <code>APP_ENV=production</code> in <code>auto</code> mode.</p>
            <?php endif; ?>
            <?php if (!$auth['google_enabled'] && !$auth['demo_enabled']): ?>
                <p class="notice">Authentication is not configured. Add Google OAuth credentials to <code>.env</code>, or set <code>AUTH_MODE=demo</code> for a local demo.</p>
            <?php endif; ?>
        </article>

        <article class="card" id="api">
            <p class="eyebrow">Reference</p>
            <h2>API endpoints</h2>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr><th>Method</th><th>Path</th><th>Description</th></tr>
                    </thead>
                    <tbody>
                        <tr><td><span class="badge get">GET</span></td><td><code>/api/health</code></td><td>Public health check</td></tr>
                        <tr><td><span class="badge get">GET</span></td><td><code>/api/auth/me</code></td><td>Current user, CSRF token, auth mode</td></tr>
                        <tr><td><span class="badge get">GET</span></td><td><code>/api/notes</code></td><td>List your notes</td></tr>
                        <tr><td><span class="badge post">POST</span></td><td><code>/api/notes</code></td><td>Create a note</td></tr>
                        <tr><td><span class="badge get">GET</span></td><td><code>/api/notes/{id}</code></td><td>Show one of your notes</td></tr>
                        <tr><td><span class="badge put">PUT</span></td><td><code>/api/notes/{id}</code></td><td>Update a note (PATCH also accepted)</td></tr>
                        <tr><td><span class="badge del">DELETE</span></td><td><code>/api/notes/{id}</code></td><td>Delete a note</td></tr>
                    </tbody>
                </table>
            </div>
            <p class="hint">Every write request must send the <code>X-CSRF-Token</code> header (or a <code>_csrf</code> field) using the token from <code>/api/auth/me</code>. Errors use <code>{"error": {"code": "...", "message": "..."}}</code>.</p>
        </article>
    </section>
<?php else: ?>
    <section class="hero compact">
        <p class="eyebrow">Signed in</p>
        <h1>Your notes</h1>
        <p class="lead">This page is rendered by the MVC view layer; the form below talks to the JSON API using the session cookie and CSRF token.</p>
    </section>
    <section class="grid two-col">
        <article class="card">
            <h2>New note</h2>
            <form id="note-form" class="stack" autocomplete="off">
                <label for="note-title">Title</label>
                <input id="note-title" name="title" type="text" maxlength="120" required placeholder="e.g. Sprint notes">
                <label for="note-body">Body</label>
                <textarea id="note-body" name="body" rows="4" maxlength="20000" placeholder="Write something worth keeping."></textarea>
                <button type="submit" class="btn btn-primary">Save note</button>
                <p id="note-status" class="status" role="status" aria-live="polite"></p>
            </form>
        </article>
        <article class="card">
            <h2>Saved notes</h2>
            <p id="note-empty" class="hint" hidden>No notes yet. Create your first one.</p>
            <ul id="note-list" class="note-list" aria-live="polite"></ul>
            <noscript><p class="notice">JavaScript is disabled. You can still call the JSON API directly with curl; see the README.</p></noscript>
        </article>
    </section>
<?php endif; ?>
</main>
<?php include BASE_PATH . '/template/footer.php'; ?>
