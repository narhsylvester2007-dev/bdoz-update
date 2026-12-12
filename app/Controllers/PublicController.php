<?php
declare(strict_types=1);
namespace App\Controllers;
use App\Core\{App,DB,Env,Request,Response};
use App\Services\PhoneLookup;
final class PublicController
{
    public function landing(Request $req): Response { return view('public/landing', [], null); }
    public function terms(Request $req): Response { return view('public/terms',['pageTitle'=>'Terms of Service']); }
    public function privacy(Request $req): Response { return view('public/privacy',['pageTitle'=>'Privacy Policy']); }
    public function lookup(Request $req): array
    {
        $phone = $req->method==='GET' ? $req->str('phone') : trim((string)($req->post['phone'] ?? $req->post['phoneNumber'] ?? ''));
        $network=$req->str('network');
        if (($req->query['ping'] ?? '')==='1' || ($req->method==='GET' && $phone==='')) return ['ok'=>true,'has_secret'=>trim((string)Env::get('PAYSTACK_SECRET_KEY',''))!=='','phone_lookup'=>true,'module'=>BASE_PATH.'/app/Services/PhoneLookup.php'];
        try { return PhoneLookup::lookupName($phone,$network,trim(explode(',',$req->header('X-Forwarded-For') ?? $req->ip())[0])); }
        catch (\Throwable $e) { return ['success'=>false,'message'=>(new \ReflectionClass($e))->getShortName().': '.$e->getMessage()]; }
    }
    public function agent(Request $req): Response
    {
        $agent=DB::one("SELECT * FROM users WHERE LOWER(username) = ? AND role IN ('agent','subagent') AND is_active = 1 AND is_approved = 1",[strtolower((string)$req->param('username'))]);
        if (!$agent) return App::notFound($req);
        $orders=(int)DB::val("SELECT COUNT(*) FROM transactions WHERE sold_by = ? AND status = 'completed' AND network != 'TOPUP'",[$agent['id']]);
        $networks=DB::all("SELECT network, COUNT(*) AS cnt FROM transactions WHERE sold_by = ? AND status = 'completed' GROUP BY network",[$agent['id']]);
        return view('public/agent_profile',['agent'=>$agent,'bundles'=>\App\Services\BundleCatalog::forUser($agent,'customer'),'total_orders'=>$orders,'networks'=>$networks,'purchase_link'=>'/buy/'.str_replace(' ','-',$agent['username']),'pageTitle'=>$agent['username']]);
    }
}