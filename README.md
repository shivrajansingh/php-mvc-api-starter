# PHP MVC API Starter

A small, framework-free **PHP 8 MVC starter** for building JSON APIs and server-rendered pages. It keeps the classic Core PHP layout (`Controller/`, `Model/`, `view/`, `template/`) and adds the pieces a modern starter needs: explicit routing, PDO prepared statements, session authentication with CSRF protection, optional Google OAuth 2.0 sign-in (Authorization Code + PKCE), a passwordless demo mode, security headers, and a runnable example API.

No Composer. No build step. No external services required to try it.

---

## Overview

The demo application is a tiny notes API:

- Anonymous visitors see a landing page with API reference and sign-in options.
- Signed-in users get a notes workspace (list, create, update, delete) backed by the JSON API under `/api/notes`.
- Sign-in works in one of two ways:
  - **Google OAuth 2.0** when `GOOGLE_CLIENT_ID` and `GOOGLE_CLIENT_SECRET` are configured.
  - **Demo mode** (no password) as one of the seeded example users when Google credentials are absent in local development.

Use the pattern as a starting point for a real API: add a controller, a model, a route, and a view.

## Features

- **Explicit router** — one front controller; routes are declared in `routes.php` and map `METHOD /path` to controller actions. No dynamic class or method loading from request input.
- **MVC structure** — controllers, PDO models, PHP view templates, and a layout.
- **PDO data layer** — prepared statements everywhere, SQLite by default (zero setup), MySQL schema included for production.
- **Session authentication** — HttpOnly / SameSite cookies, strict session mode, session ID regeneration on login, CSRF tokens on every state-changing request.
- **Google OAuth 2.0** — Authorization Code flow with PKCE (S256), single-use state stored in the session, 5-minute expiry, server-side code exchange, verified-email requirement, linking by Google subject (`sub`).
- **Demo auth mode** — one-click sign-in as a seeded example account when OAuth credentials are not configured; automatically disabled when `APP_ENV=production` in `auto` mode.
- **Ownership checks** — notes are scoped to the signed-in user; other users' records return `404`.
- **Security defaults** — output escaping helper `e()`, strict Content-Security-Policy on HTML pages, `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, generic error messages, secrets only via environment variables.
- **Zero-config local demo** — SQLite database is created and seeded on first use.
- **Tests without dependencies** — plain PHP unit/integration checks and an end-to-end HTTP smoke test.

## Tech Stack

| Layer | Choice |
|-------|--------|
| Language | PHP 8.1+ (tested on PHP 8.4) |
| Architecture | Core PHP MVC, single front controller |
| Database | SQLite (default) or MySQL/MariaDB via PDO |
| Auth | PHP sessions, CSRF tokens, Google OAuth 2.0 + PKCE, demo mode |
| Frontend | Server-rendered PHP templates, vanilla JavaScript (`fetch`), plain CSS |
| Dependencies | None (no Composer packages, no npm packages) |

## Requirements

- PHP **8.1 or newer** with:
  - `pdo` and `pdo_sqlite` (default) or `pdo_mysql`
  - `curl` (Google OAuth, and the HTTP smoke test)
  - `openssl` (HTTPS calls to Google; `random_bytes` works without it on modern PHP)
  - `mbstring` (optional; used for title length when available)
- A writable `storage/` directory when using SQLite
- For local development: the PHP built-in web server
- For production: any PHP 8.1+ host (Apache, Nginx + PHP-FPM, shared hosting, container)

## Project Structure

```text
php-mvc-api-starter/
├── bootstrap.php          # autoloader, .env loader, config, error settings
├── Helper.php             # e(), view(), url(), config(), env(), redirect validation
├── routes.php             # route table (method + path -> controller action)
├── config/
│   ├── config.php         # loads configuration from environment variables
│   └── config.example.php # documented reference configuration with placeholders
├── Controller/
│   ├── BaseController.php # auth / CSRF / error helpers shared by controllers
│   ├── HomeController.php # landing page + GET /api/health
│   ├── AuthController.php # session info, demo login, logout, Google OAuth flow
│   └── NoteController.php # notes CRUD JSON API
├── Core/
│   ├── Auth.php           # signed-in user resolution and auth mode logic
│   ├── Csrf.php           # per-session CSRF token
│   ├── GoogleClient.php   # OAuth 2.0 + PKCE client (curl)
│   ├── Request.php        # method, path, query, headers, JSON/form input
│   ├── Response.php       # JSON / HTML / redirect responses + security headers
│   ├── Router.php         # route matching and error handling
│   └── Session.php        # hardened session cookie configuration
├── Model/
│   ├── Database.php       # PDO connection (SQLite auto-init / MySQL)
│   ├── User.php           # user lookup and Google account linking
│   └── Note.php           # notes queries scoped by user
├── view/
│   ├── home.php           # landing + notes workspace
│   └── error.php          # generic error page
├── template/
│   ├── header.php         # document head, nav, CSRF meta tag
│   └── footer.php
├── public/                # <-- web server document root
│   ├── .htaccess          # Apache rewrite to index.php
│   ├── index.php          # front controller (also router script for php -S)
│   └── assets/
│       ├── app.css
│       └── app.js         # calls the notes API with the CSRF header
├── database/
│   ├── schema.sqlite.sql  # SQLite schema + example seed data
│   ├── schema.mysql.sql   # MySQL/MariaDB schema + example seed data
│   └── setup.php          # CLI setup / reset helper
├── storage/               # SQLite database location (gitignored contents)
├── tests/
│   ├── run.php            # unit + model checks (no server needed)
│   └── smoke.php          # end-to-end HTTP test with php -S
├── .env.example           # environment variable template (no real secrets)
├── .gitignore
├── LICENSE                # MIT
└── README.md
```

Only `public/` should be reachable from the web. Application code, configuration, database files, and tests live outside the document root.

## Quick Start (SQLite, zero configuration)

Requirements: PHP 8.1+ CLI with `pdo_sqlite`.

```bash
# 1. (Optional) create a local .env from the template
cp .env.example .env          # PowerShell: Copy-Item .env.example .env

