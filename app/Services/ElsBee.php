<?php
declare(strict_types=1);
namespace App\Services;
use App\Core\Env;

final class ElsBee
{
    private static function request(string $method, string $path, ?array $payload = null, int $timeout = 15): array
    {
        $key = (string) Env::get('ELSBEE_API_KEY', '');
        if ($key === '') return [0,null,'ELSBEE_API_KEY not configured'];
        return ProviderHttp::request($method, rtrim((string) Env::get('ELSBEE_BASE_URL', 'https://elsbeedata.site'), '/') . $path, ['X-API-KEY: '.$key,'Content-Type: application/json','Accept: application/json'], $payload, $timeout);
    }
    private static function networkMatches(string $plan, string $wanted): bool
    {
        $aliases = ['MTN'=>['MTN','YELLO'],'AT'=>['AT','AIRTELTIGO','TIGO','ATL'],'TEL'=>['TEL','TELECEL','VODAFONE','VOD','VDF']];
        $plan = preg_replace('/[ _-]/', '', strtoupper($plan));
        return in_array($plan, $aliases[strtoupper($wanted)] ?? [strtoupper($wanted)], true);
    }
    public static function getBundles(?string $network = null): array
    {
        [$http,$data,$error] = self::request('GET','/api/v1/plans');
        if ($error) return ['status'=>'error','message'=>$error];
        if (!is_array($data)) return ['status'=>'error','message'=>'Invalid JSON response'];
        if (($data['status'] ?? '') !== 'success') return ['status'=>'error','message'=>$data['message'] ?? 'Failed'];
        $bundles=[];
        foreach (($data['data'] ?? []) as $p) {
            if (!is_array($p) || !($p['active'] ?? true) || ($network && !self::networkMatches((string) ($p['network'] ?? ''), $network))) continue;
            $bundles[]=['plan_id'=>(string) ($p['id'] ?? ''),'plan_name'=>(string) ($p['size'] ?? ''),'price'=>(float) ($p['price'] ?? 0),'network'=>(string) ($p['network'] ?? '')];
        }
        return ['status'=>'success','data'=>['bundles'=>$bundles]];
    }
    public static function resolvePlanId(string $network, string $volume): string
    {
        $bundles = self::getBundles($network)['data']['bundles'] ?? [];
        foreach ($bundles as $b) if (trim($b['plan_name']) === trim($volume)) return $b['plan_id'];
        foreach ($bundles as $b) if (trim($b['plan_id']) === trim($volume)) return $b['plan_id'];
        $number = preg_replace('/[^0-9.]/', '', $volume);
        foreach ($bundles as $b) if ($number !== '' && preg_replace('/[^0-9.]/', '', $b['plan_name']) === $number) return $b['plan_id'];
        return trim($volume);
    }
    public static function placeOrder(string $network, string $volume, string $recipient, string $reference = ''): array
    {
        if (!Env::get('ELSBEE_API_KEY')) return ['status'=>0,'message'=>'ELSBEE_API_KEY not configured','outcome_unknown'=>false];
        $payload=['recipient_phone'=>$recipient,'data_plan_id'=>self::resolvePlanId($network,$volume)];
        if ($reference !== '') $payload['external_reference']=$reference;
        [$http,$data,$error]=self::request('POST','/api/orders',$payload,30);
        if ($error) return ['status'=>0,'message'=>$error,'outcome_unknown'=>true];
        if ($http >= 500) return ['status'=>0,'message'=>"Provider HTTP $http",'outcome_unknown'=>true];
        if (!is_array($data)) return ['status'=>0,'message'=>'Invalid provider response','outcome_unknown'=>true];
        if (($data['success'] ?? false) || ($data['status'] ?? '') === 'success') return ['status'=>1,'message'=>'Order created','order_id'=>(string) ($data['order_id'] ?? $data['data']['order_id'] ?? ''),'network'=>$network,'volume'=>$volume,'number'=>$recipient];
        return ['status'=>0,'message'=>$data['message'] ?? $data['data']['message'] ?? 'Order failed','outcome_unknown'=>Provider::placementResponseUncertain($http,$data)];
    }
    public static function getBalance(): array
    {
        [$http,$data,$error]=self::request('GET','/api/balance',null,10);
        if ($error) return ['status'=>'error','message'=>$error];
        if (!is_array($data)) return ['status'=>'error','message'=>'Invalid JSON response'];
        $balance=$data['balance'] ?? $data['data']['balance'] ?? null;
        if ($http >= 200 && $http < 300 && (($data['success'] ?? false) || ($data['status'] ?? '') === 'success') && is_numeric($balance) && is_finite((float)$balance)) return ['status'=>'success','data'=>['balance'=>(float)$balance]];
        return ['status'=>'error','message'=>$data['message'] ?? 'Failed'];
    }
    public static function getOrderStatus(string $id): array
    {
        $id=trim($id); $query=http_build_query([ctype_digit($id) ? 'order_id' : 'external_reference'=>$id]);
        [$http,$data,$error]=self::request('GET','/api/orders/status?'.$query);
        if ($error) return ['status'=>'error','message'=>$error];
        if (!is_array($data)) return ['status'=>'error','message'=>'Invalid JSON response','_raw'=>$data];
        if (($data['success'] ?? false) || ($data['status'] ?? '') === 'success') { $inner=is_array($data['data'] ?? null) ? $data['data'] : []; return ['status'=>'success','data'=>['status'=>$inner['status'] ?? $data['order_status'] ?? $data['order']['status'] ?? '', 'order_id'=>$inner['id'] ?? $inner['order_id'] ?? $id,'message'=>$data['message'] ?? '', '_raw'=>$data]]; }
        return ['status'=>'error','message'=>$data['message'] ?? 'Failed','_raw'=>$data];
    }
}
