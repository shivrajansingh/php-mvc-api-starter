<?php
declare(strict_types=1);

namespace App\Model;

use PDOException;
use RuntimeException;

final class User
{
    private const COLUMNS = 'id, email, name, google_sub, created_at, updated_at';

    public static function find(int $id): ?array
    {
        $statement = Database::connection()->prepare('SELECT ' . self::COLUMNS . ' FROM users WHERE id = ? LIMIT 1');
        $statement->execute([$id]);
        $row = $statement->fetch();
        return $row === false ? null : $row;
    }

    public static function findByEmail(string $email): ?array
    {
        $statement = Database::connection()->prepare('SELECT ' . self::COLUMNS . ' FROM users WHERE email = ? LIMIT 1');
        $statement->execute([strtolower(trim($email))]);
        $row = $statement->fetch();
        return $row === false ? null : $row;
    }

    public static function findByGoogleSub(string $sub): ?array
    {
        $statement = Database::connection()->prepare('SELECT ' . self::COLUMNS . ' FROM users WHERE google_sub = ? LIMIT 1');
        $statement->execute([$sub]);
        $row = $statement->fetch();
        return $row === false ? null : $row;
    }

    /**
     * Resolve a Google profile to a local user: match by Google subject first,
     * then link a verified email to an existing unlinked account, or create one.
     */
    public static function findOrCreateFromGoogle(array $profile): array
    {
        $sub = trim((string) ($profile['sub'] ?? ''));
        $email = strtolower(trim((string) ($profile['email'] ?? '')));
        $name = trim((string) ($profile['name'] ?? ''));
        if ($sub === '' || $email === '' || !valid_email($email) || ($profile['email_verified'] ?? false) !== true) {
            throw new RuntimeException('Google profile is incomplete or its email address is not verified.');
        }
        if ($name === '') {
            $name = (string) strstr($email, '@', true);
        }

        $pdo = Database::connection();
        $existing = self::findByGoogleSub($sub);
        if ($existing !== null) {
            if ($existing['email'] !== $email || $existing['name'] !== $name) {
                $statement = $pdo->prepare('UPDATE users SET email = ?, name = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
                $statement->execute([$email, $name, $existing['id']]);
                return self::find((int) $existing['id']) ?? $existing;
            }
            return $existing;
        }

        $byEmail = self::findByEmail($email);
        if ($byEmail !== null) {
            if ($byEmail['google_sub'] !== null) {
                throw new RuntimeException('This email address is already linked to a different Google account.');
            }
            $statement = $pdo->prepare('UPDATE users SET google_sub = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
            $statement->execute([$sub, $byEmail['id']]);
            return self::find((int) $byEmail['id']) ?? $byEmail;
        }

        try {
            $statement = $pdo->prepare('INSERT INTO users (email, name, google_sub) VALUES (?, ?, ?)');
            $statement->execute([$email, $name, $sub]);
        } catch (PDOException $e) {
            $race = self::findByGoogleSub($sub);
            if ($race !== null) {
                return $race;
            }
            throw $e;
        }
        $created = self::find((int) $pdo->lastInsertId());
        if ($created === null) {
            throw new RuntimeException('The user account could not be loaded after creation.');
        }
        return $created;
    }
}