# 2. (Optional) create/seed the SQLite database explicitly
php database/setup.php

# 3. Start the local server with public/ as the document root
php -S localhost:8000 -t public public/index.php
```

Open <http://localhost:8000>:

1. The page offers **Continue in demo mode** with the seeded accounts **Alex Morgan (`alex@example.com`)** or **Jordan Lee (`jordan@example.com`)**.
2. Sign in, create and delete notes, and watch the browser call `/api/notes` with the CSRF token.

Notes:

- Without a `.env` file the defaults are: `APP_ENV=local`, `AUTH_MODE=auto`, SQLite at `storage/app.sqlite`, demo sign-in enabled because no Google credentials are set.
- The SQLite file is created and seeded automatically on the first database access if it does not exist; `php database/setup.php` does the same explicitly and is safe to re-run.
- Reset the local database at any time:

  ```bash
  php database/setup.php --fresh
  ```

- Serving from a subdirectory works too, but the simplest setup is a domain or `localhost:PORT` root. Make sure requests go through `public/index.php` (the `php -S` command above includes it as the router script so static assets are served directly).

### Seed Data

Both schema files seed the same example records:

| Table | Row | Data |
|-------|-----|------|
| `users` | 1 | Alex Morgan — `alex@example.com` (no Google link) |
| `users` | 2 | Jordan Lee — `jordan@example.com` (no Google link) |
| `notes` | 1, 2 | Owned by Alex Morgan |
| `notes` | 3 | Owned by Jordan Lee |

Tables: `users (id, email, name, google_sub, created_at, updated_at)` and `notes (id, user_id, title, body, created_at, updated_at)`.

## Configuration

All settings are environment variables, optionally loaded from `.env` in the project root. Real environment variables always win over `.env`. `config/config.php` reads them; `config/config.example.php` documents the resulting structure with example placeholders.

| Variable | Example / default | Description |
|----------|-------------------|-------------|
| `APP_NAME` | `PHP MVC API Starter` | Application name shown in pages and health output |
| `APP_ENV` | `local` | `local` or `production`. In `auto` auth mode, `production` disables demo sign-in when Google credentials are missing |
| `APP_DEBUG` | `false` | Show exception messages in error responses. Keep `false` in production |
| `APP_URL` | `http://localhost:8000` | Public base URL, used to build the default Google redirect URI |
| `APP_TIMEZONE` | `UTC` | PHP timezone |
| `AUTH_MODE` | `auto` | `auto`, `google`, or `demo` (see below) |
| `DEMO_USERS` | `alex@example.com,jordan@example.com` | Comma-separated accounts allowed to use demo sign-in |
| `GOOGLE_CLIENT_ID` | *(empty)* | Google OAuth client ID, e.g. `000000000000-xxxxxxxxxxxxxxxx.apps.googleusercontent.com` |
| `GOOGLE_CLIENT_SECRET` | *(empty)* | Google OAuth client secret (placeholders only in examples) |
| `GOOGLE_REDIRECT_URI` | `http://localhost:8000/auth/google/callback` | Must match an authorized redirect URI in Google Cloud Console exactly |
| `DB_CONNECTION` | `sqlite` | `sqlite` or `mysql` |
| `DB_DATABASE` | `storage/app.sqlite` | SQLite file path, or MySQL database name (e.g. `php_mvc_api_starter`) |
| `DB_HOST` | `127.0.0.1` | MySQL host |
| `DB_PORT` | `3306` | MySQL port |
| `DB_USERNAME` | *(empty)* | MySQL user, e.g. `your_db_user` |
| `DB_PASSWORD` | *(empty)* | MySQL password |
| `DB_CHARSET` | `utf8mb4` | MySQL connection charset |
| `SESSION_NAME` | `php_mvc_api_session` | Session cookie name |
| `SESSION_SECURE` | *(unset)* | `auto` (default): set the Secure cookie flag when the request is HTTPS. `true`/`false` to force it |

