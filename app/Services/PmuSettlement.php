<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\DB;

final class PmuSettlement
{
    /** Optional provider override for deterministic tests. */
    public static $placeOrder = null;

    public static function settle(string $reference, mixed $amount, mixed $currency): array
    {
        $claim = DB::transaction(static function () use ($reference, $amount, $currency): array {
            $lock = DB::driver() === 'mysql' ? ' FOR UPDATE' : '';
            $tx = DB::one('SELECT * FROM transactions WHERE reference = ?' . $lock, [$reference]);
            if (!$tx || $tx['price_type'] !== 'pmu' || $tx['paystack_ref'] !== $reference) return ['result'=>['status'=>'error','message'=>'Purchase not found.']];
            $purchase = DB::one('SELECT * FROM pmu_purchases WHERE transaction_id = ?' . $lock, [$tx['id']]);
            if (!$purchase) return ['result'=>['status'=>'error','message'=>'Purchase requires support review.']];
            if (!is_int($amount) || $amount <= 0 || $amount !== (int)$purchase['charge_pesewas'] || $currency !== 'GHS') return ['result'=>['status'=>'error','message'=>'Payment requires support review.']];
            if ($purchase['payment_state'] !== 'awaiting_payment') return ['result'=>['status'=>'paid','order_status'=>$tx['status'],'reference'=>$tx['reference']]];
            $changed = DB::exec("UPDATE pmu_purchases SET payment_state = 'paid' WHERE id = ? AND payment_state = 'awaiting_payment'", [$purchase['id']]);
            if (!$changed) return ['result'=>['status'=>'paid','order_status'=>$tx['status'],'reference'=>$tx['reference']]];
            DB::update('transactions', ['status'=>'on_hold','updated_at'=>DB::now()], 'id = ?', [$tx['id']]);
            self::event((int)$tx['id'], 'on_hold', 'system', 'Payment confirmed; provider submission is being checked.');
            return ['tx'=>$tx];
        });
        if (isset($claim['result'])) return $claim['result'];
        $tx = $claim['tx'];
        try {
            $result = self::$placeOrder !== null ? (self::$placeOrder)($tx['network'], $tx['volume'], $tx['recipient'], $tx['reference']) : Provider::placeOrder($tx['network'], $tx['volume'], $tx['recipient'], $tx['reference']);
        } catch (\Throwable) {
            $result = ['status'=>0, 'outcome_unknown'=>true];
        }
        $changes = [];
        if (is_array($result) && ($result['status'] ?? null) === 1 && !empty($result['order_id'])) {
            $status = 'pending';
            $changes = ['datawax_order'=>(string)$result['order_id'], 'provider'=>$result['provider'] ?? $tx['provider']];
            $message = 'Payment confirmed. Your order is queued for delivery.';
        } elseif (is_array($result) && ($result['status'] ?? null) === 0 && ($result['outcome_unknown'] ?? null) === false) {
            $status = 'failed';
            $message = 'Provider rejected the order. Contact support about your payment and refund.';
        } else {
            $status = 'on_hold';
            $message = 'Payment received; provider submission needs support review before retrying.';
        }
        return DB::transaction(static function () use ($tx, $changes, $status, $message): array {
            $lock = DB::driver() === 'mysql' ? ' FOR UPDATE' : '';
            $current = DB::one('SELECT * FROM transactions WHERE id = ?' . $lock, [$tx['id']]);
            if ($current && $current['status'] === 'on_hold') {
                DB::update('transactions', $changes + ['status'=>$status, 'updated_at'=>DB::now()], 'id = ?', [$tx['id']]);
                self::event((int)$tx['id'], $status, 'provider', $message);
            } else {
                $status = $current['status'] ?? 'on_hold';
            }
            return ['status'=>'paid','order_status'=>$status,'reference'=>$tx['reference']];
        });
    }

    private static function event(int $transactionId, string $status, string $source, string $message): void
    {
        $latest = DB::val('SELECT status FROM delivery_status_events WHERE transaction_id = ? ORDER BY created_at DESC, id DESC LIMIT 1', [$transactionId]);
        if ($latest !== $status) DB::insert('delivery_status_events', ['transaction_id'=>$transactionId,'status'=>$status,'source'=>$source,'message'=>$message,'created_at'=>DB::now()]);
    }
}
