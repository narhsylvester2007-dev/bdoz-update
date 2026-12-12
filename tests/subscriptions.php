<?php
declare(strict_types=1);
define('BASE_PATH',dirname(__DIR__));
spl_autoload_register(function(string $c):void { if(str_starts_with($c,'App\\')) { $f=BASE_PATH.'/app/'.str_replace('\\','/',substr($c,4)).'.php'; if(is_file($f))require $f; } });
use App\Core\{App,Auth,DB,Request,Session,Settings};
use App\Services\{Paystack,Smm,YoyoMedia,PasswordHasher};
putenv('DATABASE_URL=sqlite:///storage/dev_subs.sqlite');putenv('PAYSTACK_SECRET_KEY=test');putenv('YOYOMEDIA_API_KEY=test');
App::boot();
YoyoMedia::$transport=fn($url,$data,$timeout)=>[['id'=>'42','name'=>'Instagram Followers','category'=>'Instagram','rate'=>'0.5','min'=>10,'max'=>5000]];
function check(bool $ok,string $m):void { if(!$ok)throw new RuntimeException($m); }
function req(string $method,string $path,array $data=[]):\App\Core\Response { if($method==='POST')$data['_csrf']=Session::csrfToken(); return App::$router->dispatch(new Request($method,$path,[],$data,[],['HTTP_ACCEPT'=>'application/json'])); }
Settings::set('smm_service_42','42|12|Instagram Followers|instagram|10|5000');
$now=DB::now();$uid=DB::insert('users',['username'=>'subs_admin','email'=>'subs@example.test','password_hash'=>PasswordHasher::hash('Password123!'),'role'=>'admin','is_active'=>1,'is_approved'=>1,'created_at'=>$now]);
Auth::login(DB::one('SELECT * FROM users WHERE id=?',[$uid]));
foreach(['/subscriptions','/smm','/admin/subscription-prices','/admin/smm','/admin/smm-orders'] as $url) { $res=req('GET',$url);check($res->status===200,'GET '.$url); }
$res=req('POST','/smm/init',['service_id'=>'42','quantity'=>9,'link'=>'https://example.test','email'=>'buyer@example.test']);check($res->status===400,'quantity rejected');
$res=req('POST','/smm/init',['service_id'=>'42','quantity'=>1000,'link'=>'https://example.test','email'=>'buyer@example.test']);$body=json_decode($res->body,true);check($res->status===200 && $body['subtotal']==15 && $body['amount']==15.45,'price');$ref=$body['reference'];$calls=0;
YoyoMedia::$transport=function($url,$data,$timeout)use(&$calls){if($data['action']==='add'){$calls++;return ['order'=>'abc'];}return ['status'=>'Completed'];};
Paystack::$transport=fn($method,$url,$headers,$body,$timeout)=>['status'=>true,'data'=>['status'=>'success','currency'=>'GHS','reference'=>$ref,'amount'=>100]];
req('POST','/smm/verify',['reference'=>$ref]);check($calls===0 && DB::val('SELECT status FROM subscription_orders WHERE reference=?',[$ref])==='awaiting_payment','underpayment rejected');
Paystack::$transport=fn($method,$url,$headers,$body,$timeout)=>['status'=>false];
req('POST','/smm/verify',['reference'=>$ref]);check($calls===0,'unverified payment rejected');
Paystack::$transport=fn($method,$url,$headers,$body,$timeout)=>['status'=>true,'data'=>['status'=>'success','currency'=>'GHS','reference'=>$ref,'amount'=>1545]];
$res=req('POST','/smm/verify',['reference'=>$ref]);check($res->status===302,'verification redirect');check($calls===1,'provider order once');
Smm::settle($ref,15.45);check($calls===1,'duplicate settlement');
$res=req('GET','/smm/order/'.$ref.'/poll');check(json_decode($res->body,true)['status']==='completed','provider status');
$res=req('GET','/smm/order/'.$ref);check($res->status===200 && str_contains($res->body,'Instagram Followers'),'status page');
$res=req('POST','/admin/subscription-prices',['price_netflix'=>'10.50']);check($res->status===302 && Settings::get('sub_price_netflix')==='10.50','save price');
echo "subscriptions tests passed\n";
