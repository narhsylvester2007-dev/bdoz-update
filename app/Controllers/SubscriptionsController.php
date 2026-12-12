<?php
declare(strict_types=1);
namespace App\Controllers;
use App\Core\{App,Auth,DB,Env,Request,Response,Settings};
use App\Services\{Commission,Paystack,Smm,YoyoMedia};
final class SubscriptionsController
{
    private const SERVICES=[
        ['slug'=>'netflix','name'=>'Netflix','tagline'=>'Stream movies & series','bg'=>'#000000','text_color'=>'#E50914'],
        ['slug'=>'snapchat_plus','name'=>'Snapchat Plus','tagline'=>'Exclusive Snap features','bg'=>'#FFFC00','text_color'=>'#000000'],
        ['slug'=>'apple_music','name'=>'Apple Music','tagline'=>'100M+ songs, ad-free','bg'=>'linear-gradient(135deg,#fc5c7d,#6a3093)','text_color'=>'#ffffff'],
        ['slug'=>'spotify','name'=>'Spotify','tagline'=>'Music & podcasts','bg'=>'#191414','text_color'=>'#1DB954'],
        ['slug'=>'icloud','name'=>'iCloud Storage','tagline'=>'Secure cloud backup','bg'=>'#0ea5e9','text_color'=>'#ffffff'],
        ['slug'=>'apple_tv','name'=>'Apple TV','tagline'=>'Original shows & films','bg'=>'#1c1c1e','text_color'=>'#ffffff'],
    ];
    private const PLATFORMS=[['slug'=>'instagram','name'=>'Instagram','color'=>'#E1306C'],['slug'=>'youtube','name'=>'YouTube','color'=>'#FF0000'],['slug'=>'tiktok','name'=>'TikTok','color'=>'#010101'],['slug'=>'facebook','name'=>'Facebook','color'=>'#1877F2'],['slug'=>'twitter','name'=>'X / Twitter','color'=>'#000000'],['slug'=>'telegram','name'=>'Telegram','color'=>'#2CA5E0'],['slug'=>'snapchat','name'=>'Snapchat','color'=>'#FFFC00'],['slug'=>'spotify','name'=>'Spotify','color'=>'#1DB954'],['slug'=>'other','name'=>'Other','color'=>'#64748b']];
    private function prices(): array { return array_map(function($s){$v=Settings::get('sub_price_'.$s['slug']);$s['price']=is_numeric($v)?(float)$v:null;return $s;},self::SERVICES); }
    public function index(Request $r): Response { return view('subscriptions/index',['pageTitle'=>'Subscriptions','services'=>$this->prices()]); }
    public function pricesPage(Request $r): Response
    {
        if(!Auth::isAdmin()) return redirect('/login');
        if($r->method==='POST') { foreach(self::SERVICES as $s) { $v=$r->str('price_'.$s['slug']);if($v==='' || is_numeric($v)) Settings::set('sub_price_'.$s['slug'],$v); } return redirect('/admin/subscription-prices','completed','✅ Subscription prices updated'); }
        return view('subscriptions/prices',['pageTitle'=>'Subscription Prices','services'=>$this->prices()],'layouts/dashboard');
    }
    public function smm(Request $r): Response
    {
        $group=[]; foreach(Smm::services() as $s) $group[$s['platform']][]=$s; $platforms=[]; foreach(self::PLATFORMS as $p) if(isset($group[$p['slug']])) { $p['services']=$group[$p['slug']];$platforms[]=$p; }
        return view('subscriptions/smm',['pageTitle'=>'SMM Services','platforms'=>$platforms,'paystack_key'=>(string)Env::get('PAYSTACK_PUBLIC_KEY','')]);
    }
    public function init(Request $r): Response
    {
        $sid=$r->str('service_id');$link=$r->str('link');$email=$r->str('email');$phone=$r->str('phone');
        if($sid==='' || $link==='' || $email==='') return Response::json(['error'=>'Service, link, and email are required'],400);
        $q=$r->input('quantity'); if(!is_scalar($q) || !preg_match('/^\d+$/',(string)$q) || (int)$q<1) return Response::json(['error'=>'Invalid quantity'],400); $q=(int)$q;
        $svc=null; foreach(Smm::services() as $s) if($s['service_id']===$sid) {$svc=$s;break;} if(!$svc) return Response::json(['error'=>'Service not available'],400);
        if($q<$svc['min_qty'] || $q>$svc['max_qty']) return Response::json(['error'=>'Quantity must be between '.$svc['min_qty'].' and '.$svc['max_qty']],400);
        $amount=max(0.01,round($svc['price_ghs']*$q/1000,2,PHP_ROUND_HALF_EVEN))+3; $ref='SMM'.strtoupper(bin2hex(random_bytes(8))); $now=DB::now();
        DB::insert('subscription_orders',['reference'=>$ref,'service_id'=>$sid,'service_name'=>$svc['name'],'quantity'=>$q,'link'=>$link,'amount'=>$amount,'status'=>'awaiting_payment','payment_method'=>'paystack','paystack_ref'=>$ref,'customer_email'=>$email,'customer_phone'=>$phone ?: null,'created_at'=>$now,'updated_at'=>$now]);
        return Response::json(['reference'=>$ref,'amount'=>Commission::addPaystackFee($amount),'subtotal'=>$amount]);
    }
    public function verify(Request $r): Response
    {
        $ref=$r->str('reference');if(!$ref) return redirect('/smm','error','Invalid payment reference');
        $order=DB::one('SELECT * FROM subscription_orders WHERE paystack_ref = ?',[$ref]); if(!$order) return redirect('/smm','error','Order not found');
        $path='/smm/order/'.rawurlencode($order['reference']); if($order['status']!=='awaiting_payment') return redirect($path,'completed','✅ Order already processed!');
        $payment=Paystack::verifyTransaction($ref);$data=$payment['data'] ?? [];
        if(empty($payment['status']) || !is_array($data) || ($data['status'] ?? '')!=='success' || strtoupper((string)($data['currency'] ?? ''))!=='GHS' || ($data['reference'] ?? '')!==$ref) return redirect($path,'error','Payment could not be verified. Please contact support.');
        $result=Smm::settle($ref,(float)($data['amount'] ?? 0)/100);
        if(($result['status'] ?? '')==='error') return redirect($path,'error',(string)$result['message']);
        if(!empty($result['order_failed'])) return redirect($path,'error','Payment received but order failed: '.$result['message'].'. Contact support with ref: '.$order['reference']);
        return redirect($path,'completed','✅ '.$order['service_name'].' order placed! Delivery starts shortly.');
    }
    public function status(Request $r): Response { $o=DB::one('SELECT * FROM subscription_orders WHERE reference = ?',[$r->param('reference')]);if(!$o)return App::notFound($r); return view('subscriptions/status',['pageTitle'=>'SMM Order — '.$o['reference'],'order'=>Smm::refresh($o,true)]); }
    public function poll(Request $r): Response { $o=DB::one('SELECT * FROM subscription_orders WHERE reference = ?',[$r->param('reference')]);if(!$o)return Response::json(['error'=>'Not found'],404);$o=Smm::refresh($o);return Response::json(['status'=>$o['status'],'reference'=>$o['reference']]); }
    public function admin(Request $r): Response
    {
        if(!Auth::isAdmin()) return redirect('/login');
        if($r->method==='POST') { $rate=$r->str('usd_to_ghs','15');if(is_numeric($rate))Settings::set('smm_usd_to_ghs',$rate);$id=$r->str('yoyo_id');$action=$r->str('action');
            if($action==='delete_service' && $id!=='') {DB::exec('DELETE FROM site_config WHERE `key` = ?',['smm_service_'.$id]);return redirect('/admin/smm','completed','Service removed');}
            if($action==='save_service') { $name=$r->str('name');$price=$r->str('price','0');$min=$r->str('min_qty','10');$max=$r->str('max_qty','10000');$platform=$r->str('platform','other');
                if(!$id || !$name)return redirect('/admin/smm','error','Service ID and name are required');
                if(!is_numeric($price) || !preg_match('/^-?\d+$/',$min) || !preg_match('/^-?\d+$/',$max))return redirect('/admin/smm','error','Invalid price or quantity values');
                Settings::set('smm_service_'.$id,implode('|',[$id,$price,$name,$platform,$min,$max]));return redirect('/admin/smm','completed','✅ Service "'.$name.'" saved');
            } return redirect('/admin/smm');
        }
        $result=YoyoMedia::getServices(); $catalog=$result['data'] ?? []; $rates=[]; foreach($catalog as $item) { $id=(string)($item['services'] ?? $item['service'] ?? $item['id'] ?? ''); $rates[$id]=(float)($item['rate'] ?? 0); } return view('subscriptions/admin',['pageTitle'=>'Manage SMM Services','configured'=>Smm::services(),'yoyo_services'=>$catalog,'rate_lookup'=>$rates,'platforms'=>self::PLATFORMS,'usd_to_ghs'=>(float)Settings::get('smm_usd_to_ghs','15')],'layouts/dashboard');
    }
    public function orders(Request $r): Response { if(!Auth::isAdmin())return redirect('/login');return view('subscriptions/orders',['pageTitle'=>'SMM Orders','orders'=>DB::all("SELECT * FROM subscription_orders WHERE reference LIKE 'SMM%' ORDER BY created_at DESC LIMIT 200")],'layouts/dashboard'); }
}
