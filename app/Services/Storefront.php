<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\{DB, Env, Session, Settings};

final class Storefront
{
    public static function resolveHost(string $host): ?array
    {
        $host = strtolower(trim(explode(':', $host, 2)[0], ". \t\r\n"));
        $base = strtolower(trim((string) Env::get('STOREFRONT_BASE_DOMAIN', 'bestdataofferzone.shop'), ". \t\r\n"));
        if ($host === '' || $host === $base || $host === 'www.' . $base || !str_contains($host, '.')) return null;
        $suffix = '.' . $base;
        if (str_ends_with($host, $suffix)) {
            $label = substr($host, 0, -strlen($suffix));
            if ($label !== '' && !str_contains($label, '.')) {
                $shop = DB::one('SELECT * FROM storefronts WHERE subdomain = ?', [$label]);
                if ($shop) return $shop;
            }
        }
        return DB::one("SELECT * FROM storefronts WHERE custom_domain = ? AND custom_domain_status = 'verified'", [$host]);
    }

    public static function agent(array $shop): ?array
    {
        if ((int) Session::get('storefront_agent_storefront_id', 0) !== (int) $shop['id']) return null;
        $agent = DB::one('SELECT * FROM storefront_agents WHERE id = ? AND storefront_id = ?', [(int) Session::get('storefront_agent_id', 0), $shop['id']]);
        if (!$agent || in_array($agent['status'], ['suspended', 'deleted'], true)) {
            Session::forget('storefront_agent_id');
            Session::forget('storefront_agent_storefront_id');
            return null;
        }
        return $agent;
    }

    public static function owner(array $shop): ?array
    {
        if ((int) Session::get('storefront_owner_storefront_id', 0) !== (int) $shop['id']) return null;
        $owner = DB::one("SELECT * FROM users WHERE id = ? AND id = ? AND role = 'agent' AND is_active = 1 AND is_approved = 1", [(int) Session::get('storefront_owner_id', 0), $shop['owner_id']]);
        if (!$owner) {
            Session::forget('storefront_owner_id');
            Session::forget('storefront_owner_storefront_id');
        }
        return $owner;
    }

    public static function costs(): array
    {
        $admin = DB::val("SELECT id FROM users WHERE role = 'admin' ORDER BY id LIMIT 1");
        if (!$admin) return [];
        $costs = [];
        $rows=DB::all("SELECT * FROM bundle_prices WHERE owner_id = ? AND price_type = 'api' AND is_active = 1 ORDER BY network, volume", [$admin]);
        foreach (SeasonalPrices::apply($rows,(int)$admin,'api') as $row) {
            $network = strtoupper($row['network']);
            if (Settings::get('network_disabled_' . $network, '0') === '1') continue;
            $costs[$network][$row['volume']] ??= (float) $row['price'];
        }
        return $costs;
    }

    public static function networkAvailable(array $shop, string $network): bool
    {
        $field = ['MTN' => 'mtn_available', 'AT' => 'at_available', 'TEL' => 'tel_available'][strtoupper($network)] ?? null;
        return $field !== null && !empty($shop[$field]);
    }

    public static function agentPrice(array $bundle, float $cost): float
    {
        return $bundle['agent_price'] !== null ? (float) $bundle['agent_price'] : round($cost + (float) ($bundle['owner_margin'] ?? 0), 2);
    }

    public static function prices(array $shop, ?array $agent = null): array
    {
        $costs = self::costs();
        $prices = [];
        if ($agent) {
            foreach (DB::all('SELECT * FROM storefront_agent_prices WHERE storefront_agent_id = ? AND is_active = 1', [$agent['id']]) as $row) {
                $prices[strtoupper($row['network'])][$row['volume']] = (float) $row['price'];
            }
        }
        $rows = [];
        foreach (DB::all('SELECT * FROM storefront_bundles WHERE storefront_id = ? AND is_active = 1', [$shop['id']]) as $bundle) {
            $network = strtoupper($bundle['network']);
            $volume = $bundle['volume'];
            if (!isset($costs[$network][$volume])) continue;
            $cost = $costs[$network][$volume];
            $agentPrice = self::agentPrice($bundle, $cost);
            $price = $prices[$network][$volume] ?? ($bundle['customer_price'] !== null ? (float) $bundle['customer_price'] : $agentPrice);
            $review = $agentPrice < $cost || $price < $agentPrice;
            $rows[] = ['id' => $bundle['id'], 'network' => $bundle['network'], 'volume' => $volume, 'cost' => $cost, 'owner_margin' => (float) $bundle['owner_margin'], 'agent_price' => $agentPrice, 'price' => $price, 'charge_amount' => $price, 'available' => self::networkAvailable($shop, $network) && !$review, 'pricing_needs_review' => $review];
        }
        usort($rows, static function ($a, $b): int {
            $network = strcmp($a['network'], $b['network']);
            preg_match('/[\d.]+/', (string) $a['volume'], $av);
            preg_match('/[\d.]+/', (string) $b['volume'], $bv);
            return $network ?: ((float) ($av[0] ?? 0) <=> (float) ($bv[0] ?? 0));
        });
        return $rows;
    }
}
