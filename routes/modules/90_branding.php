<?php
declare(strict_types=1);

use App\Core\Router;
use App\Controllers\BrandingController;

return function (Router $r): void {
    $r->any('/admin/branding', [BrandingController::class, 'index'], ['admin']);
};
