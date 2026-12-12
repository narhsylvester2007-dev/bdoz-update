<?php
declare(strict_types=1);
namespace App\Services;
use App\Core\Env;

final class DataMart
{
    private const MAP = ['MTN'=>'YELLO','AT'=>'AT_PREMIUM','TEL'=>'TELECEL'];
    private static function request(string $method, string $path, ?array $payload = null, int $timeout = 15): array
    {
        $key = (string) Env::get('DATAMART_API_KEY', '');
        if ($key === '') return [0,null,'DATAMART_API_KEY not configured'];
        $base = rtrim((string) Env::get('DATAMART_BASE_URL','https://api.datamartgh.shop/api/developer'), '/');
        return ProviderHttp::request($method, $base.$path, ['Content-Type: application/json','X-API-Key: '.$key], $payload, $timeout);
    }
    public static function getBundles(?string $network = null): array
    {
        $mapped = $network ? (self::MAP[strtoupper($network)] ?? strtoupper($network)) : null;
        [$http,$data,$error]=self::request('GET','/data-packages'.($mapped ? '?'.http_build_query(['network'=>$mapped]) : ''));
        if ($error) return ['status'=>'error','message'=>$error];
        if (!is_array($data)) return ['status'=>'error','message'=>'Invalid JSON response'];
        if (($data['status'] ?? '') !== 'success') return ['status'=>'error','message'=>$data['message'] ?? 'Failed'];
        $raw=$data['data'] ?? []; $reverse=array_flip(self::MAP); $bundles=[];
        if (array_is_list($raw)) $raw=[$mapped ?? 'UNKNOWN'=>$raw];
        foreach ($raw as $net=>$plans) foreach ($plans as $plan) {
            $internal=$reverse[$net] ?? $net;
            if ($network && strtoupper($internal) !== strtoupper($network)) continue;
            $capacity=$plan['capacity'] ?? 0;
            $bundles[]=['plan_id'=>(string) $capacity,'plan_name'=>$capacity.'GB','price'=>(float) ($plan['price'] ?? 0),'network'=>$internal];
        }
        return ['status'=>'success','data'=>['bundles'=>$bundles]];
    }
    public static function placeOrder(string $network, string $volume, string $recipient, string $reference = ''): array
    {
        if (!Env::get('DATAMART_API_KEY')) return ['status'=>0,'message'=>'DATAMART_API_KEY not configured','outcome_unknown'=>false];
        $capacity=preg_replace('/[^0-9.]/','',trim($volume));
        $payload=['phoneNumber'=>$recipient,'network'=>self::MAP[strtoupper($network)] ?? strtoupper($network),'capacity'=>$capacity ?: $volume,'gateway'=>'wallet'];
        if ($reference !== '') $payload['ref']=$reference;
        [$http,$data,$error]=self::request('POST','/purchase',$payload,30);
        if ($error) return ['status'=>0,'message'=>$error,'outcome_unknown'=>true];
        if ($http >= 500) return ['status'=>0,'message'=>"Provider HTTP $http",'outcome_unknown'=>true];
        if (!is_array($data)) return ['status'=>0,'message'=>'Invalid provider response','outcome_unknown'=>true];
        if (($data['status'] ?? '') === 'success') { $inner=$data['data'] ?? []; return ['status'=>1,'message'=>'Order created','order_id'=>(string) ($inner['orderReference'] ?? $inner['reference'] ?? $inner['trackId'] ?? $inner['purchaseId'] ?? $inner['transactionReference'] ?? $inner['id'] ?? $inner['ref'] ?? $reference),'network'=>$network,'volume'=>$volume,'number'=>$recipient]; }
        return ['status'=>0,'message'=>$data['message'] ?? 'Order failed','outcome_unknown'=>Provider::placementResponseUncertain($http,$data)];
    }
    public static function getOrderStatus(string $reference): array
    {
        [$http,$data,$error]=self::request('GET','/order-status/'.rawurlencode($reference));
        if ($error) return ['status'=>'error','message'=>$error];
        if (!is_array($data)) return ['status'=>'error','message'=>'Invalid JSON response'];
        if (($data['status'] ?? '') !== 'success') return ['status'=>'error','message'=>$data['message'] ?? 'Failed','_raw'=>$data];
        $inner=$data['data'] ?? []; $raw=strtolower((string) ($inner['orderStatus'] ?? $inner['status'] ?? ''));
        $status=['pending'=>'pending','waiting'=>'pending','processing'=>'processing','duplicate_hold'=>'processing','completed'=>'completed','delivered'=>'completed','success'=>'completed','successful'=>'completed','failed'=>'failed','refunded'=>'failed','cancelled'=>'failed'][$raw] ?? 'pending';
        return ['status'=>'success','data'=>['status'=>$status,'order_id'=>$inner['reference'] ?? $inner['orderReference'] ?? $inner['trackId'] ?? $inner['orderId'] ?? $reference,'message'=>$inner['message'] ?? '', '_raw'=>$data]];
    }
    public static function getBalance(): array
    {
        [$http,$data,$error]=self::request('GET','/balance',null,10);
        if ($error) return ['status'=>'error','message'=>$error];
        if (!is_array($data)) return ['status'=>'error','message'=>'Invalid JSON response'];
        $balance=$data['data']['balance'] ?? null;
        if ($http < 200 || $http >= 300 || ($data['status'] ?? '') !== 'success' || !is_numeric($balance) || !is_finite((float)$balance)) return ['status'=>'error','message'=>'Invalid balance response'];
        return ['status'=>'success','data'=>['balance'=>(float)$balance]];
    }
    public static function verifyNumber(string $phone): array
    {
        [$http,$data,$error]=self::request('POST','/verify-number',['phoneNumber'=>trim($phone)],30);
        if ($error) return ['status'=>'error','message'=>'Verification service is temporarily unavailable. Please try again later.'];
        if (!is_array($data)) return ['status'=>'error','message'=>'Invalid response from verification service'];
        if (($data['status'] ?? '') !== 'success') return ['status'=>'error','message'=>$data['message'] ?? 'Verification failed'];
        $inner=$data['data'] ?? [];
        return ['status'=>'success','data'=>['phoneNumber'=>$inner['phoneNumber'] ?? $phone,'network'=>$inner['network'] ?? '','servable'=>$inner['servable'] ?? false,'recommendation'=>$inner['recommendation'] ?? '','message'=>$inner['message'] ?? '','cached'=>$inner['cached'] ?? false]];
    }
    public static function verifyNumberBulk(array $numbers): array
    {
        [$http,$data,$error]=self::request('POST','/verify-number/bulk',['numbers'=>$numbers],30);
        return $error ? ['status'=>'error','message'=>$error] : (is_array($data) ? $data : ['status'=>'error','message'=>'Invalid JSON response']);
    }
}
