<?php
declare(strict_types=1);
define('BASE_PATH', dirname(__DIR__));
spl_autoload_register(function (string $class): void {
    if (str_starts_with($class, 'App\\')) {
        $file = BASE_PATH . '/app/' . str_replace('\\', '/', substr($class, 4)) . '.php';
        if (is_file($file)) require $file;
    }
});
\App\Core\Env::load(BASE_PATH . '/.env');
$pdo = \App\Core\DB::pdo();
if (\App\Core\DB::driver() === 'sqlite') {
    $pdo->exec('CREATE TABLE IF NOT EXISTS assistant_feedback (id INTEGER PRIMARY KEY AUTOINCREMENT, token_hash VARCHAR(64) NOT NULL UNIQUE, rating VARCHAR(10) NOT NULL, unanswered BOOLEAN NOT NULL DEFAULT FALSE, question TEXT, created_at DATETIME NOT NULL)');
    $pdo->exec('CREATE INDEX IF NOT EXISTS ix_assistant_feedback_created_at ON assistant_feedback(created_at)');
} else {
    $pdo->exec('CREATE TABLE IF NOT EXISTS assistant_feedback (id INTEGER NOT NULL AUTO_INCREMENT PRIMARY KEY, token_hash VARCHAR(64) NOT NULL, rating VARCHAR(10) NOT NULL, unanswered BOOLEAN NOT NULL DEFAULT FALSE, question TEXT, created_at DATETIME NOT NULL, UNIQUE KEY uq_assistant_feedback_token (token_hash), KEY ix_assistant_feedback_created_at (created_at)) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
}
echo "Assistant feedback table is ready.\n";