<?php
declare(strict_types=1);
use App\Core\Router;
use App\Controllers\PublicController;
return static function (Router $r): void {
    $r->get('/landing',[PublicController::class,'landing']);
    $r->get('/terms',[PublicController::class,'terms']);
    $r->get('/privacy',[PublicController::class,'privacy']);
    $r->any('/api/lookup-phone',[PublicController::class,'lookup'],['nocsrf']);
    $r->get('/agent/{username}',[PublicController::class,'agent']);
};