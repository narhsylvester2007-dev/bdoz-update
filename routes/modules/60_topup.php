<?php
declare(strict_types=1);
use App\Core\Router;use App\Controllers\TopupController as C;
return static function(Router $r): void {
$r->get('/wallet/topup',[C::class,'index'],['auth']);$r->post('/wallet/topup/init',[C::class,'init'],['auth']);$r->post('/wallet/topup/charge-momo',[C::class,'charge'],['auth']);$r->post('/wallet/topup/init-card',[C::class,'card'],['auth']);$r->get('/wallet/topup/check-status',[C::class,'status'],['auth']);$r->post('/wallet/topup/moolre',[C::class,'moolre'],['auth']);$r->get('/wallet/topup/moolre/verify',[C::class,'moolreVerify'],['auth']);$r->post('/wallet/topup/verify',[C::class,'verify'],['auth']);$r->post('/wallet/topup/test',[C::class,'test'],['auth']);$r->post('/wallet/topup/submit-otp',[C::class,'momoOtp'],['auth']);
};
