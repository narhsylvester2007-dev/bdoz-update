<?php
declare(strict_types=1);
namespace App\Controllers;
use App\Core\{Auth,DB,Request,Response,Session};
use App\Services\{BundleCatalog,Commission,Provider};

final class OrderController
{
    private function walletUser(array $user): int
    {
        return $user['role']==='admin' ? (int)(DB::val("SELECT id FROM users WHERE role = 'admin' ORDER BY id LIMIT 1") ?: $user['id']) : (int)$user['id'];
    }
    private function walletBundles(array $user): array
    {
        $bundles=BundleCatalog::forUser($user);
        foreach ($bundles as $network=>&$items) {
            foreach ($items as $index=>&$item) {
                $cost=Commission::getCostForUser($user,$network,$item['volume']);
                if ($cost===null) unset($items[$index]);
                else $item['price']=$cost;
            }
            unset($item);
            $items=array_values($items);
        }
        unset($items);
        return $bundles;
    }
    public function index(Request $req): Response
    {
        $user=Auth::user(); $uid=$this->walletUser($user);
        $wallet=DB::one('SELECT * FROM wallets WHERE user_id = ?',[$uid]);
        $bundleUser=$user['role']==='admin' ? (DB::one('SELECT * FROM users WHERE id = ?',[$uid]) ?: $user) : $user;
        $bundles=$this->walletBundles($bundleUser);
        $transactions=DB::all('SELECT * FROM transactions WHERE user_id = ? ORDER BY created_at DESC LIMIT 10',[$uid]);
        $token='BDOZ_'.strtoupper(bin2hex(random_bytes(8))); Session::set('order_submit_reference',$token);
        return view('dashboard/index',['pageTitle'=>'Dashboard','active'=>'dashboard','user'=>$user,'wallet_balance'=>$wallet['balance'] ?? 0,'commission_balance'=>$wallet['commission_balance'] ?? 0,'total_orders_count'=>(int)DB::val('SELECT COUNT(*) FROM transactions WHERE user_id = ?',[$uid]),'total_earnings'=>DB::val('SELECT SUM(amount) FROM earnings WHERE user_id = ?',[$user['id']]) ?: 0,'bundles'=>$bundles,'transactions'=>$transactions,'order_token'=>$token,'delivery_card'=>(new TrackingController())->tracker($req)],'layouts/dashboard');
    }
    public function bulk(Request $req): Response
    {
        $user=Auth::user(); $uid=$this->walletUser($user); $bundleUser=$user['role']==='admin' ? (DB::one('SELECT * FROM users WHERE id = ?',[$uid]) ?: $user) : $user; $bundles=$this->walletBundles($bundleUser); $results=null; $done=false;
        if ($req->method==='POST') {
            $network=strtoupper($req->str('network')); $volume=$req->str('volume');
            $numbers=array_values(array_filter(array_map('trim',preg_split('/[\r\n,]+/',(string)$req->input('numbers',''))),static fn($n)=>$n!==''));
            if (!$network || !$volume || !$numbers) return redirect('/bulk-order','error','Please fill in all fields');
            $cost=Commission::getCostForUser($user,$network,$volume); if (!$cost) return redirect('/bulk-order','error','Bundle not available. Contact admin.');
            $token=$req->str('_bulk_token'); if (!$token || $token!==Session::get('bulk_order_token')) $token=bin2hex(random_bytes(16));
            $refs=[]; foreach ($numbers as $i=>$phone) $refs[]='BULK_'.strtoupper(substr(hash_hmac('sha256',(string)$i,$token),0,14));
            $remaining=0; foreach ($refs as $ref) if (!DB::val('SELECT 1 FROM transactions WHERE reference = ? AND user_id = ?',[$ref,$uid])) $remaining++;
            $balance=DB::val('SELECT balance FROM wallets WHERE user_id = ?',[$uid]);
            if ($balance===null) return redirect('/bulk-order','error','Wallet not found. Contact support before placing a bulk order.');
            $need=round($cost*$remaining,2); if ((float)$balance<$need) return redirect('/bulk-order','error',sprintf('Insufficient balance. Need GH?%.2f, have GH?%.2f',$need,$balance));
            $results=[];
            foreach ($numbers as $i=>$recipient) {
                $digits=preg_replace('/\D/','',$recipient); if (strlen($digits)===12 && str_starts_with($digits,'233')) $digits='0'.substr($digits,3);
                $prefix=strlen($digits)===10 && str_starts_with($digits,'0') ? substr($digits,0,3) : ''; $mismatch=false;
                foreach (['MTN'=>['054','055','059','024','025','053'],'AT'=>['027','057','026','056'],'TEL'=>['020','050','030']] as $net=>$prefixes) if (in_array($prefix,$prefixes,true) && $network!==$net) $mismatch=true;
                if ($mismatch) { $results[]=['recipient'=>$recipient,'status'=>'failed','msg'=>"Wrong network: $recipient is not a $network number"]; continue; }
                $ref=$refs[$i];
                $created=DB::transaction(function () use ($uid,$ref,$network,$volume,$recipient,$cost) {
                    if (DB::val('SELECT 1 FROM transactions WHERE reference = ? AND user_id = ?',[$ref,$uid])) return false;
                    if (!DB::exec('UPDATE wallets SET balance = balance - ?, updated_at = ? WHERE user_id = ? AND balance >= ?',[$cost,DB::now(),$uid,$cost])) return false;
                    DB::insert('transactions',['user_id'=>$uid,'reference'=>$ref,'network'=>$network,'volume'=>$volume,'recipient'=>$recipient,'amount'=>$cost,'cost'=>$cost,'profit'=>0,'status'=>'pending','payment_method'=>'wallet','price_type'=>'direct','created_at'=>DB::now(),'updated_at'=>DB::now()]); return true;
                });
                if (!$created) { $existing=DB::one('SELECT status FROM transactions WHERE reference = ? AND user_id = ?',[$ref,$uid]); $results[]=['recipient'=>$recipient,'status'=>$existing['status'] ?? 'failed','ref'=>$ref,'msg'=>$existing ? '' : 'Insufficient balance']; continue; }
                $result=Provider::placeOrder($network,$volume,$recipient,$ref);
                if (($result['status'] ?? 0)===1) { DB::update('transactions',['datawax_order'=>(string)($result['order_id'] ?? ''),'provider'=>$result['provider'] ?? 'elsbee','updated_at'=>DB::now()],'reference = ?',[$ref]); $results[]=['recipient'=>$recipient,'status'=>'pending','ref'=>$ref]; }
                elseif (($result['outcome_unknown'] ?? true)===false) {
                    DB::transaction(function () use ($ref,$uid,$cost) { if (DB::exec("UPDATE transactions SET status='failed',wallet_refunded=1,updated_at=? WHERE reference=? AND status='pending' AND wallet_refunded=0",[DB::now(),$ref])) DB::exec('UPDATE wallets SET balance=balance+?,updated_at=? WHERE user_id=?',[$cost,DB::now(),$uid]); });
                    $results[]=['recipient'=>$recipient,'status'=>'failed','msg'=>$result['message'] ?? ''];
                } else { DB::update('transactions',['datawax_order'=>$ref,'provider'=>$result['provider'] ?? 'elsbee'],'reference = ?',[$ref]); $results[]=['recipient'=>$recipient,'status'=>'pending','ref'=>$ref,'msg'=>'Provider response uncertain; checking status']; }
            }
            $success=count(array_filter($results,static fn($result)=>$result['status']==='pending')); Session::flash($success ? 'completed' : 'error',"Bulk order done: $success/".count($numbers).' successful'); $done=true;
        } else { Session::set('bulk_order_token',bin2hex(random_bytes(16))); }
        return view('dashboard/bulk_order',['pageTitle'=>'Bulk Order','active'=>'bulk-order','user'=>$user,'wallet_balance'=>DB::val('SELECT balance FROM wallets WHERE user_id = ?',[$uid]) ?: 0,'bundles'=>$bundles,'results'=>$results,'done'=>$done,'bulk_token'=>Session::get('bulk_order_token')],'layouts/dashboard');
    }

