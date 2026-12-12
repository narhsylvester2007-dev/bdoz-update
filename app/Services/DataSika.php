<?php
declare(strict_types=1);
namespace App\Services;
use App\Core\Env;
final class DataSika
{
    private static function request(string $method,string $path,?array $payload=null,int $timeout=15,?string $idempotency=null): array
    {
        $key=(string)Env::get('DATASIKA_API_KEY',''); if (!$key) return [0,null,'DATASIKA_API_KEY not configured'];
        $headers=['Authorization: Bearer '.$key,'Accept: application/json','Content-Type: application/json']; if ($idempotency!==null) $headers[]='Idempotency-Key: '.$idempotency;
        return ProviderHttp::request($method,rtrim((string)Env::get('DATASIKA_BASE_URL','https://nrsfvhztpzwkadwciizp.supabase.co/functions/v1'),'/').'/'.ltrim($path,'/'),$headers,$payload,$timeout);
    }
    private static function network(string $network): string { return ['MTN'=>'MTN','AT'=>'AT','AIRTELTIGO'=>'AT','AIRTEL TIGO'=>'AT','TEL'=>'TEL','TELECEL'=>'TEL'][strtoupper(trim($network))] ?? ''; }
    public static function getBundles(?string $network=null): array
    {
        [$http,$data,$error]=self::request('GET','api-catalog');
        if ($error) return ['status'=>'error','message'=>$error]; if (!is_array($data)) return ['status'=>'error','message'=>'Invalid DataSika response']; if ($http>=400) return ['status'=>'error','message'=>(string)($data['message'] ?? $data['error'] ?? "DataSika HTTP $http"),'http_status'=>$http,'response'=>$data];
        $service=$data['services']['data_bundles'] ?? null; if (!is_array($service)) return ['status'=>'error','message'=>'DataSika catalog has no data_bundles service']; if (($service['available'] ?? true)===false) return ['status'=>'error','message'=>'DataSika data bundles are unavailable'];
        $wanted=$network ? self::network($network) : null;
        if ($wanted && in_array($wanted,array_map([self::class,'network'],$service['unavailable_networks'] ?? []),true)) return ['status'=>'error','message'=>"DataSika $wanted bundles are unavailable"];
        if (!isset($service['items']) || !is_array($service['items'])) return ['status'=>'error','message'=>'Invalid DataSika bundle catalog'];
        $bundles=[]; foreach ($service['items'] as $item) {
            if (!is_array($item)) continue; $net=self::network((string)($item['network'] ?? '')); $size=$item['bundle_gb'] ?? null; $id=trim((string)($item['product_id'] ?? '')); $price=$item['price'] ?? null;
            if (!$net || !is_numeric($size) || (float)$size<=0 || !$id || !is_numeric($price) || (float)$price<=0 || ($wanted && $wanted!==$net)) continue;
            $name=rtrim(rtrim(sprintf('%.8f',(float)$size),'0'),'.').'GB'; $bundles[]=['plan_id'=>$id,'product_id'=>$id,'plan_name'=>$name,'price'=>(float)$price,'network'=>$net];
        }
        return ['status'=>'success','data'=>['bundles'=>$bundles]];
    }
    public static function placeOrder(string $network,string $volume,string $recipient,string $reference=''): array
    {
        if (!$reference) return ['status'=>0,'message'=>'DataSika requires an idempotency key','outcome_unknown'=>false]; $network=self::network($network); if (!$network) return ['status'=>0,'message'=>'Unsupported DataSika network','outcome_unknown'=>false];
        $catalog=self::getBundles($network); if (($catalog['status'] ?? '')!=='success') return ['status'=>0,'message'=>$catalog['message'] ?? 'Could not load DataSika catalog','outcome_unknown'=>false];
        $requested=(float)preg_replace('/[^0-9.]/','',$volume); $matches=array_values(array_filter($catalog['data']['bundles'],static fn($b)=>(float)preg_replace('/[^0-9.]/','',$b['plan_name'])===$requested));
        if (count($matches)!==1) return ['status'=>0,'message'=>count($matches) ? 'DataSika catalog has ambiguous bundle sizes' : 'Bundle is not available in the DataSika catalog','outcome_unknown'=>false];
        [$http,$data,$error]=self::request('POST','api-buy-data',['product_id'=>$matches[0]['product_id'],'recipient'=>$recipient],30,$reference);
        if ($error) return ['status'=>0,'message'=>$error,'outcome_unknown'=>true]; if ($http>=500 || in_array($http,[408,409,429],true)) return ['status'=>0,'message'=>"DataSika HTTP $http",'outcome_unknown'=>true]; if ($http>=400) return ['status'=>0,'message'=>$data['message'] ?? $data['error'] ?? "DataSika HTTP $http",'outcome_unknown'=>false]; if (!is_array($data) || empty($data['order_id'])) return ['status'=>0,'message'=>'DataSika response did not include an order ID','outcome_unknown'=>true];
        return ['status'=>1,'message'=>'Order created','order_id'=>(string)$data['order_id'],'network'=>$network,'volume'=>$volume,'number'=>$recipient];
    }
    public static function getOrderStatus(string $reference): array
    {
        [$http,$data,$error]=self::request('GET','api-order-status?'.http_build_query(['order_id'=>trim($reference)])); if ($error) return ['status'=>'error','message'=>$error]; if (!is_array($data)) return ['status'=>'error','message'=>'Invalid DataSika response']; if ($http>=400) return ['status'=>'error','message'=>$data['message'] ?? $data['error'] ?? "DataSika HTTP $http"];
        if (!is_bool($data['terminal'] ?? null)) return ['status'=>'error','message'=>'DataSika status response has no terminal flag','_raw'=>$data];
        $raw=strtolower(trim((string)($data['status'] ?? ''))); $status=($data['held_for_review'] ?? false)===true ? 'on_hold' : (['pending'=>'pending','processing'=>'processing','delivered'=>'completed','failed'=>'failed','refunded'=>'refunded','refund_processing'=>'processing'][$raw] ?? null);
        if ($status===null) return ['status'=>'error','message'=>'Unrecognized DataSika status: '.$raw,'_raw'=>$data]; if (!$data['terminal'] && in_array($status,['completed','failed','refunded'],true)) $status='processing';
        return ['status'=>'success','data'=>['status'=>$status,'terminal'=>$data['terminal'],'order_id'=>(string)($data['order_id'] ?? $reference),'message'=>$data['message'] ?? '','_raw'=>$data]];
    }
    public static function getBalance(): array
    {
        [$http,$data,$error]=self::request('GET','api-wallet',null,10); if ($error) return ['status'=>'error','message'=>$error]; if (!is_array($data)) return ['status'=>'error','message'=>'Invalid DataSika response']; if ($http<200 || $http>=300) return ['status'=>'error','message'=>"DataSika HTTP $http"]; $inner=is_array($data['data'] ?? null) ? $data['data'] : $data; if (!is_numeric($inner['balance'] ?? null) || !is_finite((float)$inner['balance'])) return ['status'=>'error','message'=>'DataSika wallet response has no valid balance']; return ['status'=>'success','data'=>['balance'=>(float)$inner['balance']]];
    }
}
