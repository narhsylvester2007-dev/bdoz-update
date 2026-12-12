<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\{DB, Request, Response, Settings};
use App\Services\{Smm, YoyoMedia, CheckerDatamart};

final class ApiController
{
    public function index(Request $request): Response
    {
        return Response::json(['status'=>1,'message'=>'Best Data Offer Zone API v1 is active','version'=>'1.0.0']);
    }

    private function user(Request $request): array
    {
        return DB::one('SELECT * FROM users WHERE id = ?', [(int) $request->params['_api_user_id']]);
    }

    private function walletUser(array $user): int
    {
        if ($user['role'] === 'admin') {
            return (int) (DB::val("SELECT id FROM users WHERE role = 'admin' ORDER BY id LIMIT 1") ?: $user['id']);
        }
        return (int) $user['id'];
    }

    private function balances(int $id): array
    {
        $wallet = DB::one('SELECT balance, commission_balance FROM wallets WHERE user_id = ?', [$id]);
        return [(float) ($wallet['balance'] ?? 0), (float) ($wallet['commission_balance'] ?? 0)];
    }

    public function balance(Request $request): Response
    {
        $user = $this->user($request);
        $id = $this->walletUser($user);
        $phone = $request->param('msisdn');
        if ($phone !== null) {
            if (str_starts_with($phone, '+233')) $phone = '0' . substr($phone, 4);
            elseif (str_starts_with($phone, '233')) $phone = '0' . substr($phone, 3);
            $target = DB::one('SELECT id FROM users WHERE phone = ? LIMIT 1', [$phone]);
            if (!$target || ($user['role'] !== 'admin' && (int) $target['id'] !== (int) $user['id'])) {
                return Response::json(['status' => 0, 'message' => 'User not found'], 404);
            }
            $id = (int) $target['id'];
        }
        [$balance, $commission] = $this->balances($id);
        return Response::json(['status' => 1, 'top_up_balance' => $balance, 'commission_balance' => $commission, 'balance' => $balance]);
    }

    public function userInfo(Request $request): Response
    {
        $user = $this->user($request);
        [$balance, $commission] = $this->balances($this->walletUser($user));
        return Response::json([
            'status' => 1, 'username' => $user['username'], 'email' => $user['email'],
            'role' => $user['role'], 'balance' => $balance, 'commission_balance' => $commission,
        ]);
    }

    public function networks(Request $request): Response
    {
        $networks = [];
        foreach (['MTN' => 'MTN', 'AT' => 'AirtelTigo', 'TEL' => 'Telecel'] as $slug => $name) {
            $networks[] = ['name' => $name, 'slug' => $slug, 'provider' => Settings::get('provider_' . $slug, 'elsbee')];
        }
        return Response::json(['status' => 1, 'networks' => $networks]);
    }

    public function bundles(Request $request): Response
    {
        $admin = DB::val("SELECT id FROM users WHERE role = 'admin' ORDER BY id LIMIT 1");
        if ($admin === null) return Response::json(['status' => 0, 'message' => 'Service unavailable'], 503);
        $prices = DB::all("SELECT network, volume, price FROM bundle_prices WHERE owner_id = ? AND price_type = 'api' AND is_active = 1", [$admin]);
        $prices = \App\Services\SeasonalPrices::apply($prices, (int)$admin, 'api');
        $bundles = array_map(static fn(array $p): array => [
            'network' => $p['network'], 'volume' => $p['volume'], 'price' => (float) $p['price'],
        ], $prices);
        return Response::json(['status' => 1, 'bundles' => $bundles]);
    }

    public function transactions(Request $request): Response
    {
        $rows = DB::all('SELECT reference, network, volume, recipient, amount, status, created_at FROM transactions WHERE user_id = ? ORDER BY created_at DESC LIMIT 20', [(int) $request->params['_api_user_id']]);
        $transactions = array_map(static fn(array $row): array => [
            'reference' => $row['reference'], 'network' => $row['network'], 'volume' => $row['volume'],
            'recipient' => $row['recipient'], 'amount' => (float) $row['amount'], 'status' => $row['status'],
            'date' => str_replace(' ', 'T', $row['created_at']),
        ], $rows);
        return Response::json(['status' => 1, 'transactions' => $transactions]);
    }

