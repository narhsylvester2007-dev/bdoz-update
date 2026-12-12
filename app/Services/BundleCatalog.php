<?php
declare(strict_types=1);
namespace App\Services;
use App\Core\{DB,Settings};
final class BundleCatalog
{
    public static function disabled(string $network): bool { return Settings::get('network_disabled_'.strtoupper($network), '0') === '1'; }
    public static function forUser(array $user, string $type = 'customer'): array
    {
        $rows = DB::all('SELECT * FROM bundle_prices WHERE owner_id = ? AND price_type = ? AND is_active = 1 ORDER BY network', [$user['id'], $type]);
        $rows = SeasonalPrices::apply($rows, (int)$user['id'], $type);
        $out=[];
        foreach ($rows as $row) {
            if (self::disabled($row['network'])) continue;
            if ($type === 'customer' && in_array($user['role'], ['agent','subagent'], true)) {
                $cost = Commission::getCostForUser($user, $row['network'], $row['volume']);
                if ($cost && (float)$row['price'] < $cost) continue;
            }
            $out[$row['network']][]=['volume'=>$row['volume'],'price'=>(float)$row['price']];
        }
        if ($type === 'customer' && !$out) {
            foreach (DB::all("SELECT * FROM bundle_prices WHERE owner_id = ? AND price_type = 'base' AND is_active = 1 ORDER BY network", [$user['id']]) as $row) {
                if (!self::disabled($row['network'])) $out[$row['network']][]=['volume'=>$row['volume'],'price'=>(float)$row['price']];
            }
        }
        foreach ($out as &$bundles) usort($bundles, static function ($a,$b) { preg_match('/[\d.]+/', $a['volume'], $am); preg_match('/[\d.]+/', $b['volume'], $bm); return (float)($am[0] ?? 0) <=> (float)($bm[0] ?? 0); });
        return $out;
    }
}
