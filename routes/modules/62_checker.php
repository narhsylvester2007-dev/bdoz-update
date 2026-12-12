<?php
declare(strict_types=1);
use App\Core\Router;
use App\Controllers\CheckerController as C;
return static function(Router $r): void {
    $r->get('/checker',[C::class,'index'],['auth']);
    $r->post('/checker/buy',[C::class,'buy'],['auth']);
    $r->get('/checker/status/{reference}',[C::class,'status'],['auth']);
    $r->get('/admin/checker-history',[C::class,'history'],['auth']);
    $r->get('/admin/checker-prices',[C::class,'prices'],['auth']);
    $r->post('/admin/checker-status',[C::class,'setStatus'],['auth']);
    $r->post('/admin/checker-fetch-pin',[C::class,'fetchPin'],['auth']);
    $r->post('/admin/checker-stock',[C::class,'stock'],['auth']);
    $r->post('/admin/checker-prices/save',[C::class,'savePrice'],['auth']);
};