    public function checkerPrices(Request $request): Response
    {
        $rows = DB::all('SELECT checker_type, price FROM checker_prices WHERE is_active = 1');
        return Response::json(['status' => 1, 'prices' => array_map(static fn(array $row): array => [
            'type' => $row['checker_type'], 'price' => (float) $row['price'],
        ], $rows)]);
    }

    public function smmServices(Request $request): Response
    {
        return Response::json(['status' => 1, 'services' => Smm::services()]);
    }

    public function checkerStatus(Request $request): Response
    {
        $ref = $request->str('ref');
        if ($ref === '') return Response::json(['status' => 0, 'message' => 'Missing ref'], 400);
        $tx = DB::one('SELECT * FROM checker_transactions WHERE reference = ? AND user_id = ?', [$ref, (int) $request->params['_api_user_id']]);
        if (!$tx) return Response::json(['status' => 0, 'message' => 'Transaction not found'], 404);
        return Response::json(['status' => 1, 'order_status' => $tx['status'], 'serial' => $tx['serial_number'], 'pin' => $tx['pin'], 'type' => $tx['checker_type'], 'phone' => $tx['phone_number']]);
    }

    public function checkerBuy(Request $request): Response
    {
        $type = strtoupper($request->str('type'));
        $phone = $request->str('phone');
        $userId = (int) $request->params['_api_user_id'];
        if ($type === '' || $phone === '') return Response::json(['status' => 0, 'message' => 'Missing required fields'], 400);
        $claim = DB::transaction(function () use ($type, $phone, $userId): array {
            $lock = DB::driver() === 'mysql' ? ' FOR UPDATE' : '';
            $price = DB::one('SELECT * FROM checker_prices WHERE checker_type = ? AND is_active = 1' . $lock, [$type]);
            if (!$price) return ['status' => 400, 'message' => 'Checker type not available'];
            $user = DB::one('SELECT * FROM users WHERE id = ?', [$userId]);
            $walletId = $this->walletUser($user);
            $wallet = DB::one('SELECT * FROM wallets WHERE user_id = ?' . $lock, [$walletId]);
            if (!$wallet || (float) $wallet['balance'] < (float) $price['price']) return ['status' => 402, 'message' => 'Insufficient balance'];
            if (!DB::exec('UPDATE wallets SET balance = balance - ?, updated_at = ? WHERE user_id = ? AND balance >= ?', [$price['price'], DB::now(), $walletId, $price['price']])) return ['status' => 402, 'message' => 'Insufficient balance'];
            $reference = 'API_CHK_' . strtoupper(bin2hex(random_bytes(8)));
            $id = DB::insert('checker_transactions', ['user_id'=>$userId,'reference'=>$reference,'checker_type'=>$type,'phone_number'=>$phone,'amount'=>$price['price'],'status'=>'pending','payment_method'=>'api','created_at'=>DB::now()]);
            return ['status'=>200,'id'=>$id,'reference'=>$reference,'amount'=>(float)$price['price'],'wallet_id'=>$walletId];
        });
        if ($claim['status'] !== 200) return Response::json(['status'=>0,'message'=>$claim['message']],$claim['status']);
        $provider = CheckerDatamart::purchase($type, $phone, $claim['reference']);
        if (($provider['status'] ?? '') === 'success') {
            $data = $provider['data'] ?? [];
            $serial = (string) (($data['serialNumber'] ?? '') ?: ($data['serial'] ?? ''));
            $pin = (string) (($data['pin'] ?? '') ?: ($data['Pin'] ?? ''));
            DB::update('checker_transactions',['status'=>'completed','serial_number'=>$serial,'pin'=>$pin,'datamart_ref'=>(string)($data['reference'] ?? $data['purchaseId'] ?? $claim['reference'])],'id=?',[$claim['id']]);
            return Response::json(['status'=>1,'message'=>'Purchase successful','serial'=>$serial,'pin'=>$pin,'reference'=>$claim['reference']]);
        }
        if (empty($provider['outcome_unknown'])) {
            DB::transaction(function () use ($claim): void {
                DB::exec("UPDATE checker_transactions SET status='failed' WHERE id=? AND status='pending'", [$claim['id']]);
                DB::exec('UPDATE wallets SET balance=balance+?,updated_at=? WHERE user_id=?', [$claim['amount'],DB::now(),$claim['wallet_id']]);
            });
        }
        return Response::json(['status'=>0,'message'=>$provider['message'] ?? 'Purchase failed'], empty($provider['outcome_unknown']) ? 400 : 202);
    }

