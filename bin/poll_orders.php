<?php
declare(strict_types=1);
define('BASE_PATH',dirname(__DIR__));
spl_autoload_register(function(string $class): void { if (str_starts_with($class,'App\\')) { $file=BASE_PATH.'/app/'.str_replace('\\','/',substr($class,4)).'.php'; if (is_file($file)) require $file; } });
require BASE_PATH.'/app/helpers.php';
\App\Core\Env::load(BASE_PATH.'/.env');
date_default_timezone_set('UTC');
$result=\App\Services\OrderPoller::run((int)\App\Core\Env::get('POLL_BATCH','8'),(float)\App\Core\Env::get('POLL_PAUSE_SECONDS','0.5'));
echo json_encode($result,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE).PHP_EOL;
exit(empty($result['errors']) ? 0 : 1);
