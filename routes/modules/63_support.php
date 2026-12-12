<?php
declare(strict_types=1);
use App\Core\Router;
use App\Controllers\SupportController as C;
return static function (Router $r): void {
    $r->get('/support',[C::class,'index'],['auth']);
    $r->post('/support/new',[C::class,'createForm'],['auth']);
    $r->get('/support/{ticket_id}',[C::class,'show'],['auth']);
    $r->post('/support/{ticket_id}/reply',[C::class,'reply'],['auth']);
    $r->get('/admin/support',[C::class,'adminIndex'],['auth']);
    $r->get('/admin/support/{ticket_id}',[C::class,'adminShow'],['auth']);
    $r->post('/admin/support/{ticket_id}/reply',[C::class,'adminReply'],['auth']);
    $r->get('/api/widget/tickets',[C::class,'widgetList'],['auth']);
    $r->get('/api/widget/tickets/{ticket_id}',[C::class,'widgetDetail'],['auth']);
    $r->post('/api/widget/tickets/new',[C::class,'widgetCreate'],['auth']);
    $r->post('/api/widget/tickets/{ticket_id}/reply',[C::class,'widgetReply'],['auth']);
    $r->post('/api/widget/guest-contact',[C::class,'guestContact']);
    $r->get('/api/admin/tickets/{ticket_id}',[C::class,'adminDetail'],['auth']);
};