    public function smmBuy(Request $request): Response
    {
        $serviceId = $request->str('service_id');
        $quantity = $request->int('quantity', 0);
        $link = $request->str('link');
        $userId = (int) $request->params['_api_user_id'];
        if ($serviceId === '' || $quantity < 1 || $link === '') return Response::json(['status'=>0,'message'=>'Missing required fields'],400);
        $service = null;
        foreach (Smm::services() as $candidate) if ((string)$candidate['service_id'] === $serviceId) { $service=$candidate; break; }
        if (!$service) return Response::json(['status'=>0,'message'=>'Service not available'],400);
        if ($quantity < $service['min_qty'] || $quantity > $service['max_qty']) return Response::json(['status'=>0,'message'=>"Quantity must be {$service['min_qty']}-{$service['max_qty']}"],400);
        $amount = round(((float)$service['price_ghs'] * $quantity / 1000) + 3.0, 2);
        $claim = DB::transaction(function () use ($serviceId,$quantity,$link,$amount,$userId,$service): array {
            $lock=DB::driver()==='mysql'?' FOR UPDATE':'';
            $user=DB::one('SELECT * FROM users WHERE id=?',[$userId]);
            $walletId=$this->walletUser($user);
            $wallet=DB::one('SELECT * FROM wallets WHERE user_id=?'.$lock,[$walletId]);
            if (!$wallet || (float)$wallet['balance']<$amount) return ['status'=>402,'message'=>'Insufficient balance'];
            if (!DB::exec('UPDATE wallets SET balance=balance-?,updated_at=? WHERE user_id=? AND balance>=?',[$amount,DB::now(),$walletId,$amount])) return ['status'=>402,'message'=>'Insufficient balance'];
            $reference='API_SMM_'.strtoupper(bin2hex(random_bytes(8)));
            $id=DB::insert('subscription_orders',['reference'=>$reference,'service_id'=>$serviceId,'service_name'=>$service['name'],'quantity'=>$quantity,'link'=>$link,'amount'=>$amount,'status'=>'pending','payment_method'=>'api','customer_email'=>$user['email'],'created_at'=>DB::now(),'updated_at'=>DB::now()]);
            return ['status'=>200,'id'=>$id,'reference'=>$reference,'amount'=>$amount,'wallet_id'=>$walletId];
        });
        if ($claim['status']!==200) return Response::json(['status'=>0,'message'=>$claim['message']],$claim['status']);
        $provider=YoyoMedia::placeOrder($serviceId,$quantity,$link);
        if (($provider['status']??'')==='success') {
            DB::update('subscription_orders',['status'=>'processing','yoyomedia_order'=>(string)$provider['order_id'],'updated_at'=>DB::now()],'id=?',[$claim['id']]);
            return Response::json(['status'=>1,'message'=>'Order placed','reference'=>$claim['reference'],'order_id'=>$provider['order_id']]);
        }
        DB::transaction(function() use($claim):void{DB::update('subscription_orders',['status'=>'failed','error_message'=>'Provider order failed','updated_at'=>DB::now()],'id=?',[$claim['id']]);DB::exec('UPDATE wallets SET balance=balance+?,updated_at=? WHERE user_id=?',[$claim['amount'],DB::now(),$claim['wallet_id']]);});
        return Response::json(['status'=>0,'message'=>$provider['message']??'Order failed'],400);
    }

