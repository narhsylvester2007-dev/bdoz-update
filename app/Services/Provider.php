<?php
declare(strict_types=1);
namespace App\Services;
use App\Core\{DB, Settings};

final class Provider
{
    public static function forNetwork(string $network): string
    {
        $provider = strtolower(trim(Settings::get('provider_' . strtoupper($network), 'elsbee')));
        return in_array($provider, ['elsbee','datamart','databosshub','browndatahub','datasika'], true) ? $provider : 'elsbee';
    }
    public static function placementResponseUncertain(int $http, array $data): bool
    {
        if (in_array($http, [408,409,429], true) || $http >= 500) return true;
        if ($http >= 400) return false;
        return !in_array($data['status'] ?? null, ['error','failed','failure',false,0], true) && ($data['success'] ?? null) !== false;
    }
    public static function duplicateOrder(string $recipient, string $network, ?int $exclude = null, bool $lock = false): ?array
    {
        $sql = "SELECT * FROM transactions WHERE recipient = ? AND network = ? AND status IN ('pending','processing','on_hold') AND created_at >= ? AND created_at < ?";
        $args = [$recipient,$network,gmdate('Y-m-d 00:00:00'),gmdate('Y-m-d 00:00:00', strtotime('+1 day'))];
        if ($exclude) { $sql .= ' AND id != ?'; $args[] = $exclude; }
        $sql .= ' ORDER BY id DESC LIMIT 1' . ($lock && DB::driver() === 'mysql' ? ' FOR UPDATE' : '');
        return DB::one($sql, $args);
    }
    private static function client(string $provider): string
    {
        return match ($provider) { 'datamart'=>DataMart::class, 'databosshub'=>DataBossHub::class, 'browndatahub'=>BrownDataHub::class, 'datasika'=>DataSika::class, default=>ElsBee::class };
    }
    public static function placeOrder(string $network, string $volume, string $recipient, string $reference = ''): array
    {
        $provider = self::forNetwork($network); $client = self::client($provider);
        if (!class_exists($client)) return ['status'=>0,'message'=>'Provider not available','outcome_unknown'=>false,'provider'=>$provider];
        $result = $client::placeOrder($network,$volume,$recipient,$reference); $result['provider'] = $provider; return $result;
    }
    public static function getOrderStatus(string $reference, string $provider = 'elsbee'): array
    {
        $client = self::client($provider);
        return class_exists($client) ? $client::getOrderStatus($reference) : ['status'=>'error','message'=>'Provider not available'];
    }
    public static function getBalance(string $provider = 'elsbee'): array
    {
        $client = self::client($provider);
        return class_exists($client) ? $client::getBalance() : ['status'=>'error','message'=>'Provider not available'];
    }
    public static function getBundles(?string $network = null, string $provider = 'elsbee'): array
    {
        $client = self::client($provider);
        return class_exists($client) ? $client::getBundles($network) : ['status'=>'error','message'=>'Provider not available'];
    }
}