    public function buy(Request $req): Response
    {
        $user=Auth::user(); $uid=$this->walletUser($user);
        $network=strtoupper($req->str('network')); $volume=$req->str('volume'); $recipient=$req->str('recipient');
        if (BundleCatalog::disabled($network)) return redirect('/','error',"$network is currently out of stock. Please try again later.");
        $digits=preg_replace('/\D/', '', $recipient);
        if (strlen($digits)===12 && str_starts_with($digits,'233')) $digits='0'.substr($digits,3);
        $prefix=(strlen($digits)===10 && str_starts_with($digits,'0')) ? substr($digits,0,3) : '';  $names=['MTN'=>'MTN','AT'=>'AirtelTigo','TEL'=>'Telecel'];
        foreach (['MTN'=>['054','055','059','024','025','053'],'AT'=>['027','057','026','056'],'TEL'=>['020','050','030']] as $net=>$prefixes) {
            if (in_array($prefix,$prefixes,true) && $network!==$net) return redirect('/','error',"Number $recipient appears to be a {$names[$net]} number but you selected ".($names[$network] ?? $network).'. Please check the number or change the network.');
        }
        $cost=Commission::getCostForUser($user,$network,$volume);
        if (!$cost) return redirect('/','error','Bundle not available. Contact admin.');
        $reference=$req->str('_order_token');
        if (!$reference || $reference!==Session::get('order_submit_reference')) $reference='BDOZ_'.strtoupper(bin2hex(random_bytes(8)));
        $skip=!preg_match('/^0[0-9]{9}$/',$recipient);
        try {
            $state=DB::transaction(function () use ($uid,$reference,$network,$volume,$recipient,$cost,$skip) {
                $existing=DB::one('SELECT * FROM transactions WHERE reference = ? AND user_id = ?',[$reference,$uid]);
                if ($existing) return 'duplicate';
                $changed=DB::exec('UPDATE wallets SET balance = balance - ?, updated_at = ? WHERE user_id = ? AND balance >= ?',[$cost,DB::now(),$uid,$cost]);
                if (!$changed) return 'insufficient';
                DB::insert('transactions',['user_id'=>$uid,'reference'=>$reference,'network'=>$network,'volume'=>$volume,'recipient'=>$recipient,'amount'=>$cost,'cost'=>$cost,'profit'=>0,'status'=>$skip ? 'failed' : 'pending','payment_method'=>'wallet','price_type'=>'direct','created_at'=>DB::now(),'updated_at'=>DB::now()]);
                return 'created';
            });
        } catch (\PDOException $e) {
            if (DB::val('SELECT 1 FROM transactions WHERE reference = ? AND user_id = ?',[$reference,$uid])) return redirect('/');
            throw $e;
        }
        if ($state==='duplicate') return redirect('/');
        if ($state==='insufficient') return redirect('/','error','Insufficient top-up balance. Please top up your wallet to buy data.');
        if ($skip) return redirect('/','warning',"⚠️ $network $volume order recorded for $recipient (invalid format) — contact support if data needed.");
        $result=Provider::placeOrder($network,$volume,$recipient,$reference);
        if (($result['status'] ?? 0)===1) {
            DB::transaction(function () use ($reference,$result,$user,$network,$volume,$recipient) {
                DB::update('transactions',['datawax_order'=>(string)($result['order_id'] ?? ''),'provider'=>$result['provider'] ?? 'elsbee','updated_at'=>DB::now()],'reference = ?',[$reference]);
                $lock=DB::driver()==='mysql' ? ' FOR UPDATE' : '';
                $fresh=DB::one('SELECT * FROM users WHERE id = ?'.$lock,[$user['id']]);
                Commission::maybePayReferralBonus($fresh);
                DB::insert('notifications',['user_id'=>$user['id'],'message'=>"📦 {$network} {$volume} order placed for {$recipient} — pending",'type'=>'info','link'=>'/transactions','created_at'=>DB::now()]);
            });
            return redirect('/','completed',"✅ $volume order placed for $recipient! Pending delivery...");
        }
        if (($result['outcome_unknown'] ?? true)===false) {
            DB::transaction(function () use ($reference,$uid,$cost) {
                $changed=DB::exec("UPDATE transactions SET status = 'failed', wallet_refunded = 1, updated_at = ? WHERE reference = ? AND status = 'pending' AND wallet_refunded = 0",[DB::now(),$reference]);
                if ($changed) DB::exec('UPDATE wallets SET balance = balance + ?, updated_at = ? WHERE user_id = ?',[$cost,DB::now(),$uid]);
            });
        }
        return redirect('/','error','Order failed: '.($result['message'] ?? 'Unknown error'));
    }
}
