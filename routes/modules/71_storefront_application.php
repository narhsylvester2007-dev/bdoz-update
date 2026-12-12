<?php
declare(strict_types=1);
use App\Core\Router;
use App\Controllers\StorefrontApplicationController;
return function (Router $r): void {
    $r->any('/storefront/application', [StorefrontApplicationController::class, 'index'], ['auth']);
};
