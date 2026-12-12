<?php
declare(strict_types=1);
define('BASE_PATH',dirname(__DIR__));
spl_autoload_register(static function(string $class):void {
    if (str_starts_with($class,'App\\')) {
        $file=BASE_PATH.'/app/'.str_replace('\\','/',substr($class,4)).'.php';
        if (is_file($file)) require $file;
    }
});
use App\Core\{App,Auth,DB,Request,Session,Settings};
use App\Services\{BundleCatalog,Commission,PmuCatalog,ProviderHttp,Storefront};
$name='seasonal_test_'.bin2hex(random_bytes(12)).'.sqlite'; $db=BASE_PATH.'/storage/'.$name;
register_shutdown_function(static function()use($db):void{$pdo=new ReflectionProperty(DB::class,'pdo');$pdo->setAccessible(true);$pdo->setValue(null,null);if(is_file($db) && !unlink($db))fwrite(STDERR,"Could not remove test database\n");});
putenv('DATABASE_URL=sqlite:///storage/'.$name); putenv('ELSBEE_API_KEY=test');
exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg(BASE_PATH.'/bin/migrate.php').' 2>&1',$out,$status);
if($status){fwrite(STDERR,implode("\n",$out));exit(1);}
function checkSeason(bool $condition,string $message):void {if(!$condition)throw new RuntimeException($message);}
try {
    App::boot(); $now=DB::now();
    $admin=DB::insert('users',['username'=>'admin','email'=>'admin@example.test','password_hash'=>'x','role'=>'admin','is_active'=>1,'is_approved'=>1,'created_at'=>$now]);
    $agent=DB::insert('users',['username'=>'agent','email'=>'agent@example.test','password_hash'=>'x','role'=>'agent','is_active'=>1,'is_approved'=>1,'created_at'=>$now]);
    $ids=[];
    foreach(['base'=>4,'agent'=>6,'api'=>8,'customer'=>10] as $type=>$price) $ids[$type]=DB::insert('bundle_prices',['owner_id'=>$admin,'network'=>'MTN','volume'=>'1GB','price_type'=>$type,'price'=>$price,'is_active'=>1,'updated_at'=>$now]);
    DB::insert('bundle_prices',['owner_id'=>$agent,'network'=>'MTN','volume'=>'1GB','price_type'=>'customer','price'=>12,'is_active'=>1,'updated_at'=>$now]);
    Auth::login(DB::one('SELECT * FROM users WHERE id=?',[$admin]));
    $post=static function(array $data):void{$response=App::$router->dispatch(new Request('POST','/prices/seasonal',[],['_csrf'=>Session::csrfToken(),'prices_complete'=>'1']+$data,[],['HTTP_HOST'=>'localhost']));checkSeason($response->status===302,'seasonal action redirects');};
    $post(['season'=>'christmas','action'=>'save','seasonal_price'=>[$ids['agent']=>'7.50',$ids['api']=>'9.50',$ids['customer']=>'11.50']]);
    checkSeason(Commission::getPrice($admin,'MTN','1GB','customer')===10.0,'saving must not enable prices');
    $post(['season'=>'christmas','action'=>'enable']);
    checkSeason(Commission::getPrice($admin,'MTN','1GB','agent')===7.5,'agent override');
    checkSeason(Commission::getPrice($admin,'MTN','1GB','api')===9.5,'API override');
    checkSeason(Commission::getPrice($admin,'MTN','1GB','customer')===11.5,'customer override');
    checkSeason(Commission::getPrice($admin,'MTN','1GB','base')===4.0,'base unchanged');
    checkSeason(Commission::getPrice($agent,'MTN','1GB','customer')===12.0,'agent-owned prices unchanged');
    checkSeason(BundleCatalog::forUser(['id'=>$admin,'role'=>'admin'])['MTN'][0]['price']===11.5,'catalog shows active customer price');
    checkSeason(Storefront::costs()['MTN']['1GB']===9.5,'storefront cost reflects API price');
    checkSeason(PmuCatalog::bundle('MTN','1GB')['price']===9.5,'PMU price reflects API override');
    $apiList=json_decode((new \App\Controllers\ApiController())->bundles(new Request('GET','/',[],[],[],[]))->body,true);
    checkSeason($apiList['bundles'][0]['price']===9.5,'API listing reflects API override');
    DB::insert('wallets',['user_id'=>$agent,'balance'=>100,'commission_balance'=>0,'updated_at'=>$now]);
    ProviderHttp::$transport=static fn()=>[200,['success'=>true,'order_id'=>'SEASON1'],null];
    $request=new Request('POST','/',[],['network'=>'MTN','volume'=>'1GB','customer_number'=>'0241234567'],[],[]);
    $request->params['_api_user_id']=$agent;
    checkSeason((new \App\Controllers\ApiOrderController())->buy($request)->status===200,'seasonal API order placed');
    checkSeason((float)DB::val('SELECT balance FROM wallets WHERE user_id=?',[$agent])===90.5,'API order charged advertised seasonal price');
    $post(['season'=>'new_year','action'=>'enable']);
    checkSeason(Commission::getPrice($admin,'MTN','1GB','customer')===10.0,'unset season falls back to regular');
    $post(['season'=>'new_year','action'=>'save','seasonal_price'=>[$ids['customer']=>'13.00']]);
    checkSeason(Commission::getPrice($admin,'MTN','1GB','customer')===13.0,'new year price');
    $post(['season'=>'new_month','action'=>'save','seasonal_price'=>[$ids['customer']=>'14.00']]);
    $post(['season'=>'new_month','action'=>'enable']);
    checkSeason(Commission::getPrice($admin,'MTN','1GB','customer')===14.0,'new month price');
    $post(['season'=>'new_month','action'=>'save','seasonal_price'=>[$ids['customer']=>'']]);
    checkSeason(Commission::getPrice($admin,'MTN','1GB','customer')===10.0,'blank removes override');
    $post(['season'=>'christmas','action'=>'enable']);
    $post(['season'=>'christmas','action'=>'disable']);
    checkSeason(Commission::getPrice($admin,'MTN','1GB','customer')===10.0,'toggle restores regular price');
    checkSeason((float)DB::val('SELECT price FROM bundle_prices WHERE id=?',[$ids['customer']])===10.0,'regular price persisted');
    $post(['season'=>'christmas','action'=>'save','seasonal_price'=>[$ids['customer']=>'-1']]);
    checkSeason((float)DB::val('SELECT price FROM seasonal_bundle_prices WHERE price_id=? AND season=?',[$ids['customer'],'christmas'])===11.5,'invalid update leaves saved prices unchanged');
    Auth::login(DB::one('SELECT * FROM users WHERE id=?',[$agent]));
    App::$router->dispatch(new Request('POST','/prices/seasonal',[],['_csrf'=>Session::csrfToken(),'season'=>'christmas','action'=>'enable'],[],['HTTP_HOST'=>'localhost']));
    checkSeason(Commission::getPrice($admin,'MTN','1GB','customer')===10.0,'non-admin cannot enable seasonal prices');
    echo "seasonal prices passed\n";
} catch(Throwable $e){fwrite(STDERR,$e."\n");exit(1);}
