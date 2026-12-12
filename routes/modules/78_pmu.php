<?php
declare(strict_types=1);
use App\Controllers\PmuController;
use App\Core\Router;
return static function (Router $r): void {
    foreach (['catalog'=>'catalog','orders'=>'orders','init'=>'initialize','status'=>'status','otp'=>'otp'] as $path=>$method) $r->post('/api/partners/pmu/'.$path, [PmuController::class,$method], ['nocsrf']);
};
