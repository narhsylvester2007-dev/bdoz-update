<?php
declare(strict_types=1);
namespace App\Controllers;
use App\Core\{Auth, DB, Env, Request, Response};

final class StorefrontApplicationController
{
    public function index(Request $req): Response
    {
        $user=Auth::user();
        if (!$user || $user['role'] !== 'agent' || !(int)$user['is_approved']) return redirect('/', 'error', 'Storefront applications are available to approved agents.');
        $owner=(int)$user['id'];
        $app=DB::one('SELECT * FROM storefront_applications WHERE owner_id=? ORDER BY created_at DESC,id DESC LIMIT 1', [$owner]);
        $shop=DB::one('SELECT * FROM storefronts WHERE owner_id=?', [$owner]);
        $base=strtolower(trim((string)Env::get('STOREFRONT_BASE_DOMAIN','bestdataofferzone.shop'), '.'));
        if ($req->method === 'POST') {
            if ($shop) {
                if ($req->str('action') !== 'save_branding') return redirect('/storefront/application', 'error', 'This storefront already exists.');
                $name=$req->str('shop_name'); $tagline=$req->str('tagline'); $description=$req->str('description');
                $primary=$req->str('primary_color'); $accent=$req->str('accent_color');
                if ($name === '' || mb_strlen($name)>120 || mb_strlen($tagline)>160 || mb_strlen($description)>2000 || !preg_match('/^#[0-9a-f]{6}$/iD',$primary) || !preg_match('/^#[0-9a-f]{6}$/iD',$accent)) return redirect('/storefront/application','error','Enter a valid shop name, description and colours.');
                DB::update('storefronts', ['name'=>$name,'tagline'=>$tagline,'description'=>$description,'primary_color'=>strtolower($primary),'accent_color'=>strtolower($accent)], 'id=? AND owner_id=?', [$shop['id'],$owner]);
                return redirect('/storefront/application','completed','Storefront branding saved.');
            }
            if ($app && in_array($app['status'], ['pending','approved'], true)) return redirect('/storefront/application','error','You already have an active application.');
            $name=$req->str('shop_name'); $subdomain=strtolower($req->str('subdomain')); $domain=strtolower(rtrim($req->str('custom_domain'),'.'));
            $business=$req->str('business_name'); $description=$req->str('business_description'); $contact=$req->str('contact_name'); $email=strtolower($req->str('contact_email')); $phone=$req->str('contact_phone');
            $reserved=['admin','api','app','assets','auth','dashboard','help','login','mail','register','static','support','www'];
            if ($name === '' || mb_strlen($name)>120 || !preg_match('/^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/D',$subdomain) || in_array($subdomain,$reserved,true)
                || ($domain !== '' && (strlen($domain)>253 || !preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/D',$domain) || $domain===$base || str_ends_with($domain,'.'.$base)))
                || $business === '' || mb_strlen($business)>160 || mb_strlen($description)>2000 || $contact === '' || mb_strlen($contact)>120 || $phone === '' || mb_strlen($phone)>30 || strlen($email)>120 || !filter_var($email,FILTER_VALIDATE_EMAIL)) {
                return redirect('/storefront/application','error','Check the shop, domain, business and contact details and try again.');
            }
            $now=DB::now();
            $data=['shop_name'=>$name,'requested_subdomain'=>$subdomain,'custom_domain'=>$domain ?: null,'business_name'=>$business,'business_description'=>$description,'contact_name'=>$contact,'contact_email'=>$email,'contact_phone'=>$phone,'payment_mode'=>'bdoz','paystack_account_name'=>null,'paystack_account_email'=>null,'status'=>'pending','review_reason'=>null,'reviewed_by'=>null,'reviewed_at'=>null,'updated_at'=>$now];
            try {
                DB::transaction(function () use ($owner,$data,$now,$user,$name,$subdomain,$domain): void {
                    $lock=DB::driver()==='mysql' ? ' FOR UPDATE' : '';
                    $admin=DB::one("SELECT id FROM users WHERE role='admin' AND is_active=1 ORDER BY id LIMIT 1".$lock);
                    if (!$admin) throw new \InvalidArgumentException('No active administrator is available to review applications.');
                    $latest=DB::one('SELECT * FROM storefront_applications WHERE owner_id=? ORDER BY created_at DESC,id DESC LIMIT 1'.$lock,[$owner]);
                    if (($latest && in_array($latest['status'],['pending','approved'],true)) || DB::one('SELECT id FROM storefronts WHERE owner_id=?',[$owner])) throw new \InvalidArgumentException('You already have an active application or storefront.');
                    $conflict=DB::one("SELECT id FROM storefront_applications WHERE owner_id<>? AND status IN ('pending','approved') AND (requested_subdomain=? OR (custom_domain IS NOT NULL AND custom_domain=?))",[$owner,$subdomain,$domain ?: null])
                        ?: DB::one('SELECT id FROM storefronts WHERE subdomain=? OR (custom_domain IS NOT NULL AND custom_domain=?)',[$subdomain,$domain ?: null]);
                    if ($conflict) throw new \InvalidArgumentException('The subdomain or custom domain is already requested or in use.');
                    if ($latest) DB::update('storefront_applications',$data,'id=? AND owner_id=?',[$latest['id'],$owner]);
                    else DB::insert('storefront_applications',$data+['owner_id'=>$owner,'created_at'=>$now]);
                    foreach (DB::all("SELECT id FROM users WHERE role='admin' AND is_active=1") as $recipient) DB::insert('notifications',['user_id'=>$recipient['id'],'message'=>mb_substr('New storefront application from '.$user['username'].': '.$name,0,500),'type'=>'info','link'=>'/admin/storefront-applications','created_at'=>$now]);
                });
            } catch (\InvalidArgumentException $e) {
                return redirect('/storefront/application','error',$e->getMessage());
            }
            return redirect('/storefront/application','completed','Application submitted for review.');
        }
        return view('storefront_owner/apply', ['pageTitle'=>'My Storefront','active'=>'storefront.application','application'=>$app,'storefront'=>$shop,'current_user'=>$user,'base_domain'=>$base], 'layouts/dashboard');
    }
}
