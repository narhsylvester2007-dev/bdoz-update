<?php
declare(strict_types=1);
define('BASE_PATH', dirname(__DIR__));
spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'App\\')) {
        $file = BASE_PATH . '/app/' . str_replace('\\', '/', substr($class, 4)) . '.php';
        if (is_file($file)) require $file;
    }
});
use App\Core\{DB, Session};
use App\Services\{Storefront, StorefrontOrderEmail};

function check(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
$now = DB::now();
$admin = DB::insert('users', ['username'=>'sfadmin','email'=>'sfadmin@example.com','password_hash'=>'x','role'=>'admin','created_at'=>$now]);
$owner = DB::insert('users', ['username'=>'sfowner','email'=>'sfowner@example.com','password_hash'=>'x','role'=>'agent','is_active'=>1,'is_approved'=>1,'created_at'=>$now]);
$app = DB::insert('storefront_applications', ['owner_id'=>$owner,'shop_name'=>'Shop','requested_subdomain'=>'shop','business_name'=>'Shop','contact_name'=>'Owner','contact_email'=>'sfowner@example.com','contact_phone'=>'0240000000','payment_mode'=>'bdoz','created_at'=>$now,'updated_at'=>$now]);
$id = DB::insert('storefronts', ['application_id'=>$app,'owner_id'=>$owner,'name'=>'Shop','subdomain'=>'shop','custom_domain'=>'shop.example.net','custom_domain_status'=>'verified','payment_mode'=>'bdoz','status'=>'active','created_at'=>$now]);
$shop = Storefront::resolveHost('SHOP.bestdataofferzone.shop:8811');
check($shop !== null && (int) $shop['id'] === $id, 'subdomain resolution');
check((int) Storefront::resolveHost('shop.example.net')['id'] === $id, 'verified custom domain');
check(Storefront::resolveHost('www.bestdataofferzone.shop') === null, 'base domain excluded');
check(Storefront::resolveHost('nested.shop.bestdataofferzone.shop') === null, 'nested subdomain excluded');
DB::update('storefronts', ['custom_domain_status'=>'pending'], 'id = ?', [$id]);
check(Storefront::resolveHost('shop.example.net') === null, 'unverified custom domain excluded');
DB::insert('bundle_prices',['owner_id'=>$admin,'network'=>'MTN','volume'=>'2GB','price_type'=>'api','price'=>10,'is_active'=>1,'updated_at'=>$now]);
DB::insert('storefront_bundles',['storefront_id'=>$id,'network'=>'MTN','volume'=>'2GB','owner_margin'=>2,'customer_price'=>15,'is_active'=>1,'created_at'=>$now]);
$prices = Storefront::prices($shop);
check(count($prices) === 1 && $prices[0]['agent_price'] === 12.0 && $prices[0]['price'] === 15.0 && $prices[0]['available'], 'owner prices');
$agent = DB::insert('storefront_agents',['storefront_id'=>$id,'display_name'=>'Agent','email'=>'sfagent@example.com','path_slug'=>'agent','password_hash'=>'x','status'=>'active','created_at'=>$now]);
DB::insert('storefront_agent_prices',['storefront_agent_id'=>$agent,'network'=>'MTN','volume'=>'2GB','price'=>11,'is_active'=>1,'updated_at'=>$now]);
$prices = Storefront::prices($shop, ['id'=>$agent]);
check(!$prices[0]['available'] && $prices[0]['pricing_needs_review'], 'underpriced agent price rejected');
Session::set('storefront_agent_storefront_id', $id);
Session::set('storefront_agent_id', $agent);
check((int) Storefront::agent($shop)['id'] === $agent, 'agent session');
DB::update('storefront_agents',['status'=>'suspended'],'id = ?',[$agent]);
check(Storefront::agent($shop) === null && Session::get('storefront_agent_id') === null, 'suspended agent session revoked');
$order = DB::insert('storefront_orders',['reference'=>'SFO123','paystack_ref'=>'SFO123','storefront_id'=>$id,'network'=>'MTN','volume'=>'2GB','recipient'=>'0240000000','amount'=>15,'charge_amount'=>15.45,'cost'=>10,'shop_earning'=>5,'created_at'=>$now,'updated_at'=>$now]);
$event = DB::insert('delivery_status_events',['storefront_order_id'=>$order,'status'=>'completed','message'=>'done','source'=>'provider','created_at'=>$now]);
$email = DB::insert('storefront_order_emails',['event_id'=>$event,'recipient'=>'sfowner@example.com','next_attempt_at'=>$now]);
StorefrontOrderEmail::$transport = static fn($to,$subject,$body) => [true, 'sent'];
StorefrontOrderEmail::sendPending();
$row = DB::one('SELECT * FROM storefront_order_emails WHERE id = ?', [$email]);
check($row['status'] === 'sent' && (int) $row['attempts'] === 1 && $row['sent_at'] !== null, 'successful email');
$email = DB::insert('storefront_order_emails',['event_id'=>$event,'recipient'=>'other@example.com','next_attempt_at'=>$now]);
StorefrontOrderEmail::$transport = static fn($to,$subject,$body) => [false, 'temporary failure'];
StorefrontOrderEmail::sendPending();
$row = DB::one('SELECT * FROM storefront_order_emails WHERE id = ?', [$email]);
check($row['status'] === 'pending' && (int) $row['attempts'] === 1 && $row['last_error'] === 'temporary failure' && $row['next_attempt_at'] > $now, 'failed email scheduled for retry');
echo "storefront services passed\n";