<?php
declare(strict_types=1);
namespace App\Controllers;
use App\Core\{Auth,DB,Request,Response};
use App\Services\{OrderStatus,Provider};
final class TrackingController
{
    public function track(Request $req): Response
    {
        $reference=$req->method==='POST' ? $req->str('reference') : ''; $phone=trim((string)($req->query['phone'] ?? '')); $result=null; $events=[]; $warning=null;
        $orders=$phone ? DB::all("SELECT * FROM transactions WHERE recipient = ? AND network != 'TOPUP' ORDER BY created_at DESC LIMIT 20",[$phone]) : [];
        if ($reference) {
            $result=DB::one('SELECT * FROM transactions WHERE reference = ? OR original_reference = ? LIMIT 1',[$reference,$reference]);
            if ($result) {
                if ($result['datawax_order']) {
                    $provider=$result['provider'] ?: 'elsbee'; $live=Provider::getOrderStatus($result['datawax_order'],$provider);
                    if (($live['status'] ?? '')==='success') { OrderStatus::apply((int)$result['id'],(string)($live['data']['status'] ?? ''),$provider); $result=DB::one('SELECT * FROM transactions WHERE id = ?',[$result['id']]); }
                    else $warning='Live provider status is temporarily unavailable; showing the latest recorded update.';
                }
                $events=DB::all('SELECT * FROM delivery_status_events WHERE transaction_id = ? ORDER BY created_at ASC, id ASC',[$result['id']]);
            } else $result='not_found';
        }
        return view('public/track',['pageTitle'=>'Track Order','result'=>$result,'ref'=>$reference,'orders_by_phone'=>$orders,'phone'=>$phone,'delivery_events'=>$events,'delivery_sync_warning'=>$warning],'layouts/base');
    }
    public function tracker(Request $req): array
    {
        $processing=DB::one("SELECT * FROM transactions WHERE network = 'MTN' AND status = 'processing' ORDER BY created_at ASC LIMIT 1");
        $pending=DB::one("SELECT * FROM transactions WHERE network = 'MTN' AND status = 'pending' ORDER BY created_at ASC LIMIT 1");
        $completed=DB::one("SELECT * FROM transactions WHERE network = 'MTN' AND status = 'completed' ORDER BY created_at DESC LIMIT 1");
        $out=['status'=>'idle','label'=>'?','color'=>'slate','validation'=>'','estimated'=>'?','current_wait'=>'?','last_delivered_ref'=>'?','last_delivered_placed'=>'?','last_delivered_at'=>'?','checking_ref'=>'?','checking_placed'=>'?','last_checked'=>gmdate('h:i:s A'),'network'=>'?','volume'=>'?','recipient'=>'?','delivery_msg'=>''];
        $active=$processing ?: $pending;
        if ($active) {
            $out['status']='pending'; $out['color']='amber'; $out['label']='In Progress'; $out['estimated']='Estimated: 4+ hours';
            $out['network']=$active['network']; $out['volume']=$active['volume']; $out['recipient']=$active['recipient']; $out['checking_ref']=$active['reference']; $out['checking_placed']=gmdate('h:i A',strtotime($active['created_at']));
            $seconds=$completed && $completed['updated_at'] ? time()-strtotime($completed['updated_at']) : null;
            if ($processing && $seconds!==null && $seconds<900) $out['delivery_msg']='Deliveries are blazing, your order should be delivered within a minute';
            elseif ($processing && $seconds!==null && $seconds<3600) $out['delivery_msg']='Deliveries are blazing, your order should be delivered within an hour';
            elseif ($processing && $seconds!==null && $seconds<14400) $out['delivery_msg']='Yello is delivering steadily, your order should be delivered within 2-4 hours';
            else { $out['delivery_msg']='Your order is in a queue and will be delivered shortly.'; $out['validation']='There may be a validation issue on the '.$active['network'].' portal.'; }
        } elseif ($completed) {
            $out['status']='completed'; $out['color']='green'; $out['label']='All Caught Up';
            $seconds=$completed['updated_at'] ? time()-strtotime($completed['updated_at']) : null;
            if ($seconds!==null && $seconds<=900) $out['delivery_msg']='Currently, delivery is in a minutes';
            elseif ($seconds!==null && $seconds<=3600) $out['delivery_msg']='Currently, delivery is within an hour';
            elseif ($seconds!==null && $seconds<14400) $out['delivery_msg']='Delivery is within 2-4hours';
            else $out['validation']='There may be a validation issue on the portal.';
            $out['network']=$completed['network']; $out['volume']=$completed['volume']; $out['recipient']=$completed['recipient'];
            $duration=strtotime($completed['updated_at'])-strtotime($completed['created_at']); $hours=intdiv($duration,3600); $minutes=intdiv($duration%3600,60); $secs=$duration%60;
            $out['current_wait']=$hours ? "last batch delivered in {$hours}h {$minutes}m" : "last batch delivered in {$minutes}m {$secs}s";
            $out['last_delivered_ref']=$completed['reference']; $out['last_delivered_placed']=gmdate('M d, h:i A',strtotime($completed['created_at'])); $out['last_delivered_at']=gmdate('M d, h:i A',strtotime($completed['updated_at']));
        }
        return $out;
    }
    public function sync(Request $req): array
    {
        $user=Auth::user(); $id=$req->int('tx_id'); $args=[];
        $sql="SELECT * FROM transactions WHERE status IN ('pending','processing','on_hold') AND network != 'TOPUP'";
        if ($id) { $sql.=' AND id = ?'; $args[]=$id; }
        if ($user['role']==='agent') { $sql.=' AND (user_id = ? OR sold_by = ? OR user_id IN (SELECT id FROM users WHERE parent_id = ?))'; array_push($args,$user['id'],$user['id'],$user['id']); }
        elseif ($user['role']!=='admin') { $sql.=' AND user_id = ?'; $args[]=$user['id']; }
        $updated=[];
        foreach (DB::all($sql,$args) as $tx) {
            $provider=$tx['provider'] ?: 'elsbee'; $result=Provider::getOrderStatus($tx['datawax_order'] ?: $tx['reference'],$provider);
            if (($result['status'] ?? '')==='success' && OrderStatus::apply((int)$tx['id'],(string)($result['data']['status'] ?? ''))) $updated[]=['id'=>(int)$tx['id'],'status'=>DB::val('SELECT status FROM transactions WHERE id = ?',[$tx['id']])];
        }
        return ['updated'=>$updated];
    }
}
