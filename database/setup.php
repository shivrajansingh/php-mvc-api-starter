<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/bootstrap.php';

use App\Model\Database;

$fresh = in_array('--fresh', $argv ?? [], true);
$driver = strtolower((string) config('database.connection', 'sqlite'));

try {
    if ($fresh) {
        if ($driver !== 'sqlite') {
            fwrite(STDERR, "--fresh is only supported for SQLite. Drop and recreate the MySQL database instead.\n");
            exit(1);
        }
        $path = Database::sqlitePath();
        foreach ([$path, $path . '-journal', $path . '-wal', $path . '-shm'] as $file) {
            if (is_file($file) && !unlink($file)) {
                throw new RuntimeException('Could not remove ' . $file);
            }
        }
    }

    $pdo = Database::connection();
    if ($driver === 'mysql' || $driver === 'sqlite') {
        // Connection() imports the schema automatically for a fresh database;
        // run it again unconditionally so setup.php always verifies the schema.
        Database::importSchema($pdo, $driver);
    }

    $users = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
    $notes = (int) $pdo->query('SELECT COUNT(*) FROM notes')->fetchColumn();
    echo "Database ready ({$driver}). users={$users}, notes={$notes}\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'Database setup failed: ' . $e->getMessage() . "\n");
    exit(1);
}
