<?php
declare(strict_types=1);

namespace App\Model;

final class Note
{
    private const COLUMNS = 'id, user_id, title, body, created_at, updated_at';

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function forUser(int $userId): array
    {
        $statement = Database::connection()->prepare(
            'SELECT ' . self::COLUMNS . ' FROM notes WHERE user_id = ? ORDER BY updated_at DESC, id DESC'
        );
        $statement->execute([$userId]);
        return $statement->fetchAll();
    }

    public static function findForUser(int $id, int $userId): ?array
    {
        $statement = Database::connection()->prepare(
            'SELECT ' . self::COLUMNS . ' FROM notes WHERE id = ? AND user_id = ? LIMIT 1'
        );
        $statement->execute([$id, $userId]);
        $row = $statement->fetch();
        return $row === false ? null : $row;
    }

    public static function create(int $userId, string $title, string $body): array
    {
        $pdo = Database::connection();
        $statement = $pdo->prepare('INSERT INTO notes (user_id, title, body) VALUES (?, ?, ?)');
        $statement->execute([$userId, $title, $body]);
        $note = self::findForUser((int) $pdo->lastInsertId(), $userId);
        if ($note === null) {
            throw new \RuntimeException('The note could not be loaded after creation.');
        }
        return $note;
    }

    public static function update(int $id, int $userId, string $title, string $body): ?array
    {
        $statement = Database::connection()->prepare(
            'UPDATE notes SET title = ?, body = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND user_id = ?'
        );
        $statement->execute([$title, $body, $id, $userId]);
        if ($statement->rowCount() === 0) {
            return null;
        }
        return self::findForUser($id, $userId);
    }

    public static function delete(int $id, int $userId): bool
    {
        $statement = Database::connection()->prepare('DELETE FROM notes WHERE id = ? AND user_id = ?');
        $statement->execute([$id, $userId]);
        return $statement->rowCount() > 0;
    }
}
