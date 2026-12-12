<?php
declare(strict_types=1);
use App\Controllers\{AiController,AdminAiController};
use App\Core\Router;
return static function(Router $r):void{
 $r->get('/ai-chat',[AiController::class,'index'],['auth']);
 $r->post('/ai-chat/reset',[AiController::class,'reset'],['auth']);
 $r->post('/ai-chat/verify-number',[AiController::class,'verifyNumber'],['auth']);
 $r->post('/ai-chat/api',[AiController::class,'chat'],['auth']);
 $r->post('/ai-chat/feedback',[AiController::class,'feedback'],['auth']);
 $r->get('/admin/ai-knowledge',[AdminAiController::class,'index'],['admin']);
 $r->post('/admin/ai-knowledge/create',[AdminAiController::class,'create'],['admin']);
 $r->post('/admin/ai-knowledge/{entry_id}/edit',[AdminAiController::class,'edit'],['admin']);
 $r->post('/admin/ai-knowledge/{entry_id}/delete',[AdminAiController::class,'delete'],['admin']);
};