Never commit a real `.env`; it is ignored by `.gitignore`.

### Authentication Modes

| `AUTH_MODE` | Google credentials | Result |
|-------------|--------------------|--------|
| `auto` | present | Google sign-in enabled, demo sign-in disabled |
| `auto` | absent, `APP_ENV` is not `production` | Google disabled, demo sign-in enabled |
| `auto` | absent, `APP_ENV=production` | Neither enabled — the page explains that auth is not configured |
| `google` | present | Google sign-in only |
| `google` | absent | Neither enabled — Google sign-in is reported unavailable |
| `demo` | any | Demo sign-in only (local demos; do not use in production) |

## Google OAuth Setup

1. In Google Cloud Console create (or select) a project and configure the OAuth consent screen.
2. Create an **OAuth client ID** of type **Web application**.
3. Add authorized redirect URIs, for example:
   - `http://localhost:8000/auth/google/callback` (local)
   - `https://your-domain.example/auth/google/callback` (production)
4. Put the credentials in `.env` (or your host's environment):

   ```dotenv
   APP_ENV=production
   APP_URL=https://your-domain.example
   AUTH_MODE=google
   GOOGLE_CLIENT_ID=000000000000-xxxxxxxxxxxxxxxx.apps.googleusercontent.com
   GOOGLE_CLIENT_SECRET=replace-with-your-google-client-secret
   GOOGLE_REDIRECT_URI=https://your-domain.example/auth/google/callback
   ```

How the flow is protected:

- `GET /auth/google` creates a random `state` and a PKCE code verifier, stores them in the session with a timestamp, and redirects to Google.
- `GET /auth/google/callback` checks that the callback `state` matches the stored value using a constant-time comparison, removes the stored values immediately (single use), and rejects attempts older than 5 minutes.
- The authorization code is exchanged server-side (with the client secret and PKCE verifier). The access token is used once to read the OpenID Connect userinfo endpoint and is not stored.
- Only profiles with a verified email are accepted. Users are matched by Google `sub` first, then linked by verified email only if the local account has no existing Google link; otherwise a new account is created.
- After sign-in the session ID is regenerated and the CSRF token is rotated.

## API Reference

Base URL: `APP_URL` (e.g. `http://localhost:8000`). All API responses are JSON (`Content-Type: application/json; charset=utf-8`, `Cache-Control: no-store`).

| Method | Path | Auth | CSRF | Description |
|--------|------|------|------|-------------|
| `GET` | `/api/health` | Public | No | Liveness check |
| `GET` | `/api/auth/me` | Public | No | Current user (or `null`), CSRF token, and auth capabilities |
| `POST` | `/auth/demo` | Public | Yes (form `_csrf`) | Demo sign-in (HTML form endpoint, `303` redirect) |
| `GET` | `/auth/google` | Public | No | Start Google OAuth (when configured) |
| `GET` | `/auth/google/callback` | Public | No | Google OAuth callback |
| `POST` | `/auth/logout` | Session | Yes (form `_csrf` or header) | Sign out and destroy the session |
| `GET` | `/api/notes` | Session | No | List the signed-in user's notes |
| `POST` | `/api/notes` | Session | Yes (`X-CSRF-Token` header) | Create a note |
| `GET` | `/api/notes/{id}` | Session | No | Show one owned note |
| `PUT`, `PATCH` | `/api/notes/{id}` | Session | Yes (`X-CSRF-Token` header) | Update title and/or body |
| `DELETE` | `/api/notes/{id}` | Session | Yes (`X-CSRF-Token` header) | Delete an owned note (`204`) |

**CSRF token:** read it from `GET /api/auth/me` (`data.csrf_token`) or from the `<meta name="csrf-token">` tag, and send it in the `X-CSRF-Token` header for JSON requests. HTML forms send it as the `_csrf` field. Tokens rotate on sign-in.

**Note fields:** `title` (required string, 1–120 characters, no control characters), `body` (optional string, up to 20,000 bytes). `PUT` and `PATCH` accept either field or both; omitted fields keep their current value.

### Example Flow with curl

```bash
BASE=http://localhost:8000
COOKIE_JAR=cookies.txt

# 1. Start a session and read the CSRF token
TOKEN=$(curl -s -c "$COOKIE_JAR" "$BASE/api/auth/me" \
  | php -r 'echo json_decode(stream_get_contents(STDIN), true)["data"]["csrf_token"];')

# 2. Sign in as a demo user (form endpoint)
curl -s -o /dev/null -w '%{http_code}\n' -b "$COOKIE_JAR" -c "$COOKIE_JAR" \
  -d "_csrf=$TOKEN" -d "email=alex@example.com" "$BASE/auth/demo"

# 3. Read the rotated CSRF token
TOKEN=$(curl -s -b "$COOKIE_JAR" -c "$COOKIE_JAR" "$BASE/api/auth/me" \
  | php -r 'echo json_decode(stream_get_contents(STDIN), true)["data"]["csrf_token"];')

# 4. List notes
curl -s -b "$COOKIE_JAR" "$BASE/api/notes"

# 5. Create a note
curl -s -b "$COOKIE_JAR" \
  -H "X-CSRF-Token: $TOKEN" -H "Content-Type: application/json" \
  -d '{"title":"Hello","body":"First note"}' "$BASE/api/notes"

# 6. Delete note 1
curl -s -o /dev/null -w '%{http_code}\n' -b "$COOKIE_JAR" \
  -H "X-CSRF-Token: $TOKEN" -X DELETE "$BASE/api/notes/1"
```

### Response Shapes

```json
// GET /api/health
{"data":{"status":"ok","app":"PHP MVC API Starter","time":"2026-01-01T00:00:00+00:00"}}

// GET /api/auth/me
{"data":{"user":{"id":1,"email":"alex@example.com","name":"Alex Morgan"},"csrf_token":"<64 hex chars>","auth":{"mode":"auto","google_enabled":false,"demo_enabled":true},"google_login_url":null}}

// GET /api/notes
{"data":[{"id":2,"title":"Try the API","body":"...","created_at":"2026-01-01 00:00:00","updated_at":"2026-01-01 00:00:00"}]}

// POST /api/notes -> 201 Created, Location: /api/notes/{id}
{"data":{"id":4,"title":"Hello","body":"First note","created_at":"...","updated_at":"..."}}

// Error envelope
{"error":{"code":"validation_failed","message":"The submitted data is invalid.","fields":{"title":"Title is required."}}}
```

| Status | When |
|--------|------|
| `200` | Successful read / update / delete-with-body responses |
| `201` | Note created (`Location` header points to the new resource) |
| `204` | Note deleted (empty body) |
| `302` / `303` | OAuth redirect / form login and logout redirects |
| `400` | OAuth callback problems (state mismatch, expiry, missing code, cancelled) |
| `401` | API request without a signed-in session (`unauthenticated`) |
| `403` | Missing/invalid CSRF token (`csrf_failed`), demo sign-in disabled (`demo_disabled`) |
| `404` | Unknown route, unknown note, or a note owned by another user (`not_found`) |
| `405` | Path exists but the HTTP method is not allowed (includes `Allow` header) |
| `422` | Validation failed (`validation_failed`) or demo account unavailable |
| `500` | Unexpected server error (details are logged, not shown unless `APP_DEBUG=true`) |
| `502` | Google token or userinfo request failed (`oauth_failed`) |

## Running Tests

The test suite uses plain PHP and asserts with a tiny `check()` helper.

```bash
# Unit + model checks (helpers, env parser, auth mode logic, OAuth URL, SQLite models)
php tests/run.php

# End-to-end HTTP smoke test: starts php -S on a free local port with a temporary
# SQLite database; covers demo login, CSRF, notes CRUD, ownership checks, open
# redirects, injection probes, static files, Google-configured mode (no network
# calls) and production-mode lockout. Requires the curl extension.
php tests/smoke.php

# Syntax check every PHP file
# bash:
find . -name '*.php' -not -path './storage/*' -print0 | xargs -0 -n1 php -l
# PowerShell:
Get-ChildItem -Recurse -Filter *.php | ForEach-Object { php -l $_.FullName }

# Syntax check the browser script (optional, needs Node.js)
node --check public/assets/app.js
```

The smoke test never touches `storage/app.sqlite`; it uses temporary files and cleans them up.

## Security Notes

Implemented in this starter:

- **SQL injection** — every query uses PDO prepared statements with bound parameters; no request data is concatenated into SQL, and table/column names are hard-coded.
- **XSS** — all dynamic HTML goes through `e()` (`htmlspecialchars` with `ENT_QUOTES | ENT_SUBSTITUTE`, UTF-8); JSON is returned with a JSON content type and the demo UI renders note data with `textContent`, never `innerHTML`. A strict CSP (`default-src 'self'; script-src 'self'; ...`) is sent on HTML pages, and no inline scripts or styles are used.
- **CSRF** — random 256-bit per-session tokens compared with `hash_equals`; required on demo login, logout, and all API write methods; rotated on login. Session cookies are `SameSite=Lax`, `HttpOnly`, and `Secure` on HTTPS (or when `SESSION_SECURE=true`).
- **Session fixation** — `session.use_strict_mode=1`, `session.use_only_cookies=1`, and `session_regenerate_id(true)` on sign-in; the session is fully destroyed and its cookie expired on logout.
- **OAuth** — single-use state bound to the session, 5-minute expiry, PKCE S256, client secret never leaves the server, verified email required, no tokens persisted, generic error messages (details only in server logs).
- **Open redirects** — post-login `redirect` values must be same-origin absolute paths (no `//host`, scheme, backslash, or control characters).
- **Broken access control** — every note query filters by `user_id`; foreign records return `404`.
- **Input validation** — note title/body types and length limits, strict numeric route IDs, JSON body parsing without object injection.
- **Error handling** — no `display_errors` unless `APP_DEBUG=true`; exceptions are logged and rendered as generic errors.
- **Headers** — `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy: same-origin`, CSP, `Cache-Control: no-store`.
- **Secrets** — configuration comes from environment variables / `.env`; `.env` and SQLite files are gitignored; `public/` is the only web-exposed directory.
- **Password storage** — not applicable: there is no local password login. Authentication is Google OAuth or passwordless demo accounts. If you add local passwords, use `password_hash()` / `password_verify()`.

Before going to production:

- Serve over HTTPS and set `APP_ENV=production`, `APP_DEBUG=false`, `AUTH_MODE=google` (or `auto` with Google credentials), and a real `GOOGLE_CLIENT_SECRET`.
- Use a dedicated MySQL user with least privilege instead of SQLite for multi-user production workloads.
- Add rate limiting for `/auth/*` and `/api/*` at your reverse proxy or web server; the starter has no built-in rate limiter.
- CORS is intentionally not enabled (same-origin app). If you expose the API to another origin, implement an explicit allow-list rather than `*` with credentials.
- The session cookie name is fixed by `SESSION_NAME`; change it if you run multiple apps on one domain.
- Demo mode is passwordless by design. `AUTH_MODE=demo` forces it on in any environment — never use it on a public production site.

## Deployment

This is a standard Core PHP application. It does not need Node.js or a build step.

### Apache (shared hosting / cPanel / VPS)

1. Upload the project outside the web root, or upload it anywhere and point the domain/subdomain **document root to `public/`**.
2. Ensure `public/.htaccess` is honored (`AllowOverride All` or equivalent for the `public/` directory) and `mod_rewrite` is enabled; it routes non-file requests to `public/index.php`.
3. PHP 8.1+ with `pdo_sqlite` (or `pdo_mysql`) and `curl` enabled.
4. For SQLite: make `storage/` writable by the web server user.
5. For MySQL: create the database and user, import `database/schema.mysql.sql` (or run `php database/setup.php` with the `DB_*` variables set, which also works for MySQL), then set `DB_CONNECTION=mysql`, `DB_DATABASE`, `DB_HOST`, `DB_PORT`, `DB_USERNAME`, `DB_PASSWORD` in `.env`.
6. Set `APP_URL` to your HTTPS URL, `APP_ENV=production`, `APP_DEBUG=false`, and `SESSION_SECURE=true` if TLS is terminated by a proxy/load balancer.

Never point the document root at the project root: `config/`, `storage/`, `tests/`, and `bootstrap.php` must stay outside the web root.

### Nginx + PHP-FPM

```nginx
server {
    listen 443 ssl;
    server_name your-domain.example;
    root /var/www/php-mvc-api-starter/public;
    index index.php;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
    }

    location ~ /\. {
        deny all;
    }
}
```

Make `storage/` writable by the PHP-FPM user when using SQLite.

### Local Development Server

```bash
php -S localhost:8000 -t public public/index.php
```

The built-in server is for development only. Passing `public/index.php` as the router script lets real files under `public/` (CSS/JS) be served directly while all other paths go through the front controller.

### Vercel

Vercel's managed runtimes do not execute PHP, so this repository is **not deployable to Vercel Hobby as-is** and includes no Vercel configuration. Use a PHP-capable host (shared hosting, Apache/Nginx, PHP-FPM, or a container platform) instead. Running this on Vercel would require packaging PHP in a custom container image or porting the app to a supported runtime, neither of which is included here.

## Limitations

- **No password registration/login** — only Google OAuth and passwordless demo accounts are provided.
- **No refresh tokens or Google API calls** — the Google access token is used once for userinfo and discarded.
- **No built-in rate limiting** — add it at the proxy/web server or in the app before exposing the API publicly.
- **No CORS support** — the API is same-origin only.
- **No migrations framework** — schema files are idempotent; use `--fresh` for SQLite resets or manage MySQL schema changes manually.
- **SQLite default** — great for evaluation and small single-server apps; use MySQL for concurrent production workloads.
- **No email, queues, or background jobs.**
- **Single language (English)** — no i18n layer.
- **No account management UI** — users are created via Google sign-in or seeded by SQL.

## License and Attribution

Released under the [MIT License](LICENSE).

This starter is a clean rewrite based on the classic Core PHP MVC pattern (front controller, controllers, models, views, and a small helper file). The original practice project bundled a one-time-password demo, jQuery, jsSHA, Bootstrap CDN references, a personal SQL dump, and personal configuration; none of those files are included here. All code in this repository was rewritten for PHP 8 with a new router, PDO data layer, authentication, views, tests, and documentation, and no third-party code is vendored.
