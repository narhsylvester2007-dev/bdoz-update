<?php
declare(strict_types=1);
namespace App\Services;
use App\Core\Env;
final class DataWax
{
    private static function request(string $method,string $path,?array $payload=null,int $timeout=15): array
    {
        $key=(string)Env::get('DATAWAX_API_KEY',''); if (!$key) return ['status'=>'error','message'=>'DATAWAX_API_KEY not configured'];
        [$http,$data,$error]=ProviderHttp::request($method,rtrim((string)Env::get('DATAWAX_BASE_URL','https://datawax.site/wp-json/api/v1'),'/').$path,['X-API-KEY: '.$key,'Content-Type: application/json','Accept: application/json'],$payload,$timeout);
        return $error ? ['status'=>'error','message'=>$error] : (is_array($data) ? $data : ['status'=>'error','message'=>'Invalid provider response']);
    }
    private static function network(string $network): string { return strtoupper($network)==='BIG' ? 'AT' : strtoupper($network); }
    public static function placeOrder(string $network,string $volume,string $phone,string $reference=''): array { $result=self::request('POST','/place',['network'=>self::network($network),'volume'=>$volume,'customer_number'=>$phone,'externalref'=>$reference],30); if (($result['status'] ?? null)==='error') $result['status']=0; return $result; }
    public static function getBundles(?string $network=null): array { return self::request('GET','/bundles'.($network ? '?'.http_build_query(['network'=>self::network($network)]) : '')); }
    public static function getBalance(): array { return self::request('GET','/balance',null,10); }
    public static function getOrderStatus(string $reference): array { return self::request('GET','/order-status?'.http_build_query(['reference'=>$reference])); }
}
