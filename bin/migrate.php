<?php
declare(strict_types=1);

/**
 * Applies database/schema/*.sql in filename order. Safe to re-run (statements
 * must use CREATE TABLE/INDEX IF NOT EXISTS). Works on MySQL and SQLite: the
 * schema is written in MySQL style and translated automatically for SQLite.
 *
 *   php bin/migrate.php
 */
define('BASE_PATH', dirname(__DIR__));
spl_autoload_register(function (string $class): void {
    if (str_starts_with($class, 'App\\')) {
        $f = BASE_PATH . '/app/' . str_replace('\\', '/', substr($class, 4)) . '.php';
        if (is_file($f)) {
            require $f;
        }
    }
});

use App\Core\DB;
use App\Core\Env;

Env::load(BASE_PATH . '/.env');
$pdo = DB::pdo();
$sqlite = DB::driver() === 'sqlite';

$files = glob(BASE_PATH . '/database/schema/*.sql') ?: [];
sort($files);
$count = 0;
foreach ($files as $file) {
    $sql = (string) file_get_contents($file);
    $sql = preg_replace('/^\s*--.*$/m', '', $sql);
    foreach (preg_split('/;\s*(?:\r?\n|$)/', (string) $sql) as $stmt) {
        $stmt = trim($stmt);
        if ($stmt === '') {
            continue;
        }
        if ($sqlite) {
            $stmt = toSqlite($stmt);
        } elseif (preg_match('/^CREATE\s+(UNIQUE\s+)?INDEX\s+IF\s+NOT\s+EXISTS\b/i', $stmt)) {
            // MySQL has no IF NOT EXISTS for indexes: drop it and ignore "duplicate key name" (1061).
            $stmt = preg_replace('/\bIF\s+NOT\s+EXISTS\s+/i', '', $stmt, 1);
            try {
                $pdo->exec($stmt);
                $count++;
            } catch (PDOException $e) {
                if ((int) ($e->errorInfo[1] ?? 0) !== 1061) {
                    fwrite(STDERR, 'FAILED in ' . basename($file) . ': ' . $e->getMessage() . "\n" . $stmt . "\n\n");
                    exit(1);
                }
            }
            continue;
        }
        try {
            $pdo->exec($stmt);
            $count++;
        } catch (Throwable $e) {
            fwrite(STDERR, 'FAILED in ' . basename($file) . ': ' . $e->getMessage() . "\n" . $stmt . "\n\n");
            exit(1);
        }
    }
    echo 'applied ' . basename($file) . "\n";
}
echo "done ($count statements)\n";

function toSqlite(string $s): string
{
    $s = preg_replace('/\bINTEGER\s+NOT\s+NULL\s+AUTO_INCREMENT\s+PRIMARY\s+KEY\b/i', 'INTEGER PRIMARY KEY AUTOINCREMENT', $s);
    $s = preg_replace('/\bINTEGER\s+AUTO_INCREMENT\s+PRIMARY\s+KEY\b/i', 'INTEGER PRIMARY KEY AUTOINCREMENT', $s);
    $s = preg_replace('/\)\s*(ENGINE|DEFAULT CHARSET|CHARACTER SET|COLLATE)[^;]*$/is', ')', $s);
    $s = preg_replace('/\s+(CHARACTER SET|COLLATE)\s+\w+/i', '', $s);
    $s = preg_replace('/\bLONGTEXT|MEDIUMTEXT\b/i', 'TEXT', $s);
    $s = preg_replace('/\bDATETIME\b/i', 'DATETIME', $s);
    return $s;
}
