<?php
declare(strict_types=1);
namespace App\Controllers;

use App\Core\{Auth, DB, Request, Response};
use App\Services\Commission;

final class AdminOrdersController
{
    private function unauthorized(): Response { return Response::json(['error'=>'Unauthorized'],403); }
    private function audit(Request $req, string $action, ?string $target, ?string $detail): void
    {
        DB::insert('audit_logs',['admin_id'=>Auth::id(),'action'=>$action,'target'=>$target,'detail'=>$detail,'ip_address'=>substr($req->ip(),0,45),'created_at'=>DB::now()]);
    }
    private function duration(?string $from, ?string $to = null): string
    {
        if (!$from) return '?'; $seconds=($to?strtotime($to.' UTC'):time())-strtotime($from.' UTC');
        if ($seconds<=0) return '?'; $h=intdiv($seconds,3600);$m=intdiv($seconds%3600,60);$sec=$seconds%60;
        return $h?"{$h}h {$m}m":($m?"{$m}m {$sec}s":"{$sec}s");
    }
    private function deliveryCard(): ?array
    {
        $tx=DB::one("SELECT * FROM transactions WHERE network='MTN' AND status='processing' ORDER BY created_at ASC LIMIT 1") ?: DB::one("SELECT * FROM transactions WHERE network='MTN' AND status='completed' ORDER BY created_at DESC LIMIT 1");
        if (!$tx) return null;
        $last=DB::one("SELECT * FROM transactions WHERE status='completed' AND network<>'TOPUP' ORDER BY created_at DESC LIMIT 1");
        return ['status'=>$tx['status'],'label'=>in_array($tx['status'],['pending','processing'],true)?'In Progress':($tx['status']==='completed'?'Completed':$tx['status']),'checking_ref'=>$tx['reference'],'last_delivered_ref'=>$last['reference']??'?','current_wait'=>$last?'last batch delivered in '.$this->duration($last['created_at'],$last['updated_at']):'','last_checked'=>gmdate('h:i:s A')];
    }
    public function index(Request $req): Response
    {
        $user=Auth::user(); if(!in_array($user['role'],['admin','agent','subagent'],true))return redirect('/');
        \App\Core\Session::set('visited_orders',gmdate('c'));
        if($user['role']==='admin') foreach(['pmu_admin_token','storefront_commerce_admin_token'] as $token) if (!\App\Core\Session::get($token)) \App\Core\Session::set($token,bin2hex(random_bytes(32)));
        $type=$req->str('type','bundle');$status=$req->str('status');$network=strtoupper($req->str('network'));$source=$req->str('source');$volume=$req->str('volume');$search=$req->str('q');$dateFrom=$req->str('from');$dateTo=$req->str('to');
        $page=max(1,$req->int('page',1)); $totals=['revenue'=>0,'cost'=>0];$withdrawals=[];$rows=[];$total=0;$pages=0;$pagination=null;
        $userMap=[];foreach(DB::all('SELECT id,username FROM users') as $u)$userMap[$u['id']]=$u['username'];
        if($type==='withdrawal') {
            $w=[];$p=[];if($user['role']!=='admin'){$w[]='user_id=?';$p[]=$user['id'];}if($status!==''){$w[]='status=?';$p[]=$status;}if($search!==''){$w[]='momo_number LIKE ?';$p[]='%'.$search.'%';}
            $withdrawals=DB::all('SELECT * FROM withdrawal_requests'.($w?' WHERE '.implode(' AND ',$w):'').' ORDER BY created_at DESC',$p);
            foreach($withdrawals as $wr)if($wr['status']==='approved')$totals['revenue']+=(float)$wr['amount'];
        } else {
            [$range,$rangeParams]=$this->dateBounds($req);
            $where=['t.network '.($type==='topup'?'=':'<>')." 'TOPUP'"];$params=[];
            if($user['role']!=='admin'){$where[]='t.user_id=?';$params[]=$user['id'];}
            if($network!==''&&$type==='bundle'){$where[]='t.network=?';$params[]=$network;}
            if($volume!==''&&$type==='bundle'){$where[]='t.volume=?';$params[]=$volume;}
            if($source==='storefront')$where[]='1=0';elseif(in_array($source,['link','wallet','api'],true)){$where[]='t.payment_method=?';$params[]=$source==='link'?'paystack':$source;}
            if($search!==''){$where[]='(LOWER(t.reference) LIKE ? OR LOWER(t.recipient) LIKE ?)';$params[]='%'.strtolower($search).'%';$params[]='%'.strtolower($search).'%';}
            $txwhere=implode(' AND ',$where).$range;$txparams=array_merge($params,$rangeParams);
            $tt=DB::one("SELECT COALESCE(SUM(t.amount),0) AS revenue,COALESCE(SUM(t.cost),0) AS cost FROM transactions t WHERE $txwhere AND t.status='completed'",$txparams);$totals=['revenue'=>(float)$tt['revenue'],'cost'=>(float)$tt['cost']];
            $query="SELECT 'transaction' AS kind,t.id,t.created_at FROM transactions t WHERE $txwhere";$queryParams=$txparams;
            if($status!==''){$query.=' AND t.status=?';$queryParams[]=$status;}
            if($type==='bundle' && $user['role']==='admin' && in_array($source,['','api','storefront'],true)){
                $sw=['1=1'];$sp=[];if($network!==''){$sw[]='t.network=?';$sp[]=$network;}if($volume!==''){$sw[]='t.volume=?';$sp[]=$volume;}
                if($search!==''){$sw[]='(LOWER(t.reference) LIKE ? OR LOWER(t.recipient) LIKE ? OR LOWER(s.name) LIKE ? OR LOWER(u.username) LIKE ?)';for($i=0;$i<4;$i++)$sp[]='%'.strtolower($search).'%';}
                $swhere=implode(' AND ',$sw).$range;$sparams=array_merge($sp,$rangeParams);
                $st=DB::one("SELECT COALESCE(SUM(t.amount),0) AS revenue,COALESCE(SUM(t.cost),0) AS cost FROM storefront_orders t JOIN storefronts s ON s.id=t.storefront_id JOIN users u ON u.id=s.owner_id WHERE $swhere AND t.status='completed'",$sparams);
                $totals['revenue']+=(float)$st['revenue'];$totals['cost']+=(float)$st['cost'];
                $query.=" UNION ALL SELECT 'storefront' AS kind,t.id,t.created_at FROM storefront_orders t JOIN storefronts s ON s.id=t.storefront_id JOIN users u ON u.id=s.owner_id WHERE $swhere";
                $queryParams=array_merge($queryParams,$sparams);if($status!==''){$query.=' AND t.status=?';$queryParams[]=$status;}
            }
            $total=(int)DB::val('SELECT COUNT(*) FROM ('.$query.') combined',$queryParams);$pages=(int)ceil($total/50);$offset=($page-1)*50;
            $keys=DB::all('SELECT * FROM ('.$query.') combined ORDER BY created_at DESC,kind,id DESC LIMIT 50 OFFSET '.(int)$offset,$queryParams);
            foreach($keys as $key){
                if($key['kind']==='transaction'){$tx=DB::one('SELECT t.*,p.id AS pmu_id,p.member_id AS pmu_member FROM transactions t LEFT JOIN pmu_purchases p ON p.transaction_id=t.id WHERE t.id=?',[$key['id']]);}
                else{$tx=DB::one('SELECT t.*,s.name AS shop_name,u.username AS owner_name FROM storefront_orders t JOIN storefronts s ON s.id=t.storefront_id JOIN users u ON u.id=s.owner_id WHERE t.id=?',[$key['id']]);}
                if($tx){$tx['elapsed']=$this->duration($tx['created_at']);$tx['fulfillment']=$tx['status']==='completed'?$this->duration($tx['created_at'],$tx['updated_at']):'?';$rows[]=['kind'=>$key['kind'],'tx'=>$tx];}
            }
            $pagination=['total'=>$total,'page'=>$page,'pages'=>$pages,'has_prev'=>$page>1,'has_next'=>$page<$pages,'prev_num'=>$page-1,'next_num'=>$page+1];
        }
        $volumes=[]; if($type==='bundle'){foreach(DB::all("SELECT DISTINCT volume FROM transactions WHERE network<>'TOPUP' ORDER BY volume") as $v)if($v['volume'])$volumes[]=$v['volume'];if($user['role']==='admin')foreach(DB::all('SELECT DISTINCT volume FROM storefront_orders') as $v)if($v['volume'])$volumes[]=$v['volume'];$volumes=array_values(array_unique($volumes));sort($volumes);}
        return view('admin/orders',['pageTitle'=>'All Orders','active'=>'admin_orders','current'=>$user,'type_filter'=>$type,'status_filter'=>$status,'network_filter'=>$network,'source_filter'=>$source,'volume_filter'=>$volume,'search'=>$search,'date_from'=>$dateFrom,'date_to'=>$dateTo,'order_rows'=>$rows,'orders'=>array_column($rows,'tx'),'withdrawals'=>$withdrawals,'user_map'=>$userMap,'total_revenue'=>$totals['revenue'],'total_cost'=>$totals['cost'],'pagination'=>$pagination,'networks'=>['MTN','AT','TEL'],'bundle_volumes'=>$volumes,'delivery_card'=>$this->deliveryCard()], 'layouts/dashboard');
    }
    public function chart(Request $req): Response
    {
        if (!Auth::isAdmin()) return $this->unauthorized();
        $days=min($req->int('days',30),90);
        $since=gmdate('Y-m-d H:i:s',time()-$days*86400);
        $rows=DB::all("SELECT DATE(created_at) AS day, SUM(amount) AS rev, SUM(cost) AS cost FROM transactions WHERE status='completed' AND network<>'TOPUP' AND created_at>=? GROUP BY DATE(created_at) ORDER BY day",[$since]);
        $map=[]; foreach ($rows as $row) $map[$row['day']]=$row;
        $labels=[]; $revenues=[]; $costs=[];
        for($i=0;$i<$days;$i++) { $day=gmdate('Y-m-d',time()-($days-1-$i)*86400); $labels[]=$day; $revenues[]=(float)($map[$day]['rev']??0); $costs[]=(float)($map[$day]['cost']??0); }
        return Response::json(['labels'=>$labels,'revenues'=>$revenues,'costs'=>$costs]);
    }
    private function dateBounds(Request $req): array
    {
        $sql=''; $params=[];
        foreach (['from','to'] as $name) {
            $date=$req->str($name); if ($date==='') continue;
            $d=\DateTimeImmutable::createFromFormat('!Y-m-d',$date,new \DateTimeZone('UTC'));
            if (!$d || $d->format('Y-m-d')!==$date) continue;
            $sql .= $name==='from'?' AND t.created_at>=?':' AND t.created_at<=?';
            $params[]=($name==='to'?$d->modify('+1 day'):$d)->format('Y-m-d H:i:s');
        }
        return [$sql,$params];
    }
    public function export(Request $req): Response
    {
        if (!Auth::isAdmin()) return redirect('/');
        [$range,$params]=$this->dateBounds($req);
        $rows=DB::all("SELECT t.*,u.username FROM transactions t LEFT JOIN users u ON u.id=t.user_id WHERE t.network<>'TOPUP' $range ORDER BY t.created_at DESC",$params);
        $stream=fopen('php://memory','w+');
        fputcsv($stream,['Reference','User','Network','Volume','Recipient','Amount','Cost','Profit','Status','Method','Date'],',','"','');
        foreach($rows as $row) fputcsv($stream,[$row['reference'],$row['username']??'',$row['network'],$row['volume'],$row['recipient'],(float)$row['amount'],(float)($row['cost']??0),(float)($row['profit']??0),$row['status'],$row['payment_method'],$row['created_at']],',','"','');
        rewind($stream); $body=stream_get_contents($stream); fclose($stream);
        return new Response($body===false?'':$body,200,['Content-Type'=>'text/csv; charset=utf-8','Content-Disposition'=>'attachment; filename=all_orders_'.gmdate('Ymd').'.csv']);
    }
    public function retry(Request $req): Response
    {
        $actor=Auth::user(); if (!$actor || !in_array($actor['role'],['admin','agent'],true)) return $this->unauthorized();
        $data=$req->post; $id=(int)($data['tx_id']??0);
        if (!$id) return Response::json(['error'=>'tx_id is required'],400);
        $reserved=DB::transaction(function () use ($req,$actor,$id,$data): array|Response {
            $lock=DB::driver()==='mysql'?' FOR UPDATE':''; $tx=DB::one('SELECT * FROM transactions WHERE id=?'.$lock,[$id]);
            if (!$tx) return Response::json(['error'=>'Order not found'],404);
            if ($tx['price_type']==='pmu') return Response::json(['error'=>'PMU orders require manual provider reconciliation before retrying'],409);
            $api=$tx['payment_method']==='api'; $charge=null;
            if ($api) {
                if ($actor['role']==='agent' && (int)$tx['user_id']!==(int)$actor['id'] && !DB::val('SELECT 1 FROM users WHERE id=? AND parent_id=?',[$tx['user_id'],$actor['id']])) return Response::json(['error'=>'You can only retry your own or your shop agents? API orders'],403);
                if ($tx['network']==='TOPUP') return Response::json(['error'=>'Only data bundle API orders can be retried'],400);
                if (!in_array($tx['status'],['failed','refunded'],true)) return Response::json(['error'=>'Only failed or refunded API orders can be retried'],400);
                if ($actor['role']==='admin' && ($tx['wallet_refunded'] || $tx['status']==='refunded')) return Response::json(['error'=>'Admin retries require the original payment to be retained; refunded orders cannot be retried.'],409);
                if ($actor['role']==='admin' && ($data['provider_confirmed']??false)!==true) return Response::json(['error'=>'Confirm the provider reported the previous delivery failed before retrying.'],400);
                if ($tx['wallet_refunded']) {
                    $adminId=DB::val("SELECT id FROM users WHERE role='admin' ORDER BY id LIMIT 1");
                    $price=$adminId?Commission::getPrice((int)$adminId,$tx['network'],$tx['volume'],'api'):null;
                    if (!$price) return Response::json(['error'=>'Current API price is unavailable for this bundle'],400);
                    $wallet=DB::one('SELECT * FROM wallets WHERE user_id=?'.$lock,[$tx['user_id']]);
                    if (!$wallet) return Response::json(['error'=>'Order wallet not found'],400);
                    if ((float)$wallet['balance']<$price) return Response::json(['error'=>'Insufficient wallet balance for retry at the current API price'],402);
                    $charge=$price;
                    DB::exec('UPDATE wallets SET balance=balance-?,updated_at=? WHERE id=?',[$charge,DB::now(),$wallet['id']]);
                }
            } else {
                if ($actor['role']!=='admin') return $this->unauthorized();
                if ($tx['status']!=='failed') return Response::json(['error'=>'Only failed orders can be retried'],400);
            }
            $reference=($api?'API_RETRY_':'BDOZ_').strtoupper(bin2hex(random_bytes(8)));
            $updates=['reference'=>$reference,'original_reference'=>$tx['original_reference']?:$tx['reference'],'status'=>'pending','retry_count'=>(int)$tx['retry_count']+1,'datawax_order'=>null,'provider'=>null,'updated_at'=>DB::now()];
            if ($charge!==null) { $updates['amount']=$charge; $updates['wallet_refunded']=0; }
            DB::update('transactions',$updates,'id=?',[$id]); return ['tx'=>$tx,'reference'=>$reference,'charge'=>$charge,'api'=>$api];
        });
        if ($reserved instanceof Response) return $reserved;
        $tx=$reserved['tx']; $reference=$reserved['reference'];
        try { $result=\App\Services\Provider::placeOrder($tx['network'],$tx['volume'],$tx['recipient'],$reference); }
        catch (\Throwable $e) { error_log('Order retry outcome unknown: '.$e->getMessage()); return Response::json(['error'=>'Provider response was unavailable. The order remains pending; refresh its status before retrying again.','status'=>'pending','reference'=>$reference],502); }
        return DB::transaction(function () use ($req,$reserved,$tx,$reference,$result,$id): Response {
            $lock=DB::driver()==='mysql'?' FOR UPDATE':''; $current=DB::one('SELECT * FROM transactions WHERE id=?'.$lock,[$id]);
            if (!$current || $current['reference']!==$reference || $current['status']!=='pending' || $current['datawax_order']) return Response::json(['error'=>'The order changed while retrying. Review its current status.'],409);
            if (($result['status']??0)==1 && (!$reserved['api'] || !empty($result['order_id']))) {
                DB::update('transactions',['datawax_order'=>(string)($result['order_id']??''),'provider'=>$result['provider']??'elsbee','updated_at'=>DB::now()],'id=?',[$id]);
                $this->audit($req,$reserved['api']?'api_order_retry':'admin_retry_order','tx:'.$reference,$reserved['api']?'Retried API order for user:'.$tx['user_id']:'Retried failed order for '.$tx['recipient']);
                if ($reserved['api']) return Response::json(['success'=>true,'reference'=>$reference,'status'=>'pending','charged'=>(float)($reserved['charge']??0),'message'=>'API order retried successfully']);
                return Response::json(['success'=>true,'reference'=>$reference,'status'=>'pending','message'=>'Order retried successfully']);
            }
            if ($reserved['api'] && (!array_key_exists('outcome_unknown',$result) || $result['outcome_unknown']!==false)) return Response::json(['error'=>'The provider outcome is uncertain. Check the provider before retrying or refunding.','status'=>'pending','reference'=>$reference],502);
            $updates=['status'=>'failed','updated_at'=>DB::now()];
            if ($reserved['charge']!==null) {
                $wallet=DB::one('SELECT * FROM wallets WHERE user_id=?'.$lock,[$tx['user_id']]);
                if (!$wallet) return Response::json(['error'=>'Retry rejected but wallet refund requires support review.'],500);
                DB::exec('UPDATE wallets SET balance=balance+?,updated_at=? WHERE id=?',[$reserved['charge'],DB::now(),$wallet['id']]); $updates['wallet_refunded']=1;
            }
            DB::update('transactions',$updates,'id=?',[$id]);
            if ($reserved['api']) return Response::json(['error'=>$result['message']??'Provider rejected order','charged'=>0,'status'=>'failed'],400);
            return Response::json(['error'=>$result['message']??'Provider rejected order'],400);
        });
    }
    public function retryPending(Request $req): Response
    {
        if (!Auth::isAdmin()) return $this->unauthorized();
        $stuck=DB::all("SELECT * FROM transactions WHERE status IN ('pending','processing') AND network<>'TOPUP' AND (price_type IS NULL OR price_type<>'pmu') AND created_at<=?",[gmdate('Y-m-d H:i:s',time()-300)]);
        $retried=0;$recovered=0;$failed=0;
        foreach ($stuck as $tx) {
            if ($tx['datawax_order']) {
                try {
                    $response=\App\Services\Provider::getOrderStatus($tx['datawax_order'],$tx['provider']?:'elsbee');
                    $raw=(string)($response['data']['status']??''); $live=\App\Services\OrderStatus::normalize($raw);
                    if ($live==='completed') { \App\Services\OrderStatus::apply((int)$tx['id'],'completed'); $recovered++; continue; }
                    if ($live==='failed') { \App\Services\OrderStatus::apply((int)$tx['id'],'failed'); $failed++; continue; }
                    if (in_array($live,['pending','processing'],true)) continue;
                } catch (\Throwable $e) { error_log('Retry status lookup: '.$e->getMessage()); }
            }
            $result=\App\Services\Provider::placeOrder($tx['network'],$tx['volume'],$tx['recipient'],$tx['reference']); $retried++;
            if (($result['status']??0)==1) { DB::update('transactions',['status'=>'pending','datawax_order'=>(string)($result['order_id']??$tx['datawax_order']??''),'provider'=>$result['provider']??$tx['provider']??'elsbee','updated_at'=>DB::now()],'id=?',[$tx['id']]); $recovered++; }
            else { \App\Services\OrderStatus::apply((int)$tx['id'],'failed'); $failed++; }
        }
        $this->audit($req,'retry_pending_orders',null,'stuck='.count($stuck).", recovered=$recovered, failed=$failed");
        return Response::json(['stuck'=>count($stuck),'retried'=>$retried,'recovered'=>$recovered,'failed'=>$failed]);
    }
    public function setStatus(Request $req): Response
    {
        if (!Auth::isAdmin()) return $this->unauthorized();
        $data=$req->post; $status=strtolower(trim(is_scalar($data['status']??null)?(string)$data['status']:''));
        $valid=['on_hold','pending','processing','completed','failed','refunded'];
        if (!in_array($status,$valid,true)) return Response::json(['error'=>'Invalid status. Must be one of: completed, failed, on_hold, pending, processing, refunded'],400);
        return DB::transaction(function() use ($req,$data,$status): Response {
            $lock=DB::driver()==='mysql'?' FOR UPDATE':'';
            $tx=DB::one('SELECT * FROM transactions WHERE id=?'.$lock,[(int)($data['tx_id']??0)]);
            if (!$tx) return Response::json(['error'=>'Order not found'],404);
            if ($tx['price_type']==='pmu') return Response::json(['error'=>'PMU orders require specialist reconciliation'],409);
            $updates=['status'=>$status,'updated_at'=>DB::now()];
            if ($tx['payment_method']==='api' && $tx['wallet_refunded'] && in_array($status,['pending','processing','completed'],true)) return Response::json(['error'=>'This API order was refunded. Resolve the payment before changing its delivery status.'],409);
            if (in_array($tx['payment_method'],['api','wallet'],true) && in_array($tx['status'],['pending','processing','on_hold'],true) && !empty($tx['retry_count']) && empty($tx['datawax_order'])) {
                $confirm=$data['provider_confirmation']??'';
                if (!is_string($confirm) || trim($confirm)==='' || mb_strlen(trim($confirm))>100 || !in_array($status,['pending','failed'],true) || !$tx['updated_at'] || strtotime($tx['updated_at'].' UTC')>time()-300) return Response::json(['error'=>'This retry has an uncertain provider outcome. Reconcile it before changing its status.'],409);
                $confirm=trim($confirm); if ($status==='pending') $updates['datawax_order']=$confirm;
                $this->audit($req,'order_retry_reconciled','tx:'.$tx['reference'],$status.': '.$confirm);
            }
            $old=$tx['status'];
            if ($status!==$old) DB::insert('delivery_status_events',['transaction_id'=>$tx['id'],'status'=>$status,'message'=>'Administrator updated the order status to '.str_replace('_',' ',$status).'.','source'=>'admin','created_at'=>DB::now()]);
            if ($status==='completed') Commission::creditSellerProfit($tx);
            if (($status==='failed' && $old!=='failed') || ($status==='refunded' && $old!=='refunded')) {
                if (!$tx['wallet_refunded'] && (float)$tx['amount']!=0.0) {
                    $buyer=DB::one('SELECT * FROM wallets WHERE user_id=?'.$lock,[$tx['user_id']]);
                    if (in_array($tx['payment_method'],['wallet','api'],true)) {
                        if ($buyer) { DB::exec('UPDATE wallets SET balance=balance+?,updated_at=? WHERE id=?',[$tx['amount'],DB::now(),$buyer['id']]); $updates['wallet_refunded']=1; }
                    } elseif ($status==='refunded') {
                        $adminId=DB::val("SELECT id FROM users WHERE role='admin' ORDER BY id LIMIT 1");
                        $admin=DB::one('SELECT * FROM wallets WHERE user_id=?'.$lock,[$adminId]);
                        if ($admin && $buyer) { DB::exec('UPDATE wallets SET balance=balance-?,updated_at=? WHERE id=?',[$tx['amount'],DB::now(),$admin['id']]); DB::exec('UPDATE wallets SET balance=balance+?,updated_at=? WHERE id=?',[$tx['amount'],DB::now(),$buyer['id']]); $updates['wallet_refunded']=1; }
                    }
                }
            }
            DB::update('transactions',$updates,'id=?',[$tx['id']]);
            $this->audit($req,'manual_status_change','tx:'.$tx['reference'],$old.' → '.$status);
            return Response::json(['success'=>true,'id'=>(int)$tx['id'],'status'=>$status,'old'=>$old]);
        });
    }
}