    public function smmStatus(Request $request): Response
    {
        $ref=$request->str('ref');
        if ($ref==='') return Response::json(['status'=>0,'message'=>'Missing ref'],400);
        $order=DB::one('SELECT * FROM subscription_orders WHERE reference=?',[$ref]);
        if (!$order) return Response::json(['status'=>0,'message'=>'Order not found'],404);
        if ($order['status']=='processing' && !empty($order['yoyomedia_order'])) {
            $result=YoyoMedia::getOrderStatus((string)$order['yoyomedia_order']);
            if (($result['status']??'')==='success') DB::update('subscription_orders',['status'=>$result['data']['status'],'updated_at'=>DB::now()],'id=?',[$order['id']]);
            $order=DB::one('SELECT * FROM subscription_orders WHERE id=?',[$order['id']]);
        }
        return Response::json(['status'=>1,'order_status'=>$order['status'],'service'=>$order['service_name'],'quantity'=>(int)$order['quantity'],'link'=>$order['link']]);
    }

    public function withdrawalsCreate(Request $request): Response
    {
        $userId=(int)$request->params['_api_user_id']; $user=DB::one('SELECT * FROM users WHERE id=?',[$userId]);
        $amount=$request->input('amount'); $phone=$request->str('phoneNumber'); $network=strtoupper($request->str('network')); $name=$request->str('recipientName',$user['username']); $clientRef=$request->str('clientRef');
        if (!is_numeric($amount) || $phone==='' || $network==='') return Response::json(['status'=>0,'message'=>'Missing required fields: amount, phoneNumber, network'],400);
        $amount=round((float)$amount,2); $min=(float)Settings::get('withdrawal_min','20'); if($min<=0)$min=20;
        if($amount<$min) return Response::json(['status'=>0,'message'=>'Minimum withdrawal is GH₵'.number_format($min,2)],400);
        $limit=(float)Settings::get('withdrawal_limit','0'); if($limit>0 && $amount>$limit) return Response::json(['status'=>0,'message'=>'Maximum withdrawal is GH₵'.number_format($limit,2)],400);
        if(strlen($phone)<10) return Response::json(['status'=>0,'message'=>'Enter a valid mobile money number'],400);
        $fee=round($amount*0.025,2,PHP_ROUND_HALF_EVEN); $total=round($amount+$fee,2);
        $walletId=$this->walletUser($user); $column=$user['role']==='admin'?'balance':'commission_balance';
        $created=DB::transaction(function() use($userId,$amount,$phone,$network,$total,$walletId,$column):?array {
            $lock=DB::driver()==='mysql'?' FOR UPDATE':''; $wallet=DB::one('SELECT * FROM wallets WHERE user_id=?'.$lock,[$walletId]);
            $available=(float)($wallet[$column]??0); if(!$wallet || $available<$total) return null;
            DB::exec("UPDATE wallets SET $column=COALESCE($column,0)-?,updated_at=? WHERE user_id=? AND $column>=?",[$total,DB::now(),$walletId,$total]);
            $id=DB::insert('withdrawal_requests',['user_id'=>$userId,'amount'=>$amount,'momo_number'=>$phone,'momo_network'=>$network,'status'=>'pending','created_at'=>DB::now(),'updated_at'=>DB::now()]);
            return ['id'=>$id,'created'=>DB::now()];
        });
        if(!$created) return Response::json(['status'=>0,'message'=>"Insufficient {$column} balance. Required: GH₵".number_format($total,2).' (includes GH₵'.number_format($fee,2).' fee)'],400);
        $reference='WD_'.$created['id'];
        return Response::json(['status'=>'success','data'=>['reference'=>$reference,'clientRef'=>$clientRef,'status'=>'pending','amount'=>$amount,'fee'=>$fee,'feePercent'=>2.5,'totalCharged'=>$total,'recipient'=>['phone'=>$phone,'network'=>$network,'name'=>$name],'createdAt'=>$created['created']]],201);
    }

