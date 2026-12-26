-- PHP MVC API Starter - SQLite schema and example seed data
-- Safe to run repeatedly: tables are created only when missing and seed rows
-- are inserted only when their primary keys are not present.

CREATE TABLE IF NOT EXISTS users (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    email TEXT NOT NULL UNIQUE,
    name TEXT NOT NULL,
    google_sub TEXT UNIQUE,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS notes (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL,
    title TEXT NOT NULL,
    body TEXT NOT NULL DEFAULT '',
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_notes_user_id ON notes (user_id);

INSERT OR IGNORE INTO users (id, email, name, google_sub) VALUES
    (1, 'alex@example.com', 'Alex Morgan', NULL),
    (2, 'jordan@example.com', 'Jordan Lee', NULL);

INSERT OR IGNORE INTO notes (id, user_id, title, body) VALUES
    (1, 1, 'Welcome to the starter', 'This example note belongs to Alex Morgan (alex@example.com).'),
    (2, 1, 'Try the API', 'Use GET /api/notes with the session cookie and the CSRF token from /api/auth/me.'),
    (3, 2, 'Jordan''s private note', 'Only Jordan Lee can read, update, or delete this note.');
