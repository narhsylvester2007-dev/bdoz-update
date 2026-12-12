<?php
declare(strict_types=1);
use App\Core\Router;
use App\Controllers\AuthController;
return static function (Router $r): void {
    $r->any('/login',[AuthController::class,'login']);
    $r->any('/register',[AuthController::class,'register']);
    $r->get('/logout',[AuthController::class,'logout'],['auth']);
    $r->any('/verify-otp',[AuthController::class,'otp']);
    $r->any('/forgot-password',[AuthController::class,'forgot']);
    $r->any('/reset-password/{token}',[AuthController::class,'reset']);
};