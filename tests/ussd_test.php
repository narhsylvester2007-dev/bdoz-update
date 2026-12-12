<?php
declare(strict_types=1);
define('BASE_PATH', dirname(__DIR__));
spl_autoload_register(static function (string $c): void {
    if (str_starts_with($c, 'App\\')) {
        $f = BASE_PATH.'/app/'.str_replace('\\','/',substr($c,4)).'.php';
        if (is_file($f)) require $f;
    }
});
use App\Core\{App,DB,Request};
use App\Services\{PasswordHasher,ProviderHttp};

$name='ussd_test_'.bin2hex(random_bytes(12)).'.sqlite'; $db=BASE_PATH.'/storage/'.$name;
register_shutdown_function(static function()use($db){ $pdo=new ReflectionProperty(DB::class,'pdo'); $pdo->setAccessible(true); $pdo->setValue(null,null); if(is_file($db))unlink($db); });
putenv('DATABASE_URL=sqlite:///storage/'.$name); putenv('ELSBEE_API_KEY=test');
exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg(BASE_PATH.'/bin/migrate.php').' 2>&1',$out,$status); if($status)throw new RuntimeException(implode("\n",$out));
function check(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
function call(string $text='',string $phone='233241111111'):\App\Core\Response{return App::$router->dispatch(new Request('POST','/ussd/callback',[],['sessionId'=>'test','phoneNumber'=>$phone,'text'=>$text],[],['HTTP_ACCEPT'=>'text/plain']));}
try{
 App::boot(); $now=DB::now();
 $admin=DB::insert('users',['username'=>'admin','email'=>'admin@example.test','password_hash'=>PasswordHasher::hash('Password123!'),'role'=>'admin','ussd_code'=>'0001','is_active'=>1,'is_approved'=>1,'phone'=>'0241111111','created_at'=>$now]);
 $agent=DB::insert('users',['username'=>'agent','email'=>'agent@example.test','password_hash'=>PasswordHasher::hash('Password123!'),'role'=>'agent','ussd_code'=>'1234','is_active'=>1,'is_approved'=>1,'phone'=>'0242222222','created_at'=>$now]);
 foreach([$admin,$agent] as $id) DB::insert('wallets',['user_id'=>$id,'balance'=>100,'commission_balance'=>0,'updated_at'=>$now]);
 DB::insert('bundle_prices',['owner_id'=>$admin,'network'=>'MTN','volume'=>'1GB','price_type'=>'customer','price'=>10,'is_active'=>1,'updated_at'=>$now]);
 check(str_starts_with(call()->body,'CON Welcome'),'Main menu');
 check(str_starts_with(call('2','233241111111')->body,'END Hi admin'),'Balance menu');
 check(str_contains(call('1','233241111111')->body,'Enter your agent'),'Vendor prompt');
 check(str_contains(call('1*bad','233241111111')->body,'not found'),'Invalid vendor code');
 check(str_contains(call('1*1','233241111111')->body,'Select Network'),'Admin vendor resolution');
 check(str_contains(call('1*1*1','233241111111')->body,'1GB'),'Bundle menu');
 check(str_contains(call('1*1*1*1','233241111111')->body,'Enter recipient'),'Recipient prompt');
 $networkMismatch=call('1*1*2*1*0201234567','233241111111')->body;
 check(str_starts_with($networkMismatch,'END '), 'Network mismatch: '.$networkMismatch);
 ProviderHttp::$transport=fn()=>[200,['success'=>true,'order_id'=>'USS1'],null];
 $confirm=call('1*1*1*1*0243333333*1','233241111111');
 check(str_starts_with($confirm->body,'END Order placed'),'Order confirmation');
 $ref=DB::val("SELECT reference FROM transactions WHERE recipient='0243333333' LIMIT 1");
 check(str_contains(call('3*'.$ref,'233241111111')->body,'Delivered')===false,'Pre-delivery status is processing');
 check(str_contains(call('3*NOTFOUND','233241111111')->body,'not found'),'Unknown tracking ref');
 ProviderHttp::$transport=null;
 echo "USSD tests passed\n";
}catch(Throwable $e){fwrite(STDERR,$e->getMessage()."\n");exit(1);}
