<?php
declare(strict_types=1);
namespace App\Services;
use App\Core\{DB, Settings};

final class SeasonalPrices
{
    public const SEASONS = ['christmas', 'new_year', 'new_month'];
    public const TYPES = ['agent', 'api', 'customer'];

    public static function active(): string
    {
        $season=Settings::get('seasonal_pricing', 'off');
        if ($season !== 'off' && !in_array($season, self::SEASONS, true)) throw new \RuntimeException('Invalid seasonal pricing setting.');
        return $season;
    }

    public static function apply(array $rows, int $owner, string $type): array
    {
        $season=self::active();
        if ($season === 'off' || !in_array($type,self::TYPES,true) || !$rows) return $rows;
        $admin=DB::val("SELECT id FROM users WHERE role='admin' ORDER BY id LIMIT 1");
        if ((int)$admin !== $owner) return $rows;
        $overrides=[];
        foreach (DB::all('SELECT p.network,p.volume,s.price FROM seasonal_bundle_prices s JOIN bundle_prices p ON p.id=s.price_id WHERE p.owner_id=? AND p.price_type=? AND s.season=?',[$owner,$type,$season]) as $row) {
            $overrides[$row['network']][$row['volume']]=$row['price'];
        }
        foreach ($rows as &$row) if (isset($overrides[$row['network']][$row['volume']])) $row['price']=$overrides[$row['network']][$row['volume']];
        unset($row);
        return $rows;
    }
}
