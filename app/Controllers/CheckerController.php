<?php
declare(strict_types=1);
namespace App\Controllers;
use App\Core\{App,Auth,DB,Request,Response};
use App\Services\CheckerDatamart;

final class CheckerController
{
    private function walletId(): int
    {
        return Auth::isAdmin() ? (int)(DB::val("SELECT id FROM users WHERE role='admin' ORDER BY id LIMIT 1") ?: Auth::id()) : Auth::id();
    }
    public function index(Request $r): Response
    {
        return view('dashboard/checker',['pageTitle'=>'Result Checker','active'=>'checker.index','prices'=>DB::all('SELECT * FROM checker_prices WHERE is_active=1'),'recent'=>DB::all('SELECT * FROM checker_transactions WHERE user_id=? ORDER BY created_at DESC LIMIT 10',[Auth::id()]),'wallet_balance'=>DB::val('SELECT balance FROM wallets WHERE user_id=?',[$this->walletId()]) ?: 0],'layouts/dashboard');
    }
    public function buy(Request $r): Response
    {
        $type=strtoupper($r->str('checker_type')); $phone=$r->str('phone'); $uid=Auth::id(); $walletId=$this->walletId();
        $result=DB::transaction(function() use ($type,$phone,$uid,$walletId) {
            $lock=DB::driver()==='mysql'?' FOR UPDATE':'';
            $price=DB::one('SELECT * FROM checker_prices WHERE checker_type=? AND is_active=1'.$lock,[$type]);
            if (!$price || !is_numeric($price['price']) || (float)$price['price']<=0) return ['error'=>'Checker type not available'];
            $wallet=DB::one('SELECT * FROM wallets WHERE user_id=?'.$lock,[$walletId]);
            if (!$wallet || (float)$wallet['balance']<(float)$price['price']) return ['error'=>'Insufficient wallet balance. Please top up.'];
            if (DB::val('SELECT id FROM checker_transactions WHERE user_id=? AND checker_type=? AND phone_number=? AND created_at>=? LIMIT 1',[$uid,$type,$phone,gmdate('Y-m-d H:i:s',time()-15)])) return ['error'=>'Duplicate request detected. Please wait before trying again.'];
            if (!DB::exec('UPDATE wallets SET balance=balance-?, updated_at=? WHERE user_id=? AND balance>=?',[$price['price'],DB::now(),$walletId,$price['price']])) return ['error'=>'Insufficient wallet balance. Please top up.'];
            $ref='CHK_'.strtoupper(bin2hex(random_bytes(8)));
            $id=DB::insert('checker_transactions',['user_id'=>$uid,'reference'=>$ref,'checker_type'=>$type,'phone_number'=>$phone,'amount'=>$price['price'],'status'=>'pending','payment_method'=>'wallet','created_at'=>DB::now()]);
            return ['id'=>$id,'ref'=>$ref,'amount'=>$price['price']];
        });
        if (isset($result['error'])) return redirect('/checker','error',$result['error']);
        $provider=CheckerDatamart::purchase($type,$phone,$result['ref']);
        if (($provider['status'] ?? '')==='success') {
            $data=$provider['data'] ?? []; if (!is_array($data)) $data=[];
            $serial=(string)(($data['serialNumber'] ?? '') ?: ($data['serial'] ?? '')); $pin=(string)(($data['pin'] ?? '') ?: ($data['Pin'] ?? ''));
            DB::update('checker_transactions',['status'=>'completed','serial_number'=>$serial,'pin'=>$pin,'datamart_ref'=>$data['reference'] ?? $data['purchaseId'] ?? $result['ref']],'id=? AND status=?',[$result['id'],'pending']);
            return redirect('/checker','completed',"✅ $type checker purchased! Serial: $serial | PIN: $pin");
        }
        if (!empty($provider['outcome_unknown'])) return redirect('/checker','error','Purchase outcome is pending. Please contact support before retrying.');
        DB::transaction(function() use ($result,$walletId) {
            if (DB::exec("UPDATE checker_transactions SET status='failed' WHERE id=? AND status='pending'",[$result['id']])) DB::exec('UPDATE wallets SET balance=balance+?, updated_at=? WHERE user_id=?',[$result['amount'],DB::now(),$walletId]);
        });
        return redirect('/checker','error','Purchase failed: '.($provider['message'] ?? 'Unknown error'));
    }
    public function status(Request $r): Response
    {
        $tx=DB::one('SELECT * FROM checker_transactions WHERE reference=? AND user_id=?',[$r->param('reference'),Auth::id()]);
        if (!$tx) return App::notFound($r);
        return Response::json(['transaction'=>['reference'=>$tx['reference'],'checker_type'=>$tx['checker_type'],'status'=>$tx['status'],'serial_number'=>$tx['serial_number'],'pin'=>$tx['pin'],'datamart'=>CheckerDatamart::status($tx['datamart_ref'] ?: $tx['reference'])]]);
    }
    public function history(Request $r): Response
    {
        if (!Auth::isAdmin()) return redirect('/dashboard');
        $q=$r->str('q');$status=$r->str('status');$type=$r->str('type');$page=max(1,$r->int('page',1));$where=[];$args=[];
        if ($q!=='') { $where[]='(t.reference LIKE ? OR t.phone_number LIKE ? OR u.username LIKE ?)'; array_push($args,'%'.$q.'%','%'.$q.'%','%'.$q.'%'); }
        if ($status!=='') { $where[]='t.status=?';$args[]=$status; } if ($type!=='') { $where[]='t.checker_type=?';$args[]=$type; }
        $filter=$where?' WHERE '.implode(' AND ',$where):''; $from=' FROM checker_transactions t JOIN users u ON u.id=t.user_id'.$filter;
        $total=(int)DB::val('SELECT COUNT(*)'.$from,$args); $offset=($page-1)*25;
        return view('dashboard/admin_checker_history',['pageTitle'=>'Checker History','active'=>'checker.admin_checker_history','purchases'=>DB::all('SELECT t.*,u.username'.$from.' ORDER BY t.created_at DESC LIMIT 25 OFFSET '.$offset,$args),'total'=>$total,'total_revenue'=>DB::val("SELECT SUM(amount) FROM checker_transactions WHERE status='completed'") ?: 0,'search'=>$q,'status_filter'=>$status,'type_filter'=>$type,'page'=>$page],'layouts/dashboard');
    }
    public function prices(Request $r): Response
    {
        if (!Auth::isAdmin()) return redirect('/dashboard');
        return view('dashboard/admin_checker_prices',['pageTitle'=>'Result Checker Prices','active'=>'checker.admin_checker_prices','prices'=>DB::all('SELECT * FROM checker_prices')],'layouts/dashboard');
    }
    public function setStatus(Request $r): Response
    {
        if (!Auth::isAdmin()) return Response::json(['error'=>'Unauthorized'],403);
        $status=$r->str('status'); if (!in_array($status,['completed','pending','failed'],true)) return Response::json(['error'=>'Invalid status'],400);
        $id=$r->int('tx_id'); if (!DB::one('SELECT id FROM checker_transactions WHERE id=?',[$id])) return Response::json(['error'=>'Not found'],404);
        DB::update('checker_transactions',['status'=>$status],'id=?',[$id]); return Response::json(['success'=>true]);
    }
    public function fetchPin(Request $r): Response
    {
        if (!Auth::isAdmin()) return Response::json(['error'=>'Unauthorized'],403);
        $tx=DB::one('SELECT * FROM checker_transactions WHERE id=?',[$r->int('tx_id')]); if (!$tx) return Response::json(['error'=>'Not found'],404);
        $result=CheckerDatamart::status($tx['datamart_ref'] ?: $tx['reference']); if (($result['status'] ?? '')!=='success') return Response::json(['error'=>$result['message'] ?? 'DataMart error'],400);
        $data=$result['data'] ?? []; $serial=$data['serialNumber'] ?? $data['serial'] ?? ''; $pin=$data['pin'] ?? $data['Pin'] ?? '';
        if (!$serial && !$pin) return Response::json(['error'=>'No serial/PIN in DataMart response'],400);
        DB::update('checker_transactions',['serial_number'=>$serial,'pin'=>$pin,'status'=>'completed'],'id=?',[$tx['id']]); return Response::json(['success'=>true,'serial'=>$serial,'pin'=>$pin]);
    }
    public function stock(Request $r): Response
    {
        if (!Auth::isAdmin()) return Response::json(['error'=>'Unauthorized'],403);
        $id=$r->int('price_id'); if (!DB::one('SELECT id FROM checker_prices WHERE id=?',[$id])) return Response::json(['error'=>'Not found'],404);
        DB::update('checker_prices',['is_active'=>!array_key_exists('is_active', $r->post) || !empty($r->post['is_active']) ? 1 : 0,'updated_at'=>DB::now()],'id=?',[$id]);return Response::json(['success'=>true]);
    }
    public function savePrice(Request $r): Response
    {
        if (!Auth::isAdmin()) return Response::json(['error'=>'Unauthorized'],403);
        $type=strtoupper($r->str('checker_type'));$price=$r->str('price','0');
        if (!is_numeric($price) || (float)$price<=0) return redirect('/admin/checker-prices','error','Invalid price');
        $existing=DB::one('SELECT id FROM checker_prices WHERE checker_type=?',[$type]);
        if ($existing) DB::update('checker_prices',['price'=>$price,'is_active'=>1,'updated_at'=>DB::now()],'id=?',[$existing['id']]);
        else DB::insert('checker_prices',['checker_type'=>$type,'price'=>$price,'is_active'=>1,'updated_at'=>DB::now()]);
        return redirect('/admin/checker-prices','completed',"$type price set to GH₵$price");
    }
}
