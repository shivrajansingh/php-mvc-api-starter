-- PHP MVC API Starter - MySQL / MariaDB schema and example seed data
-- Create the database first, then import this file or run: php database/setup.php
-- Safe to run repeatedly: tables are created only when missing and seed rows
-- are inserted only when their primary keys are not present.

CREATE TABLE IF NOT EXISTS users (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    email VARCHAR(190) NOT NULL,
    name VARCHAR(120) NOT NULL,
    google_sub VARCHAR(255) NULL DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_users_email (email),
    UNIQUE KEY uq_users_google_sub (google_sub)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS notes (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT UNSIGNED NOT NULL,
    title VARCHAR(120) NOT NULL,
    body TEXT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_notes_user_id (user_id),
    CONSTRAINT fk_notes_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO users (id, email, name, google_sub) VALUES
    (1, 'alex@example.com', 'Alex Morgan', NULL),
    (2, 'jordan@example.com', 'Jordan Lee', NULL);

INSERT IGNORE INTO notes (id, user_id, title, body) VALUES
    (1, 1, 'Welcome to the starter', 'This example note belongs to Alex Morgan (alex@example.com).'),
    (2, 1, 'Try the API', 'Use GET /api/notes with the session cookie and the CSRF token from /api/auth/me.'),
    (3, 2, 'Jordan''s private note', 'Only Jordan Lee can read, update, or delete this note.');
