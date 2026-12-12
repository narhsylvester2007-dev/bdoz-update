<?php
declare(strict_types=1);
define('BASE_PATH',dirname(__DIR__));
spl_autoload_register(static function(string$c):void{if(str_starts_with($c,'App\\')){$f=BASE_PATH.'/app/'.str_replace('\\','/',substr($c,4)).'.php';if(is_file($f))require$f;}});
use App\Core\{App,Auth,DB,Request,Session};
use App\Services\PasswordHasher;
$name='ai_test_'.bin2hex(random_bytes(12)).'.sqlite';$db=BASE_PATH.'/storage/'.$name;
register_shutdown_function(static function()use($db){$pdo=new ReflectionProperty(DB::class,'pdo');$pdo->setAccessible(true);$pdo->setValue(null,null);if(is_file($db))unlink($db);});
putenv('DATABASE_URL=sqlite:///storage/'.$name);putenv('SECRET_KEY=test-secret-key');
exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg(BASE_PATH.'/bin/migrate.php').' 2>&1',$out,$status);if($status)throw new RuntimeException(implode("\n",$out));
function check(bool$v,string$m):void{if(!$v)throw new RuntimeException($m);}
function call(string$path,string$method='GET',array$post=[]):\App\Core\Response{if($method==='POST')$post['_csrf']=Session::csrfToken();return App::$router->dispatch(new Request($method,$path,[],$post,[],['HTTP_ACCEPT'=>'application/json','HTTP_X_CSRF_TOKEN'=>Session::csrfToken()]));}
try{
App::boot();$now=DB::now();$uid=DB::insert('users',['username'=>'tester','email'=>'tester@example.test','password_hash'=>PasswordHasher::hash('Password123!'),'role'=>'agent','is_active'=>1,'is_approved'=>1,'created_at'=>$now]);DB::insert('wallets',['user_id'=>$uid,'balance'=>42.5,'commission_balance'=>7.25,'updated_at'=>$now]);
Auth::login(DB::one('SELECT * FROM users WHERE id=?',[$uid]));
$res=call('/ai-chat/api','POST',['message'=>'What is my balance','action'=>'']);$body=json_decode($res->body,true);check(isset($body['answer']), 'Balance response: '.$res->body);check(str_contains($body['answer'],'GH₵42.50')&&str_contains($body['answer'],'GH₵7.25'),'Balance answer');
check(isset($body['feedback_token'])&&str_contains($body['feedback_token'],'.'),'Feedback token');
$private=call('/ai-chat/api','POST',['message'=>'My email test@example.com','action'=>'']);check(str_contains(json_decode($private->body,true)['answer'],'security'),'Private text blocked');
$priceAdmin=DB::insert('users',['username'=>'admin','email'=>'admin@example.test','password_hash'=>'x','role'=>'admin','is_active'=>1,'is_approved'=>1,'created_at'=>$now]);DB::insert('bundle_prices',['owner_id'=>$priceAdmin,'network'=>'MTN','volume'=>'1GB','price_type'=>'customer','price'=>12.5,'is_active'=>1,'updated_at'=>$now]);$price=call('/ai-chat/api','POST',['message'=>'MTN bundle prices','action'=>'']);check(str_contains(json_decode($price->body,true)['answer'],'GH₵12.50'),'Price lookup');
DB::insert('knowledge_base',['category'=>'faq','title'=>'Top up','content'=>'Use the wallet page.','keywords'=>'top up, wallet','is_active'=>1,'created_at'=>$now,'updated_at'=>$now]);$kb=call('/ai-chat/api','POST',['message'=>'top up','action'=>'']);check(str_contains(json_decode($kb->body,true)['answer'],'Use the wallet page'),'Knowledge lookup');
echo "AI tests passed\n";
}catch(Throwable$e){fwrite(STDERR,$e->getMessage()."\n");exit(1);}
