<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\DB;

final class Commission
{
    public static function getPrice(int $ownerId, string $network, string $volume, string $type): ?float
    {
        $row = DB::one('SELECT network,volume,price FROM bundle_prices WHERE owner_id = ? AND network = ? AND volume = ? AND price_type = ? AND is_active = 1', [$ownerId, $network, $volume, $type]);
        if (!$row) return null;
        return (float) SeasonalPrices::apply([$row], $ownerId, $type)[0]['price'];
    }

    public static function getCostForUser(array $user, string $network, string $volume): ?float
    {
        $adminId = DB::val("SELECT id FROM users WHERE role = 'admin' ORDER BY id LIMIT 1");
        if (!$adminId) return null;
        if ($user['role'] === 'subagent' && !empty($user['parent_id'])) {
            $price = self::getPrice((int) $user['parent_id'], $network, $volume, 'subagent');
            if ($price) return $price;
        }
        $types = $user['role'] === 'admin' ? ['base', 'agent', 'customer'] : ['agent', 'base', 'customer'];
        foreach ($types as $type) {
            $price = self::getPrice((int) $adminId, $network, $volume, $type);
            if ($price) return $price;
        }
        return null;
    }

    public static function resolvePurchasePrice(array $seller, string $network, string $volume, string $type = 'customer'): ?float
    {
        $seen = [];
        while ($seller && !isset($seen[$seller['id']])) {
            $seen[$seller['id']] = true;
            $price = self::getPrice((int) $seller['id'], $network, $volume, $type);
            if ($price) return $price;
            $seller = empty($seller['parent_id']) ? null : DB::one('SELECT * FROM users WHERE id = ?', [$seller['parent_id']]);
        }
        return null;
    }

    public static function addPaystackFee(float $amount): float
    {
        return round($amount + round($amount * 0.03, 2, PHP_ROUND_HALF_EVEN), 2);
    }

    /** Caller must hold a transaction and the relevant transaction row lock. */
    public static function creditSellerProfit(array $tx): void
    {
        if (empty($tx['sold_by']) || (!in_array($tx['payment_method'], ['paystack', 'moolre'], true) && !($tx['payment_method']==='wallet' && $tx['price_type']==='ussd'))) return;
        $seller = DB::one('SELECT * FROM users WHERE id = ?' . (DB::driver() === 'mysql' ? ' FOR UPDATE' : ''), [$tx['sold_by']]);
        if (!$seller || !in_array($seller['role'], ['agent', 'subagent'], true)) return;
        if (DB::val('SELECT 1 FROM earnings WHERE user_id = ? AND transaction_id = ?', [$seller['id'], $tx['id']])) return;
        $profit = round((float) $tx['amount'] - (float) $tx['cost'], 2);
        if ($profit <= 0) return;
        if (!DB::exec('UPDATE wallets SET commission_balance = COALESCE(commission_balance, 0) + ?, updated_at = ? WHERE user_id = ?', [$profit, DB::now(), $seller['id']])) throw new \RuntimeException('Seller wallet not found.');
        DB::insert('earnings', ['user_id' => $seller['id'], 'transaction_id' => $tx['id'], 'amount' => $profit, 'created_at' => DB::now()]);
        self::maybePayReferralBonus($seller);
    }

    /** Caller must hold a transaction and the user row lock. */
    public static function maybePayReferralBonus(array $user): void
    {
        if (!empty($user['referral_bonus_paid']) || empty($user['parent_id'])) return;
        $parent = DB::one('SELECT id FROM users WHERE id = ?', [$user['parent_id']]);
        if (!$parent) return;
        $updated = DB::exec('UPDATE users SET referral_bonus_paid = 1 WHERE id = ? AND referral_bonus_paid = 0', [$user['id']]);
        if (!$updated) return;
        DB::exec('UPDATE wallets SET commission_balance = COALESCE(commission_balance, 0) + 5, updated_at = ? WHERE user_id = ?', [DB::now(), $parent['id']]);
        DB::insert('notifications', ['user_id' => $parent['id'], 'message' => '🎉 Referral bonus! ' . $user['username'] . ' made their first purchase. GH₵5.00 added to your wallet.', 'type' => 'completed', 'link' => '/wallet', 'created_at' => DB::now()]);
    }
}
