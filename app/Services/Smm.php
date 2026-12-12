<?php
declare(strict_types=1);
namespace App\Services;
use App\Core\{DB,Settings};

final class Smm
{
    public static function services(): array
    {
        $out=[]; foreach (DB::all("SELECT `key`, `value` FROM site_config WHERE `key` LIKE 'smm%'") as $row) {
            if (!str_starts_with((string)$row['key'],'smm_service_')) continue; $p=explode('|',(string)$row['value']); if(count($p)<2 || !is_numeric($p[1])) continue;
            $out[]=['service_id'=>trim($p[0]),'price_ghs'=>(float)$p[1],'name'=>trim($p[2] ?? $p[0]),'platform'=>trim($p[3] ?? 'other'),'min_qty'=>isset($p[4]) ? (int)$p[4] : 10,'max_qty'=>isset($p[5]) ? (int)$p[5] : 10000];
        } return $out;
    }
    public static function settle(string $reference, ?float $paid=null): array
    {
        $order=DB::one('SELECT * FROM subscription_orders WHERE paystack_ref = ? OR reference = ? LIMIT 1',[$reference,$reference]);
        if (!$order) return ['status'=>'error','message'=>'Order not found'];
        if ($paid===null || round($paid,2)<Commission::addPaystackFee((float)$order['amount'])) return ['status'=>'error','message'=>'Payment amount is insufficient'];
        $claimed=DB::exec("UPDATE subscription_orders SET status = 'fulfilling', updated_at = ? WHERE id = ? AND status = 'awaiting_payment'",[DB::now(),$order['id']]);
        if (!$claimed) return ['status'=>'success','message'=>'Order already processed'];
        $result=YoyoMedia::placeOrder((string)$order['service_id'],(int)$order['quantity'],(string)($order['link'] ?? ''));
        if (($result['status'] ?? '')==='success') {
            DB::update('subscription_orders',['status'=>'processing','yoyomedia_order'=>$result['order_id'],'updated_at'=>DB::now()],'id = ? AND status = ? ',[$order['id'],'fulfilling']);
            if (!empty($order['customer_email'])) {
                $name=htmlspecialchars((string)$order['service_name'],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'); $ref=htmlspecialchars((string)$order['reference'],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
                Mailer::send((string)$order['customer_email'],'✅ SMM Order Confirmed — '.$order['reference'],"<h2>✅ Order Confirmed</h2><p>Your <strong>$name</strong> order has been placed. Delivery will start within a few minutes.</p><p>Quantity: ".number_format((int)$order['quantity'])."<br>Link: ".htmlspecialchars((string)$order['link'],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8')."<br>Amount: GH₵".number_format((float)$order['amount'],2)."<br>Reference: $ref</p>");
            }
            return ['status'=>'success','message'=>'Order placed'];
        }
        $message=mb_substr((string)($result['message'] ?? 'Unknown error'),0,300);
        DB::update('subscription_orders',['status'=>'failed','error_message'=>$message,'updated_at'=>DB::now()],'id = ? AND status = ?',[$order['id'],'fulfilling']);
        return ['status'=>'success','message'=>$message,'order_failed'=>true];
    }
    public static function refresh(array $order,bool $terminalOnly=false): array
    {
        if ($order['status']==='processing' && !empty($order['yoyomedia_order'])) {
            $r=YoyoMedia::getOrderStatus((string)$order['yoyomedia_order']);
            if (($r['status'] ?? '')==='success') { $status=$r['data']['status']; if ($status!==$order['status'] && (!$terminalOnly || in_array($status,['completed','failed'],true))) { DB::exec('UPDATE subscription_orders SET status = ?, updated_at = ? WHERE id = ? AND status = ?',[$status,DB::now(),$order['id'],'processing']); $order['status']=$status; } }
        } return $order;
    }
    public static function pollBatch(): array
    {
        $total=(int)DB::val("SELECT COUNT(*) FROM subscription_orders WHERE status = 'processing' AND yoyomedia_order IS NOT NULL");
        $cursor=max(0,(int)Settings::get('poll_smm_cursor','0')); if($cursor >= $total) $cursor=0;
        $rows=$total ? DB::all("SELECT * FROM subscription_orders WHERE status = 'processing' AND yoyomedia_order IS NOT NULL ORDER BY id LIMIT 3 OFFSET ".(int)$cursor) : [];
        if($total) Settings::set('poll_smm_cursor',(string)(($cursor+count($rows)) % $total));
        $updated=[]; $errors=[];
        foreach($rows as $order) { try { $new=self::refresh($order,true); if($new['status']!==$order['status']) $updated[]=['ref'=>$order['reference'],'new'=>$new['status'],'provider'=>'yoyomedia']; } catch (\Throwable $e) { $errors[]=['ref'=>$order['reference'],'error'=>$e->getMessage()]; } }
        return ['checked'=>count($rows),'updated'=>$updated,'errors'=>$errors];
    }
}
