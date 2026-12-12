<?php
declare(strict_types=1);

use App\Controllers\StorefrontPublicController;
use App\Core\{Middleware, Request, Response, Router};
use App\Services\Storefront;

return static function (Router $router): void {
    Middleware::register('storefront-host', static function (Request $req, callable $next): Response {
        if (str_starts_with($req->path, '/static/') || str_starts_with($req->path, '/assets/') || $req->path === '/admin/repair-order-retry-columns') return $next($req);
        $shop = Storefront::resolveHost($req->header('Host') ?? '');
        if (!$shop) return $next($req);
        if (method_exists(\App\Controllers\StorefrontOwnerController::class, 'dispatchHost')) {
            $result = (new \App\Controllers\StorefrontOwnerController())->dispatchHost($req, $shop);
            if ($result !== null) return $result;
        }
        return (new StorefrontPublicController())->dispatchHost($req, $shop);
    });
    $router->before('storefront-host');
};