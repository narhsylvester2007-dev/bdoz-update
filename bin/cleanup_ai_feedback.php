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
$count = \App\Services\AssistantFeedback::purgeExpired();
echo "Deleted $count expired assistant feedback entries.\n";