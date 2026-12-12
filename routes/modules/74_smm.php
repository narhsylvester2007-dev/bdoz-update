<?php
declare(strict_types=1);
use App\Core\Router;
use App\Controllers\SubscriptionsController as C;
return function(Router $r): void { $r->get('/smm',[C::class,'smm']); $r->post('/smm/init',[C::class,'init']); $r->post('/smm/verify',[C::class,'verify']); $r->get('/smm/order/{reference}',[C::class,'status']); $r->get('/smm/order/{reference}/poll',[C::class,'poll']); $r->any('/admin/smm',[C::class,'admin']); $r->get('/admin/smm-orders',[C::class,'orders']); };
