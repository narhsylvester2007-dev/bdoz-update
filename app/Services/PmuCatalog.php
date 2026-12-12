<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\{DB, Settings};

final class PmuCatalog
{
    public static function bundle(string $network, string $volume): ?array
    {
        if (!in_array($network, ['MTN', 'AT', 'TEL'], true) || Settings::get('network_disabled_' . $network, '0') === '1') return null;
        $admin = DB::val("SELECT id FROM users WHERE role = 'admin' ORDER BY id LIMIT 1");
        if (!$admin) return null;
        $price = Commission::getPrice((int)$admin, $network, $volume, 'api');
        $cost = Commission::getPrice((int)$admin, $network, $volume, 'base');
        if ($price === null || $cost === null || $price <= 0 || $cost <= 0 || $price < $cost) return null;
        $charge = Commission::addPaystackFee($price);
        return ['network'=>$network, 'volume'=>$volume, 'price'=>$price, 'cost'=>$cost, 'fee'=>round($charge-$price, 2), 'charge'=>$charge];
    }

    public static function bundles(): array
    {
        $admin = DB::val("SELECT id FROM users WHERE role = 'admin' ORDER BY id LIMIT 1");
        if (!$admin) return [];
        $rows = DB::all("SELECT network, volume FROM bundle_prices WHERE owner_id = ? AND price_type = 'api' AND is_active = 1 ORDER BY network, volume", [$admin]);
        $bundles = [];
        foreach ($rows as $row) {
            $bundle = self::bundle($row['network'], $row['volume']);
            if ($bundle !== null) $bundles[] = $bundle;
        }
        usort($bundles, static function (array $a, array $b): int {
            preg_match('/[\d.]+/', $a['volume'], $am);
            preg_match('/[\d.]+/', $b['volume'], $bm);
            return strcmp($a['network'], $b['network']) ?: ((float)($am[0] ?? 0) <=> (float)($bm[0] ?? 0)) ?: strcmp($a['volume'], $b['volume']);
        });
        return $bundles;
    }
}
