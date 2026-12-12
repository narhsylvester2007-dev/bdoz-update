<?php
declare(strict_types=1);
namespace App\Services;
use App\Core\DB;

final class OrderSettlement
{
    public static function settlePublicPaystack(string $reference, ?float $paid = null): array
    {
        $claim=DB::transaction(function () use ($reference,$paid) {
            $lock=DB::driver()==='mysql' ? ' FOR UPDATE' : '';
            $tx=DB::one('SELECT * FROM transactions WHERE paystack_ref = ? OR reference = ? ORDER BY CASE WHEN paystack_ref = ? THEN 0 ELSE 1 END LIMIT 1'.$lock,[$reference,$reference,$reference]);
            if (!$tx || $tx['price_type']==='pmu') return ['result'=>['status'=>'error','message'=>'Transaction not found']];
            if ($tx['status']==='processing' && $tx['datawax_order']===$tx['reference'] && !DB::val("SELECT 1 FROM delivery_status_events WHERE transaction_id = ? AND status = 'pending'",[$tx['id']])) return ['result'=>['status'=>'pending','tx_status'=>'processing','reference'=>$tx['reference']]];
            if (in_array($tx['status'],['pending','processing','completed'],true)) {
                Commission::creditSellerProfit($tx);
                return ['result'=>['status'=>'success','tx_status'=>$tx['status'],'reference'=>$tx['reference'],'message'=>'Payment confirmed']];
            }
            if (in_array($tx['status'],['failed','refunded'],true)) return ['result'=>['status'=>'failed','tx_status'=>$tx['status'],'reference'=>$tx['reference'],'message'=>'Order failed']];
            if ($tx['status']!=='awaiting_payment') return ['result'=>['status'=>'pending','tx_status'=>$tx['status'],'reference'=>$tx['reference']]];
            if ($paid!==null && $paid+0.50<(float)$tx['amount']) return ['result'=>['status'=>'error','message'=>'amount_mismatch']];
            $duplicate=Provider::duplicateOrder($tx['recipient'],$tx['network'],(int)$tx['id'],true);
            if ($duplicate) {
                DB::update('transactions',['status'=>'failed','updated_at'=>DB::now()],'id = ?',[$tx['id']]);
                DB::insert('delivery_status_events',['transaction_id'=>$tx['id'],'status'=>'failed','source'=>'system','message'=>'Order submission stopped because another order is still in progress.','created_at'=>DB::now()]);
                return ['result'=>['status'=>'failed','tx_status'=>'failed','reference'=>$tx['reference'],'message'=>'Duplicate in-flight order for this number today']];
            }
            $changed=DB::exec("UPDATE transactions SET status = 'processing', datawax_order = ?, updated_at = ? WHERE id = ? AND status = 'awaiting_payment'",[$tx['reference'],DB::now(),$tx['id']]);
            if (!$changed) return ['result'=>['status'=>'pending','tx_status'=>'processing','reference'=>$tx['reference']]];
            return ['tx'=>$tx];
        });
        if (isset($claim['result'])) return $claim['result'];
        $tx=$claim['tx'];
        $result=Provider::placeOrder($tx['network'],$tx['volume'],$tx['recipient'],$tx['reference']);
        if (($result['status'] ?? 0)===1) {
            DB::transaction(function () use ($tx,$result) {
                $lock=DB::driver()==='mysql' ? ' FOR UPDATE' : '';
                $current=DB::one('SELECT * FROM transactions WHERE id = ?'.$lock,[$tx['id']]);
                if ($current['status']!=='processing') return;
                DB::update('transactions',['status'=>'pending','datawax_order'=>(string)(($result['order_id'] ?? '') ?: $tx['reference']),'provider'=>$result['provider'] ?? 'elsbee','updated_at'=>DB::now()],'id = ?',[$tx['id']]);
                DB::insert('delivery_status_events',['transaction_id'=>$tx['id'],'status'=>'pending','source'=>'provider','message'=>'Payment confirmed. Your order is queued for delivery.','created_at'=>DB::now()]);
                Commission::creditSellerProfit($tx);
            });
            return ['status'=>'success','tx_status'=>'pending','reference'=>$tx['reference'],'message'=>'Payment confirmed. Order submitted.'];
        }
        if (($result['outcome_unknown'] ?? true)!==false) return ['status'=>'pending','tx_status'=>'processing','reference'=>$tx['reference'],'message'=>'Order submission is being verified.'];
        DB::transaction(function () use ($tx) {
            $changed=DB::exec("UPDATE transactions SET status = 'failed', updated_at = ? WHERE id = ? AND status = 'processing'",[DB::now(),$tx['id']]);
            if ($changed) DB::insert('delivery_status_events',['transaction_id'=>$tx['id'],'status'=>'failed','source'=>'provider','message'=>'Provider could not accept this order.','created_at'=>DB::now()]);
        });
        return ['status'=>'failed','tx_status'=>'failed','reference'=>$tx['reference'],'message'=>$result['message'] ?? 'Provider rejected the order'];
    }
}
