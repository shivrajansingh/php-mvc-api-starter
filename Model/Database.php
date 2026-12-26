<?php
declare(strict_types=1);

namespace App\Model;

use PDO;
use PDOException;
use RuntimeException;
use Throwable;

final class Database
{
    private static ?PDO $connection = null;

    public static function connection(): PDO
    {
        if (self::$connection instanceof PDO) {
            return self::$connection;
        }
        $driver = strtolower((string) config('database.connection', 'sqlite'));
        return self::$connection = match ($driver) {
            'sqlite' => self::connectSqlite(),
            'mysql' => self::connectMysql(),
            default => throw new RuntimeException('Unsupported DB_CONNECTION "' . $driver . '". Use "sqlite" or "mysql".'),
        };
    }

    public static function reset(): void
    {
        self::$connection = null;
    }

    public static function sqlitePath(): string
    {
        $path = (string) config('database.database', 'storage/app.sqlite');
        if ($path === ':memory:' || str_starts_with($path, '/') || preg_match('#^[A-Za-z]:[\\\\/]#', $path) === 1) {
            return $path;
        }
        return BASE_PATH . '/' . ltrim($path, '/\\');
    }

    private static function connectSqlite(): PDO
    {
        $path = self::sqlitePath();
        if ($path !== ':memory:') {
            $directory = dirname($path);
            if (!is_dir($directory) && !@mkdir($directory, 0775, true) && !is_dir($directory)) {
                throw new RuntimeException('Unable to create the SQLite storage directory.');
            }
        }
        $pdo = new PDO('sqlite:' . $path, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        $pdo->exec('PRAGMA foreign_keys = ON');
        if (!self::hasTable($pdo, 'users')) {
            self::importSchema($pdo, 'sqlite');
        }
        return $pdo;
    }

    private static function connectMysql(): PDO
    {
        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=%s',
            (string) config('database.host', '127.0.0.1'),
            (int) config('database.port', 3306),
            (string) config('database.database', 'php_mvc_api_starter'),
            (string) config('database.charset', 'utf8mb4')
        );
        try {
            $pdo = new PDO($dsn, (string) config('database.username', ''), (string) config('database.password', ''), [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_TIMEOUT => 5,
            ]);
        } catch (PDOException $e) {
            throw new RuntimeException('Could not connect to the MySQL database. Check the DB_* settings in .env.', 0, $e);
        }
        if (!self::hasTable($pdo, 'users')) {
            self::importSchema($pdo, 'mysql');
        }
        return $pdo;
    }

    private static function hasTable(PDO $pdo, string $table): bool
    {
        try {
            if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
                $statement = $pdo->prepare("SELECT name FROM sqlite_master WHERE type = 'table' AND name = ?");
                $statement->execute([$table]);
                return $statement->fetchColumn() !== false;
            }
            $statement = $pdo->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?');
            $statement->execute([$table]);
            return (int) $statement->fetchColumn() > 0;
        } catch (Throwable) {
            return false;
        }
    }

    public static function importSchema(PDO $pdo, string $driver): void
    {
        $file = BASE_PATH . '/database/schema.' . ($driver === 'mysql' ? 'mysql' : 'sqlite') . '.sql';
        $sql = file_get_contents($file);
        if ($sql === false) {
            throw new RuntimeException('Database schema file is missing: ' . $file);
        }
        if ($driver === 'mysql') {
            foreach (preg_split('/;\s*(?:\r?\n|$)/', $sql) ?: [] as $statement) {
                $statement = trim($statement);
                if ($statement !== '') {
                    $pdo->exec($statement);
                }
            }
            return;
        }
        $pdo->exec($sql);
    }
}
