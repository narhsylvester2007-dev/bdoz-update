<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit(1); }
define('BASE_PATH', dirname(__DIR__));
spl_autoload_register(function (string $class): void {
    if (str_starts_with($class, 'App\\')) {
        $file = BASE_PATH . '/app/' . str_replace('\\', '/', substr($class, 4)) . '.php';
        if (is_file($file)) { require $file; }
    }
});
\App\Core\Env::load(BASE_PATH . '/.env');
try { echo \App\Services\DbBackup::create() . PHP_EOL; }
catch (Throwable $e) { fwrite(STDERR, 'Backup failed: ' . $e->getMessage() . PHP_EOL); exit(1); }
