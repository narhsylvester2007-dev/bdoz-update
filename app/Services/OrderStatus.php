<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\DB;

final class OrderStatus
{
    public static function normalize(string $status): ?string
    {
        $status = strtolower(trim($status));
        return match ($status) {
            'pending', 'queued', 'initiated' => 'pending',
            'processing', 'in_progress', 'sending' => 'processing',
            'on_hold', 'on-hold', 'on hold' => 'on_hold',
            'completed', 'delivered', 'successful', 'success' => 'completed',
            'failed', 'cancelled', 'rejected', 'error' => 'failed',
            'awaiting_payment', 'refunded' => $status,
            default => null,
        };
    }

    public static function forward(string $old, ?string $new): bool
    {
        if ($new === null || $old === $new) return false;
        if ($old === 'on_hold') return in_array($new, ['pending','processing','completed','failed','refunded'], true);
        if ($new === 'on_hold') return in_array($old, ['pending','processing'], true);
        if (in_array($new, ['failed','refunded'], true)) return !in_array($old, ['failed','refunded','awaiting_payment'], true);
        $order = ['awaiting_payment'=>-1,'pending'=>0,'processing'=>1,'completed'=>2,'failed'=>3,'refunded'=>3];
        return ($order[$new] ?? 0) > ($order[$old] ?? -1);
    }

    /** Transaction lock, refund, event and seller credit are committed together. */
    public static function apply(int $id, string $raw, ?string $provider = null): bool
    {
        return DB::transaction(function () use ($id, $raw, $provider): bool {
            $lock = DB::driver() === 'mysql' ? ' FOR UPDATE' : '';
            $tx = DB::one('SELECT * FROM transactions WHERE id = ?' . $lock, [$id]);
            if (!$tx) return false;
            $new = self::normalize($raw);
            if ($tx['price_type'] === 'pmu' && $new === 'refunded') $new = 'failed';
            if ($provider !== null && $tx['provider'] !== $provider) DB::update('transactions', ['provider'=>$provider], 'id = ?', [$id]);
            if (!self::forward($tx['status'], $new)) return false;
            DB::update('transactions', ['status'=>$new, 'updated_at'=>DB::now()], 'id = ?', [$id]);
            $messages = ['pending'=>'Order accepted and queued for delivery.','processing'=>'Your bundle is being delivered to the recipient.','on_hold'=>'Delivery is temporarily on hold while the provider reviews it.','completed'=>'Your bundle was delivered successfully.','failed'=>'Delivery failed. Check your wallet or contact support.','refunded'=>'A refund has been issued for this order.'];
            $latest = DB::val('SELECT status FROM delivery_status_events WHERE transaction_id = ? ORDER BY created_at DESC, id DESC LIMIT 1', [$id]);
            if ($latest !== $new) DB::insert('delivery_status_events', ['transaction_id'=>$id, 'status'=>$new, 'source'=>substr($provider ?: 'provider', 0, 24), 'message'=>$messages[$new] ?? 'Order status updated.', 'created_at'=>DB::now()]);
            if (in_array($new, ['failed','refunded'], true)) {
                if ($tx['price_type'] === 'ussd' && $tx['status'] === 'completed' && $tx['sold_by']) {
                    $earning = DB::one('SELECT id,amount FROM earnings WHERE transaction_id=? AND user_id=? AND amount>0 ORDER BY id LIMIT 1', [$id,$tx['sold_by']]);
                    if ($earning) {
                        if (!DB::exec('UPDATE wallets SET commission_balance=COALESCE(commission_balance,0)-?, updated_at=? WHERE user_id=?', [$earning['amount'],DB::now(),$tx['sold_by']])) throw new \RuntimeException('Seller wallet not found for commission reversal.');
                        DB::insert('earnings',['user_id'=>$tx['sold_by'],'transaction_id'=>$id,'amount'=>-(float)$earning['amount'],'created_at'=>DB::now()]);
                        DB::insert('notifications',['user_id'=>$tx['sold_by'],'message'=>"Commission reversed for order {$tx['reference']} after delivery was reversed.",'type'=>'error','link'=>'/wallet','created_at'=>DB::now()]);
                    }
                }
                if ((float) $tx['amount'] != 0.0 && !$tx['wallet_refunded'] && in_array($tx['payment_method'], ['wallet','api'], true)) {
                    $wallet = DB::one('SELECT id FROM wallets WHERE user_id = ?' . $lock, [$tx['user_id']]);
                    if ($wallet) {
                        DB::exec('UPDATE wallets SET balance = balance + ?, updated_at = ? WHERE id = ?', [$tx['amount'], DB::now(), $wallet['id']]);
                        DB::update('transactions', ['wallet_refunded'=>1], 'id = ?', [$id]);
                    }
                }
                $sellerName = DB::val('SELECT username FROM users WHERE id = ?', [$tx['user_id']]) ?: 'Unknown';
                foreach (DB::all("SELECT id FROM users WHERE role = 'admin' AND is_active = 1") as $admin) {
                    DB::insert('notifications', ['user_id'=>$admin['id'], 'message'=>"Order $new: {$tx['network']} {$tx['volume']} by $sellerName -> {$tx['recipient']}", 'type'=>'error', 'created_at'=>DB::now()]);
                }
            }
            if ($new === 'completed') {
                Commission::creditSellerProfit($tx);
                $message = "✅ {$tx['network']} {$tx['volume']} delivered to {$tx['recipient']}";
                DB::insert('notifications', ['user_id'=>$tx['user_id'], 'message'=>$message, 'type'=>'completed', 'link'=>'/transactions', 'created_at'=>DB::now()]);
                if ($tx['sold_by'] && $tx['sold_by'] != $tx['user_id']) DB::insert('notifications', ['user_id'=>$tx['sold_by'], 'message'=>$message, 'type'=>'completed', 'link'=>'/my-orders', 'created_at'=>DB::now()]);
            }
            return true;
        });
    }
}
