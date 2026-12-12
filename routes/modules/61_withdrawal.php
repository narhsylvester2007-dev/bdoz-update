<?php
declare(strict_types=1);
use App\Core\Router;use App\Controllers\WithdrawalController as C;
return static function(Router $r): void {
$r->get('/withdraw',[C::class,'index'],['auth']);$r->post('/withdraw/request',[C::class,'requestWithdrawal'],['auth']);$r->any('/withdraw/verify-otp',[C::class,'otp'],['auth']);$r->post('/withdraw/commission-to-wallet',[C::class,'transfer'],['auth']);$r->get('/admin/withdrawals',[C::class,'adminIndex'],['auth']);
foreach(['notice','limit','min','commission-transfer-limit','method'] as $name)$r->post('/admin/withdrawals/'.$name,[C::class,'settings'],['auth']);
$r->post('/admin/withdrawals/{wr_id}/approve',[C::class,'approve'],['auth']);$r->post('/admin/withdrawals/{wr_id}/approve-paystack',[C::class,'payout'],['auth']);$r->post('/admin/withdrawals/{wr_id}/approve-datamart',[C::class,'payout'],['auth']);$r->post('/admin/withdrawals/{wr_id}/reject',[C::class,'reject'],['auth']);
};