    public function withdrawalsList(Request $request): Response
    {
        $userId=(int)$request->params['_api_user_id']; $status=$request->str('status'); $from=$request->str('from'); $to=$request->str('to'); $page=max(1,$request->int('page',1)); $limit=max(1,min(100,$request->int('limit',20)));
        $where=['user_id=?']; $params=[$userId];
        if($status!==''){ $where[]='status=?';$params[]=$status; }
        if($from!==''){ $where[]='created_at>=?';$params[]=$from; }
        if($to!==''){ $where[]='created_at<=?';$params[]=$to; }
        $filter=' WHERE '.implode(' AND ', $where); $total=(int)DB::val('SELECT COUNT(*) FROM withdrawal_requests'.$filter,$params); $offset=($page-1)*$limit;
        $rows=DB::all('SELECT * FROM withdrawal_requests'.$filter.' ORDER BY created_at DESC LIMIT '.$limit.' OFFSET '.$offset,$params);
        $withdrawals=array_map(function(array $w):array{$fee=round((float)$w['amount']*0.025,2);return ['reference'=>'WD_'.$w['id'],'amount'=>(float)$w['amount'],'fee'=>$fee,'status'=>$w['status'],'network'=>$w['momo_network'],'phone'=>$w['momo_number'],'note'=>$w['note'],'createdAt'=>str_replace(' ','T',$w['created_at'])];},$rows);
        $approvedWhere=$filter." AND status='approved'";
        $approved=(float)(DB::val("SELECT COALESCE(SUM(amount),0) FROM withdrawal_requests $approvedWhere",$params)?:0);
        $completed=(int)DB::val("SELECT COUNT(*) FROM withdrawal_requests $approvedWhere",$params);
        return Response::json(['status'=>'success','data'=>['withdrawals'=>$withdrawals,'summary'=>['count'=>$total,'totalAmount'=>$approved,'completedCount'=>$completed,'completedAmount'=>$approved],'filters'=>['status'=>$status,'from'=>$from,'to'=>$to],'pagination'=>['page'=>$page,'limit'=>$limit,'total'=>$total,'pages'=>(int)ceil($total/$limit)]]]);
    }

    public function withdrawalStatus(Request $request): Response
    {
        $reference=(string)$request->param('reference',''); if(!preg_match('/^WD_(\d+)$/',$reference,$m)) return Response::json(['status'=>0,'message'=>'Invalid reference format'],400);
        $wr=DB::one('SELECT w.*,u.username FROM withdrawal_requests w JOIN users u ON u.id=w.user_id WHERE w.id=? AND w.user_id=?',[(int)$m[1],(int)$request->params['_api_user_id']]);
        if(!$wr) return Response::json(['status'=>0,'message'=>'Withdrawal not found'],404);
        $fee=round((float)$wr['amount']*0.025,2);
        return Response::json(['status'=>'success','data'=>['reference'=>'WD_'.$wr['id'],'status'=>$wr['status'],'amount'=>(float)$wr['amount'],'fee'=>$fee,'feePercent'=>2.5,'totalCharged'=>(float)$wr['amount']+$fee,'recipient'=>['phone'=>$wr['momo_number'],'network'=>$wr['momo_network'],'name'=>$wr['username']],'note'=>$wr['note'],'createdAt'=>str_replace(' ','T',$wr['created_at'])]]);
    }

    public function withdrawalLimits(Request $request): Response
    {
        $user=DB::one('SELECT * FROM users WHERE id=?',[(int)$request->params['_api_user_id']]); [$topup,$commission]=$this->balances($this->walletUser($user));
        $min=(float)Settings::get('withdrawal_min','20'); if($min<=0)$min=20; $max=(float)Settings::get('withdrawal_limit','0');
        return Response::json(['status'=>'success','data'=>['walletBalance'=>$topup,'commissionBalance'=>$commission,'feePercent'=>2.5,'singleTxnLimit'=>$max>0?$max:null,'dailyLimit'=>$max>0?$max:null,'minWithdrawal'=>$min,'maxWithdrawal'=>$max>0?$max:null]]);
    }
}
