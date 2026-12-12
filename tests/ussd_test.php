<?php
declare(strict_types=1);
define('BASE_PATH', dirname(__DIR__));
spl_autoload_register(static function (string $c): void {
    if (str_starts_with($c, 'App\\')) {
        $f = BASE_PATH.'/app/'.str_replace('\\','/',substr($c,4)).'.php';
        if (is_file($f)) require $f;
    }
});
use App\Core\{App,DB,Request,Settings};
use App\Services\{OrderStatus,PasswordHasher,ProviderHttp};

$name='ussd_test_'.bin2hex(random_bytes(12)).'.sqlite'; $db=BASE_PATH.'/storage/'.$name;
register_shutdown_function(static function()use($db){ $pdo=new ReflectionProperty(DB::class,'pdo'); $pdo->setAccessible(true); $pdo->setValue(null,null); if(is_file($db))unlink($db); });
putenv('DATABASE_URL=sqlite:///storage/'.$name); putenv('ELSBEE_API_KEY=test');
exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg(BASE_PATH.'/bin/migrate.php').' 2>&1',$out,$status); if($status)throw new RuntimeException(implode("\n",$out));
function check(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
function call(string $text='',string $phone='233241111111',string $session='test'):\App\Core\Response{return App::$router->dispatch(new Request('POST','/ussd/callback',[],['sessionId'=>$session,'phoneNumber'=>$phone,'text'=>$text],[],['HTTP_ACCEPT'=>'text/plain']));}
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
 check(str_contains(call('1*1*1*1*0243333333','233241111111')->body,'Confirm Order'), 'Confirmation quote');
 $confirm=call('1*1*1*1*0243333333*1','233241111111');
 check(str_starts_with($confirm->body,'END Order placed'),'Order confirmation');
 check(str_contains(call('1*1*1*1*0243333333*1','233241111111')->body,'expired'), 'Confirmation replay denied');
 $ref=DB::val("SELECT reference FROM transactions WHERE recipient='0243333333' LIMIT 1");
 check(str_contains(call('3*'.$ref,'233241111111')->body,'Delivered')===false,'Pre-delivery status is processing');
 $agentPrice=DB::insert('bundle_prices',['owner_id'=>$admin,'network'=>'MTN','volume'=>'1GB','price_type'=>'agent','price'=>6,'is_active'=>1,'updated_at'=>$now]);
 $customer=DB::insert('bundle_prices',['owner_id'=>$agent,'network'=>'MTN','volume'=>'1GB','price_type'=>'customer','price'=>12,'is_active'=>1,'updated_at'=>$now]);
 check(str_contains(call('1*1234*1*1*0244444444','233241111111','vendor-sale')->body,'12.00'),'Confirm displays vendor customer price');
 DB::update('bundle_prices',['price'=>14],'id=?',[$customer]);
 DB::update('bundle_prices',['price'=>7],'id=?',[$agentPrice]);
 check(str_starts_with(call('1*1234*1*1*0244444444*1','233241111111','vendor-sale')->body,'END Order placed'),'Vendor order placed');
 $sale=DB::one("SELECT * FROM transactions WHERE recipient='0244444444'");
 check((float)$sale['amount']===12.0 && (float)$sale['cost']===6.0 && (int)$sale['sold_by']===$agent,'Customer price and seller cost recorded');
 check((float)DB::val('SELECT commission_balance FROM wallets WHERE user_id=?',[$agent])===0.0,'No commission before delivery');
 OrderStatus::apply((int)$sale['id'],'completed','elsbee');
 check((float)DB::val('SELECT commission_balance FROM wallets WHERE user_id=?',[$agent])===6.0,'Seller credited after delivery');
 OrderStatus::apply((int)$sale['id'],'completed','elsbee');
 check((float)DB::val('SELECT commission_balance FROM wallets WHERE user_id=?',[$agent])===6.0,'Commission credited only once');
 DB::update('wallets',['commission_balance'=>0],'user_id=?',[$agent]);
 $balance=(float)DB::val('SELECT balance FROM wallets WHERE user_id=?',[$admin]);
 OrderStatus::apply((int)$sale['id'],'failed','elsbee');
 OrderStatus::apply((int)$sale['id'],'failed','elsbee');
 check((float)DB::val('SELECT balance FROM wallets WHERE user_id=?',[$admin])===$balance+12.0,'Failure refunds quoted amount once');
 check((float)DB::val('SELECT commission_balance FROM wallets WHERE user_id=?',[$agent])===-6.0,'Reversed commission remains owed if already withdrawn');
 check((float)DB::val('SELECT SUM(amount) FROM earnings WHERE transaction_id=?',[$sale['id']])===0.0,'Commission reversal recorded');
 check(str_contains(call('1*1234*1*1*0245555555','233241111111','expired')->body,'Confirm Order'),'Create quote for expiry');
 DB::exec('UPDATE ussd_order_quotes SET created_at=? WHERE session_hash=?',[gmdate('Y-m-d H:i:s',time()-601),hash('sha256',"expired\0".'233241111111')]);
 check(str_contains(call('1*1234*1*1*0245555555*1','233241111111','expired')->body,'expired'),'Expired quote cannot be charged');
 ProviderHttp::$transport=fn()=>[400,['status'=>'failed','message'=>'Rejected'],null];
 check(str_contains(call('1*1234*1*1*0246666666','233241111111','rejected')->body,'14.00'),'Rejected order quote');
 $before=(float)DB::val('SELECT balance FROM wallets WHERE user_id=?',[$admin]);
 check(str_contains(call('1*1234*1*1*0246666666*1','233241111111','rejected')->body,'Order failed'),'Provider rejection');
 check((float)DB::val('SELECT balance FROM wallets WHERE user_id=?',[$admin])===$before,'Provider rejection refunded in full');
 $rejected=DB::one("SELECT id,wallet_refunded FROM transactions WHERE recipient='0246666666'");
 check((int)$rejected['wallet_refunded']===1,'Immediate refund recorded');
 OrderStatus::apply((int)$rejected['id'],'failed','elsbee');
 check((float)DB::val('SELECT balance FROM wallets WHERE user_id=?',[$admin])===$before,'Immediate failure cannot refund twice');
 ProviderHttp::$transport=fn()=>[500,[],null];
 call('1*1234*1*1*0247777777','233241111111','uncertain');
 $uncertain=call('1*1234*1*1*0247777777*1','233241111111','uncertain')->body;
 check(str_contains($uncertain,'being checked') && str_contains($uncertain,'Ref: USSD_'),'Ambiguous response shows reference and warns against resubmission');
 check(DB::val("SELECT status FROM transactions WHERE recipient='0247777777'")==='on_hold','Ambiguous response stays on hold');
 check(str_contains(call('3*NOTFOUND','233241111111')->body,'not found'),'Unknown tracking ref');
 ProviderHttp::$transport=null;
 echo "USSD tests passed\n";
}catch(Throwable $e){fwrite(STDERR,$e->getMessage()."\n");exit(1);}
