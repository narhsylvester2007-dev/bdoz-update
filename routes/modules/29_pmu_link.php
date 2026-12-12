<?php
declare(strict_types=1);
use App\Controllers\PmuController;
use App\Core\Router;
return static function (Router $r): void { $r->get('/buy/pmu', [PmuController::class,'link']); };
