<?php
declare(strict_types=1);
namespace App\Controllers;
use App\Core\{Auth,DB,Request,Response};
use App\Services\Provider;
final class PromoController
{
    public function claim(Request $req): Response
    {
        $user=Auth::user(); if (!in_array($user['role'],['agent','subagent'],true)) return redirect('/');
        if ($req->method==='POST') {
            $code=$req->str('code'); $phone=$req->str('phone') ?: $user['phone'];
            if (!$phone) return redirect('/promo','error','Please enter your phone number to receive the bundle.');
            $ref='PROMO_'.strtoupper(bin2hex(random_bytes(6)));
            $state=DB::transaction(function () use ($user,$code,$phone,$ref) {
                $lock=DB::driver()==='mysql' ? ' FOR UPDATE' : '';
                $promo=DB::one('SELECT * FROM promo_codes WHERE code = ?'.$lock,[$code]);
                if (!$promo || !$promo['is_active'] || $promo['uses'] >= $promo['max_uses'] || ($promo['expires_at'] && $promo['expires_at'] < DB::now())) return ['error'=>'❌ Invalid or expired promo code.'];
                $number=$phone; if (str_starts_with($number,'233')) $number='0'.substr($number,3); $prefix=substr($number,0,3);
                $allowed=['MTN'=>['024','054','055','059','025'],'AT'=>['026','056','027','057'],'TEL'=>['020','050']][strtoupper($promo['network'])] ?? [];
                if ($allowed && !in_array($prefix,$allowed,true)) return ['error'=>"❌ This promo is for {$promo['network']} numbers only. Please enter a valid {$promo['network']} number."];
                $claim=DB::one('SELECT * FROM promo_code_claims WHERE promo_id = ? AND user_id = ?'.$lock,[$promo['id'],$user['id']]);
                if ($claim && $claim['claimed_at']!==null) return ['error'=>'❌ You have already claimed this promo code.'];
                if (!DB::exec('UPDATE promo_codes SET uses=uses+1 WHERE id=? AND is_active=1 AND uses<max_uses',[$promo['id']])) return ['error'=>'❌ Invalid or expired promo code.'];
                if ($claim) DB::update('promo_code_claims',['phone'=>$phone,'reference'=>$ref,'claimed_at'=>DB::now()],'id = ?',[$claim['id']]);
                else DB::insert('promo_code_claims',['promo_id'=>$promo['id'],'user_id'=>$user['id'],'phone'=>$phone,'reference'=>$ref,'claimed_at'=>DB::now(),'created_at'=>DB::now()]);
                DB::insert('transactions',['user_id'=>$user['id'],'reference'=>$ref,'network'=>$promo['network'],'volume'=>$promo['volume'],'recipient'=>$phone,'amount'=>0,'cost'=>0,'profit'=>0,'status'=>'pending','payment_method'=>'promo','price_type'=>'promo','datawax_order'=>$ref,'provider'=>Provider::forNetwork($promo['network']),'created_at'=>DB::now(),'updated_at'=>DB::now()]);
                return ['promo'=>$promo,'preassigned'=>(bool)$claim];
            });
            if (isset($state['error'])) return redirect('/promo','error',$state['error']);
            $promo=$state['promo']; $result=Provider::placeOrder($promo['network'],$promo['volume'],$phone,$ref);
            if (($result['status'] ?? 0)===1) {
                DB::update('transactions',['datawax_order'=>(string)($result['order_id'] ?? ''),'provider'=>$result['provider'] ?? 'elsbee','updated_at'=>DB::now()],'reference = ?',[$ref]);
                return redirect('/promo','completed',"🎉 {$promo['network']} {$promo['volume']} is on its way to $phone!");
            }
            if (($result['outcome_unknown'] ?? true)===false) DB::transaction(function () use ($ref,$promo,$state,$user) {
                if (!DB::exec("DELETE FROM transactions WHERE reference = ? AND status = 'pending'",[$ref])) return;
                DB::exec('UPDATE promo_codes SET uses = uses - 1 WHERE id = ? AND uses > 0',[$promo['id']]);
                if ($state['preassigned']) DB::update('promo_code_claims',['phone'=>null,'reference'=>null,'claimed_at'=>null],'promo_id = ? AND user_id = ? AND reference = ?',[$promo['id'],$user['id'],$ref]);
                else DB::exec('DELETE FROM promo_code_claims WHERE promo_id = ? AND user_id = ? AND reference = ?',[$promo['id'],$user['id'],$ref]);
            });
            return redirect('/promo','error',($result['outcome_unknown'] ?? true) ? 'Order submission is being verified. Please contact support before retrying.' : '❌ Order failed: '.($result['message'] ?? 'Unknown error'));
        }
        $rewards=DB::all('SELECT pc.*, p.code, p.network, p.volume, p.expires_at FROM promo_code_claims pc JOIN promo_codes p ON p.id=pc.promo_id WHERE pc.user_id = ? AND pc.is_reward = 1 AND pc.claimed_at IS NULL AND p.is_active = 1',[$user['id']]);
        $claims=DB::all('SELECT pc.*, p.code, p.network, p.volume FROM promo_code_claims pc JOIN promo_codes p ON p.id=pc.promo_id WHERE pc.user_id = ? AND pc.claimed_at IS NOT NULL ORDER BY pc.claimed_at DESC LIMIT 5',[$user['id']]);
        return view('dashboard/claim_promo',['pageTitle'=>'Claim Promo','active'=>'promo','user'=>$user,'wallet_balance'=>DB::val('SELECT balance FROM wallets WHERE user_id = ?',[$user['id']]) ?: 0,'phone'=>$user['phone'] ?: '','pending_rewards'=>$rewards,'claims'=>$claims],'layouts/dashboard');
    }
}
