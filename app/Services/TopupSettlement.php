<?php
declare(strict_types=1);
namespace App\Services;
use App\Core\DB;

final class TopupSettlement
{
    public static function chargeAmount(float $amount): float
    {
        return round($amount + round($amount * 0.03, 2, PHP_ROUND_HALF_EVEN), 2);
    }
    /** $paid is the provider-confirmed amount in cedis, not pesewas. */
    public static function settle(string $reference, string $provider, mixed $paid = null): array
    {
        if (!in_array($provider,['paystack','moolre','test'],true) || !is_numeric($paid) || (float)$paid <= 0) return ['status'=>'error','message'=>'Invalid payment'];
        return DB::transaction(function () use ($reference,$provider,$paid) {
            $lock=DB::driver()==='mysql'?' FOR UPDATE':'';
            $tx=DB::one("SELECT * FROM transactions WHERE network='TOPUP' AND (reference=? OR paystack_ref=?)".$lock,[$reference,$reference]);
            if (!$tx || $tx['payment_method']!==$provider) return ['status'=>'error','message'=>'Top-up not found'];
            $expected=$provider==='paystack'?self::chargeAmount((float)$tx['amount']):(float)$tx['amount'];
            if ((int)round((float)$paid*100)<(int)round($expected*100)) return ['status'=>'error','message'=>'Payment amount mismatch'];
            if ($tx['status']==='completed') return ['status'=>'success','reference'=>$tx['reference'],'amount'=>(float)$tx['amount'],'message'=>'already credited'];
            if ($tx['status']!=='awaiting_payment') return ['status'=>'error','message'=>'Top-up is not awaiting payment'];
            DB::one('SELECT id FROM users WHERE id=?'.$lock,[$tx['user_id']]);
            $wallet=DB::one('SELECT id FROM wallets WHERE user_id=?'.$lock,[$tx['user_id']]);
            if (!$wallet) DB::insert('wallets',['user_id'=>$tx['user_id'],'balance'=>0,'commission_balance'=>0,'updated_at'=>DB::now()]);
            if (DB::exec("UPDATE transactions SET status='completed',updated_at=? WHERE id=? AND status='awaiting_payment'",[DB::now(),$tx['id']])!==1) return ['status'=>'error','message'=>'Top-up already being processed'];
            DB::exec('UPDATE wallets SET balance=balance+?,updated_at=? WHERE user_id=?',[$tx['amount'],DB::now(),$tx['user_id']]);
            return ['status'=>'success','reference'=>$tx['reference'],'amount'=>(float)$tx['amount'],'balance'=>(float)DB::val('SELECT balance FROM wallets WHERE user_id=?',[$tx['user_id']]),'message'=>'Wallet credited'];
        });
    }
}
