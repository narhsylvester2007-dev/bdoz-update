<?php
declare(strict_types=1);
use App\Core\{Auth,Middleware,Request,Response,Router,Settings,View};
return static function (Router $r): void {
    Middleware::register('availability', static function (Request $req, callable $next): Response {
        $exempt = $req->path === '/health' || $req->path === '/admin/repair-order-retry-columns';
        foreach (['/static','/assets','/webhook','/login','/logout','/register','/auth'] as $prefix) {
            if (str_starts_with($req->path, $prefix)) $exempt = true;
        }
        if (!$exempt && Settings::get('maintenance') === '1' && !Auth::isAdmin()) {
            return Response::html(View::render('public/maintenance', [], null), 503);
        }
        return $next($req);
    });
    $r->before('availability');
};