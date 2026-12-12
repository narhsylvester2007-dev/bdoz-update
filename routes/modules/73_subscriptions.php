<?php
declare(strict_types=1);
use App\Core\Router;
use App\Controllers\SubscriptionsController as C;
return function(Router $r): void { $r->get('/subscriptions',[C::class,'index']); $r->any('/admin/subscription-prices',[C::class,'pricesPage']); };
