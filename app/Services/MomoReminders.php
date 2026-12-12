<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\DB;

final class MomoReminders
{
    /** Optional transport for tests: fn(string $phone, string $message): array. */
    public static $sender = null;

    public static function record(string $orderType, int $orderId, string $payer): void
    {
        $payer = Paystack::normalizeLocalPhone($payer);
        if (Paystack::detectMomoProvider($payer) !== 'mtn' || !in_array($orderType, ['transaction', 'storefront'], true)) return;
        $storefront = $orderType === 'storefront';
        $column = $storefront ? 'storefront_order_id' : 'transaction_id';
        $table = $storefront ? 'storefront_orders' : 'transactions';
        try {
            $send = DB::transaction(function () use ($payer, $orderId, $column, $table, $storefront): bool {
                $insert = DB::driver() === 'mysql' ? 'INSERT IGNORE' : 'INSERT OR IGNORE';
                DB::exec("$insert INTO momo_reminder_payers (phone) VALUES (?)", [$payer]);
                $lock = DB::driver() === 'mysql' ? ' FOR UPDATE' : '';
                $payerRow = DB::one('SELECT last_reminder_at FROM momo_reminder_payers WHERE phone = ?' . $lock, [$payer]);
                if (DB::val("SELECT id FROM momo_reminder_orders WHERE $column = ?", [$orderId]) !== null) return false;
                $order = DB::one("SELECT * FROM $table WHERE id = ?" . $lock, [$orderId]);
                $cutoff = gmdate('Y-m-d H:i:s', time() - 1800);
                if (!$order || $order['status'] !== 'awaiting_payment' || $order['created_at'] < $cutoff || ($storefront && $order['payment_status'] !== 'awaiting_payment')) return false;
                DB::insert('momo_reminder_orders', ['payer_phone' => $payer, $column => $orderId]);
                $count = (int)DB::val("SELECT COUNT(*) FROM momo_reminder_orders r LEFT JOIN transactions t ON t.id = r.transaction_id LEFT JOIN storefront_orders s ON s.id = r.storefront_order_id WHERE r.payer_phone = ? AND ((t.status = 'awaiting_payment' AND t.created_at >= ?) OR (s.status = 'awaiting_payment' AND s.payment_status = 'awaiting_payment' AND s.created_at >= ?))", [$payer, $cutoff, $cutoff]);
                if ($count < 2 || ($payerRow['last_reminder_at'] !== null && $payerRow['last_reminder_at'] > gmdate('Y-m-d H:i:s', time() - 300))) return false;
                DB::exec('UPDATE momo_reminder_payers SET last_reminder_at = ? WHERE phone = ?', [DB::now(), $payer]);
                return true;
            });
            if (!$send) return;
            $message = setting('brand_name', 'BDOZ') . ': You have multiple payments awaiting confirmation. To review MTN MoMo approvals, dial *170#, select 6, 3, 1, enter your MoMo PIN in the menu, then select 1 and 1. Only approve payments you recognise. Never share your PIN.';
            $result = self::$sender !== null ? (self::$sender)($payer, $message) : Sms::sendSms($payer, $message);
            if (($result['status'] ?? '') !== 'success') error_log('MoMo reminder failed for order ' . $orderId . '.');
        } catch (\Throwable $e) {
            error_log('Could not record MoMo reminder for order ' . $orderId . ': ' . $e->getMessage());
        }
    }
}
