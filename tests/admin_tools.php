<?php
declare(strict_types=1);
define('BASE_PATH', dirname(__DIR__));
spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'App\\')) {
        $file = BASE_PATH . '/app/' . str_replace('\\', '/', substr($class, 4)) . '.php';
        if (is_file($file)) require $file;
    }
});
use App\Core\{App, Auth, DB, Request, Session, Settings};
use App\Services\ProviderHttp;

function checkTool(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}
$db = BASE_PATH . '/storage/admin_tools_' . bin2hex(random_bytes(12)) . '.sqlite';
register_shutdown_function(static function () use ($db): void {
    $pdo = new ReflectionProperty(DB::class, 'pdo');
    $pdo->setAccessible(true);
    $pdo->setValue(null, null);
    if (is_file($db) && !unlink($db)) fwrite(STDERR, "Could not remove test database: $db\n");
});
putenv('DATABASE_URL=sqlite:///' . $db);
exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(BASE_PATH . '/bin/migrate.php') . ' 2>&1', $output, $status);
if ($status !== 0) { fwrite(STDERR, implode("\n", $output)); exit(1); }
try {
    App::boot();
    $now = DB::now();
    $admin = DB::insert('users', ['username'=>'toolsadmin','email'=>'toolsadmin@example.test','password_hash'=>'x','role'=>'admin','is_active'=>1,'is_approved'=>1,'created_at'=>$now]);
    $agent = DB::insert('users', ['username'=>'toolsagent','email'=>'toolsagent@example.test','password_hash'=>'x','role'=>'agent','phone'=>'0240000000','is_active'=>1,'is_approved'=>1,'created_at'=>$now]);
    $request = static fn(string $method, string $path, array $post=[], array $query=[]) => App::$router->dispatch(new Request($method, $path, $query, $post, [], ['REMOTE_ADDR'=>'127.0.0.1','HTTP_HOST'=>'localhost']));
    Auth::login(DB::one('SELECT * FROM users WHERE id=?', [$agent]));
    checkTool($request('GET', '/storefront/application')->status === 200, 'approved agent application page');
    $csrf = Session::csrfToken();
    $post = static fn(array $data) => ['_csrf'=>$csrf] + $data;
    $application = ['shop_name'=>'Example shop','subdomain'=>'example','business_name'=>'Example','contact_name'=>'Owner','contact_email'=>'owner@example.test','contact_phone'=>'0240000000'];
    $request('POST','/storefront/application',$post($application));
    $app=(int)DB::val('SELECT id FROM storefront_applications WHERE owner_id=?', [$agent]);
    checkTool($app > 0 && DB::val('SELECT status FROM storefront_applications WHERE id=?', [$app]) === 'pending', 'agent can submit application');
    $request('POST','/storefront/application',$post($application));
    checkTool((int)DB::val('SELECT COUNT(*) FROM storefront_applications WHERE owner_id=?', [$agent]) === 1, 'duplicate pending applications denied');
    foreach (['/admin/storefront-applications','/admin/storefront-preview','/admin/seasonal-music','/admin/order-health','/admin/broadcast-sms','/api/provider-balances'] as $path) checkTool($request('GET', $path)->status === 403, "$path must deny agents");
    $agentDashboard=$request('GET','/')->body;
    checkTool(!str_contains($agentDashboard,'Provider wallet balances'),'Agents must not see provider balances');
    checkTool(!str_contains($agentDashboard,'href="/admin/seasonal-music"'),'Agents must not see seasonal music navigation');
    Auth::login(DB::one('SELECT * FROM users WHERE id=?', [$admin]));
    foreach (['/admin/storefront-applications','/admin/order-health','/admin/broadcast-sms'] as $path) checkTool($request('GET', $path)->status === 200, "$path must load for admins");
    checkTool(str_contains($request('GET','/admin/branding')->body,'href="/admin/seasonal-music"'),'Branding page links to music uploads');
    $home=$request('GET','/admin/storefront-preview');
    $track=$request('GET','/admin/storefront-preview',[],['page'=>'track']);
    checkTool($home->status===200 && str_contains($home->body,'Sample preview') && str_contains($home->body,'Stay connected') && str_contains($home->body,'<div inert>'),'Safe storefront home preview');
    checkTool($track->status===200 && str_contains($track->body,'Track your order') && str_contains($track->body,'<div inert>'),'Safe storefront tracking preview');
    checkTool($request('GET','/admin/storefront-preview',[],['page'=>'invalid'])->status===404,'Unknown preview denied');
    foreach (['ELSBEE','DATAMART','DATABOSSHUB','BROWNDATAHUB','DATASIKA'] as $provider) {
        putenv($provider.'_API_KEY=test');
        putenv($provider.'_BASE_URL=https://'.strtolower($provider).'.example.test');
    }
    ProviderHttp::$transport=static function(string $method,string $url): array {
        if (str_contains($url,'elsbee.example.test')) return [200,['success'=>true,'balance'=>0],null];
        if (str_contains($url,'datamart.example.test')) return [200,['status'=>'success','data'=>['balance'=>'12.50']],null];
        if (str_contains($url,'databosshub.example.test')) return [200,['status'=>'success','data'=>[]],null];
        if (str_contains($url,'browndatahub.example.test')) return [503,['status'=>'success','data'=>['balance'=>99]],null];
        return [200,['balance'=>42.75],null];
    };
    $balances=json_decode($request('GET','/api/provider-balances')->body,true);
    checkTool($balances['elsbee']===0 && $balances['datamart']===12.5 && $balances['databosshub']===null && $balances['browndatahub']===null && $balances['datasika']===42.75,'Provider balances distinguish zero, valid and invalid responses');
    checkTool(str_contains($request('GET','/')->body,'Provider wallet balances'),'Admin dashboard shows provider balances');
    ProviderHttp::$transport=null;
    checkTool($request('GET','/admin/seasonal-music')->status===200,'Admin can manage playlists');
    $request('POST','/admin/seasonal-music',$post(['season'=>'christmas','title'=>'Unlicensed','rights'=>'no']));
    checkTool((int)DB::val('SELECT COUNT(*) FROM seasonal_music_tracks')===0,'Upload requires hosting rights and a file');
    for ($i=1;$i<=5;$i++) DB::insert('seasonal_music_tracks',['season'=>'christmas','title'=>'Test Track '.$i,'filename'=>str_repeat((string)$i,32).'.mp3','created_at'=>$now]);
    DB::insert('seasonal_music_tracks',['season'=>'new_year','title'=>'Other Season','filename'=>str_repeat('a',32).'.mp3','created_at'=>$now]);
    Settings::set('dashboard_seasonal_theme','christmas');
    $dashboard=$request('GET','/')->body;
    checkTool(str_contains($dashboard,'Test Track 5') && !str_contains($dashboard,'Other Season') && str_contains($dashboard,'<audio controls'),'Five tracks render for the active season only');
    checkTool(str_contains($dashboard,'<span>Seasonal Music</span>'),'Admin navigation links to seasonal music');
    checkTool(str_contains($dashboard,'Maintenance mode') && str_contains($dashboard,'Support widget') && str_contains($dashboard,'AI assistant widget'),'Admin dashboard includes site controls');
    $request('POST','/admin/widgets/support',$post([]));
    checkTool(Settings::get('widget_support_enabled')==='0','Support widget control works');
    $request('POST','/admin/widgets/ai',$post([]));
    checkTool(Settings::get('widget_ai_enabled')==='0','AI widget control works');
    $request('POST','/admin/maintenance',$post([]));
    checkTool(Settings::get('maintenance')==='1','Maintenance control works');
    $request('POST','/admin/maintenance',$post([]));
    checkTool(Settings::get('maintenance')==='0','Maintenance can be disabled again');
    Settings::set('dashboard_seasonal_theme','off');
    $request('POST','/admin/storefront-applications',$post(['application_id'=>$app,'decision'=>'approve']));
    checkTool(DB::val('SELECT status FROM storefront_applications WHERE id=?', [$app]) === 'approved', 'approval must update application');
    checkTool(DB::val('SELECT status FROM storefronts WHERE application_id=?', [$app]) === 'pending_setup', 'approval must create pending storefront');
    $request('POST','/admin/storefront-applications',$post(['application_id'=>$app,'decision'=>'activate']));
    checkTool(DB::val('SELECT status FROM storefronts WHERE application_id=?', [$app]) === 'pending_setup', 'activation must require confirmation');
    $request('POST','/admin/storefront-applications',$post(['application_id'=>$app,'decision'=>'activate','confirmed'=>'yes']));
    checkTool(DB::val('SELECT status FROM storefronts WHERE application_id=?', [$app]) === 'active', 'confirmed activation');
    Auth::login(DB::one('SELECT * FROM users WHERE id=?', [$agent]));
    checkTool($request('GET','/storefront/application')->status === 200, 'approved owner page');
    $request('POST','/storefront/application',$post(['action'=>'save_branding','shop_name'=>'Updated shop','primary_color'=>'#123456','accent_color'=>'#abcdef']));
    checkTool(DB::val('SELECT name FROM storefronts WHERE application_id=?', [$app]) === 'Updated shop', 'owner branding saved');
    Auth::login(DB::one('SELECT * FROM users WHERE id=?', [$admin]));
    $sms = ['target'=>'all','provider'=>'arkesel','message'=>'Test message'];
    $response = $request('POST','/admin/broadcast-sms',$post($sms + ['action'=>'preview']));
    checkTool(str_contains($response->body, '1 unique recipients') && (int)DB::val('SELECT COUNT(*) FROM sms_broadcasts') === 0, 'preview must not queue');
    $request('POST','/admin/broadcast-sms',$post($sms + ['action'=>'send']));
    checkTool((int)DB::val("SELECT COUNT(*) FROM sms_broadcast_recipients WHERE phone='0240000000' AND status='pending'") === 1, 'queue must save pending recipients');
    $broadcast = (int)DB::val('SELECT id FROM sms_broadcasts ORDER BY id DESC LIMIT 1');
    $request('POST', '/admin/broadcast-sms/'.$broadcast.'/cancel', $post([]));
    checkTool((int)DB::val("SELECT COUNT(*) FROM sms_broadcast_recipients WHERE broadcast_id=? AND status='cancelled'", [$broadcast]) === 1, 'cancel must stop pending recipients');
    DB::insert('transactions', ['user_id'=>$agent,'reference'=>'TOOL-TEST','network'=>'MTN','volume'=>'1GB','recipient'=>'0240000000','amount'=>1,'status'=>'pending','created_at'=>$now,'updated_at'=>$now]);
    checkTool(str_contains($request('GET','/admin/order-health',[],['q'=>'TOOL-TEST'])->body, 'TOOL-TEST'), 'lookup must find transaction');
    Settings::set('brand_primary', '#b00020');
    checkTool(str_contains($request('GET','/ai-chat')->body, '--c-primary:#b00020'), 'configured brand colour must reach assistant');
    echo "admin tools passed\n";
} catch (Throwable $e) {
    fwrite(STDERR, $e . "\n");
    exit(1);
}
