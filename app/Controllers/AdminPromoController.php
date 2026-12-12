<?php
declare(strict_types=1);
namespace App\Controllers;
use App\Core\{Auth,DB,Request,Response};
use App\Services\Mailer;
final class AdminPromoController
{
    private function expiry(string $value): ?string
    {
        $date=\DateTimeImmutable::createFromFormat('!Y-m-d',$value,new \DateTimeZone('UTC'));
        return $date && $date->format('Y-m-d')===$value ? $date->format('Y-m-d H:i:s') : null;
    }
    private function code(): string
    {
        $chars='ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
        do { $code=''; for($i=0;$i<16;$i++) $code.=$chars[random_int(0,35)]; } while(DB::val('SELECT 1 FROM promo_codes WHERE code=?',[$code]));
        return $code;
    }
    private function create(string $network,string $volume,int $maxUses,?string $expires): int
    {
        return DB::insert('promo_codes',['code'=>$this->code(),'network'=>$network,'volume'=>$volume,'max_uses'=>$maxUses,'uses'=>0,'is_active'=>1,'created_by'=>Auth::id(),'created_at'=>DB::now(),'expires_at'=>$expires]);
    }
    private function audit(Request $req,string $action,string $detail): void
    {
        DB::insert('audit_logs',['admin_id'=>Auth::id(),'action'=>$action,'detail'=>mb_substr($detail,0,500),'ip_address'=>substr($req->ip(),0,45),'created_at'=>DB::now()]);
    }
    public function index(Request $req): Response
    {
        if (!Auth::isAdmin()) return redirect('/');
        if ($req->method==='POST') {
            $action=$req->str('action');
            if ($action==='create') {
                $network=strtoupper($req->str('network')); $volume=$req->str('volume'); $count=max(0,min($req->int('count',1),50)); $uses=$req->int('max_uses',1); $expires=$this->expiry($req->str('expires_at'));
                DB::transaction(function() use ($req,$network,$volume,$count,$uses,$expires): void { for($i=0;$i<$count;$i++) $this->create($network,$volume,$uses,$expires); $this->audit($req,'promo_codes_created',"$count codes for $network $volume"); });
                return redirect('/admin/promo-codes','completed',"✅ $count promo code(s) generated");
            }
            $id=$req->int('code_id'); $promo=DB::one('SELECT id FROM promo_codes WHERE id=?',[$id]);
            if ($promo && $action==='deactivate') { DB::update('promo_codes',['is_active'=>0],'id=?',[$id]); return redirect('/admin/promo-codes','completed','Promo code deactivated'); }
            if ($promo && $action==='delete') { DB::transaction(function() use($id): void { DB::exec('DELETE FROM promo_code_claims WHERE promo_id=?',[$id]); DB::exec('DELETE FROM promo_codes WHERE id=?',[$id]); }); return redirect('/admin/promo-codes','completed','Promo code deleted'); }
            return redirect('/admin/promo-codes');
        }
        $now=new \DateTimeImmutable('now',new \DateTimeZone('UTC')); $month=max(1,min(12,$req->int('reward_month',(int)$now->format('n')))); $year=$req->int('reward_year',(int)$now->format('Y'));
        if ($year<1 || $year>9999) $year=(int)$now->format('Y');
        $start=new \DateTimeImmutable(sprintf('%04d-%02d-01 00:00:00',$year,$month),new \DateTimeZone('UTC')); $end=$start->modify('last day of this month')->setTime(23,59,59);
        $leaderboard=DB::all("SELECT u.id,u.username,u.role,COALESCE(SUM(t.amount),0) AS sales,COUNT(t.id) AS orders FROM users u LEFT JOIN transactions t ON (t.user_id=u.id OR t.sold_by=u.id) AND t.status='completed' AND t.network<>'TOPUP' AND t.created_at>=? AND t.created_at<=? WHERE u.role IN ('agent','subagent') AND u.is_active=1 AND u.is_approved=1 GROUP BY u.id,u.username,u.role ORDER BY sales DESC",[$start->format('Y-m-d H:i:s'),$end->format('Y-m-d H:i:s')]);
        return view('admin/promo',['pageTitle'=>'Promo Codes','active'=>'admin_promo','codes'=>DB::all('SELECT * FROM promo_codes ORDER BY created_at DESC'),'networks'=>['MTN','AT','TEL'],'leaderboard'=>$leaderboard,'filter_month'=>$month,'filter_year'=>$year,'now_year'=>(int)$now->format('Y')],'layouts/dashboard');
    }
    public function reward(Request $req): Response
    {
        if (!Auth::isAdmin()) return Response::json(['error'=>'Unauthorized'],403);
        $network=strtoupper($req->str('reward_network')); $volume=$req->str('reward_volume'); $expires=$this->expiry($req->str('reward_expires_at')); $ids=$req->post['reward_agents']??[];
        if (!is_array($ids)) $ids=[$ids];
        if ($network==='' || $volume==='' || !$ids) return redirect('/admin/promo-codes','error','Please select a network, volume, and at least one agent.');
        $sent=0; $failed=0;
        foreach ($ids as $id) {
            if (!is_scalar($id) || !ctype_digit((string)$id)) continue;
            $agent=DB::one('SELECT * FROM users WHERE id=?',[(int)$id]); if (!$agent) continue;
            $promoId=$this->create($network,$volume,1,$expires); $code=(string)DB::val('SELECT code FROM promo_codes WHERE id=?',[$promoId]);
            DB::insert('promo_code_claims',['promo_id'=>$promoId,'user_id'=>$agent['id'],'is_reward'=>1,'created_at'=>DB::now()]);
            $brand=setting('brand_name'); $html='<h2>🏆 Best Agent Reward</h2><p>Hi <strong>'.e($agent['username']).'</strong>,</p><p>Congratulations! You have been selected as a top-performing agent on '.e($brand).'.</p><p>Your promo code: <strong>'.e($code).'</strong></p><p>'.e($network.' '.$volume).' · Expires: '.e($expires?dt($expires,'d M Y'):'No expiry').'</p><p>Log in and go to Claim Promo to receive your bundle.</p>';
            try { [$ok]=Mailer::send($agent['email'],"🎁 You've been rewarded! Your free $network $volume bundle",$html); if ($ok) $sent++; else $failed++; } catch(\Throwable) { $failed++; }
            DB::insert('notifications',['user_id'=>$agent['id'],'message'=>"🎁 You've been rewarded! Check your email for a free $network $volume promo code.",'type'=>'completed','link'=>'/promo','created_at'=>DB::now()]);
        }
        $this->audit($req,'reward_agents',"$network $volume → ".count($ids)." agents | Sent: $sent | Failed: $failed");
        if ($sent===0) return redirect('/admin/promo-codes','error','❌ No emails sent. Check mail configuration.');
        return redirect('/admin/promo-codes','completed',"🎉 Rewarded $sent agent(s) with unique $network $volume promo codes!".($failed?" ($failed email(s) failed)":''));
    }
}
