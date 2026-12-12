<?php
declare(strict_types=1);
namespace App\Services;
use App\Core\Env;
final class DataBossHub
{
    private static function request(string $method,string $path,?array $payload=null,int $timeout=15): array
    {
        $key=(string)Env::get('DATABOSSHUB_API_KEY',''); if (!$key) return [0,null,'DATABOSSHUB_API_KEY not configured'];
        return ProviderHttp::request($method,rtrim((string)Env::get('DATABOSSHUB_BASE_URL','https://databosshub.org/api/v1'),'/').$path,['X-API-KEY: '.$key,'Content-Type: application/json','Accept: application/json','User-Agent: BDOZ/1.0'],$payload,$timeout);
    }
    private static function error(mixed $data): string { if (!is_array($data)) return 'Invalid JSON response'; $inner=$data['data'] ?? null; return is_array($inner) ? (string)($inner['message'] ?? $data['message'] ?? 'Failed') : (is_string($inner) ? $inner : (string)($data['message'] ?? 'Failed')); }
    public static function getBundles(?string $network=null): array
    {
        [$http,$data,$error]=self::request('GET','/bundles'.($network ? '?'.http_build_query(['network'=>strtoupper($network)]) : ''));
        if ($error) return ['status'=>'error','message'=>$error]; if (!is_array($data) || ($data['status'] ?? '')!=='success') return ['status'=>'error','message'=>self::error($data)];
        $plans=$data['data']['bundles'] ?? $data['data'] ?? []; if (!is_array($plans) || !array_is_list($plans)) return ['status'=>'error','message'=>'Invalid data format'];
        $bundles=[]; foreach ($plans as $plan) if (is_array($plan)) { $name=trim((string)($plan['plan_name'] ?? '')); $bundles[]=['plan_id'=>(string)($plan['id'] ?? ''),'plan_name'=>str_replace(' ','',$name),'raw_plan_name'=>$name,'price'=>(float)($plan['price'] ?? 0),'network'=>(string)($plan['network'] ?? '')]; }
        return ['status'=>'success','data'=>['bundles'=>$bundles]];
    }
    public static function placeOrder(string $network,string $volume,string $recipient,string $reference=''): array
    {
        if (!Env::get('DATABOSSHUB_API_KEY')) return ['status'=>0,'message'=>'DATABOSSHUB_API_KEY not configured','outcome_unknown'=>false];
        [$http,$data,$error]=self::request('POST','/order',['network'=>strtoupper($network),'data_plan'=>$volume,'beneficiary'=>$recipient],30);
        if ($error) return ['status'=>0,'message'=>$error,'outcome_unknown'=>true]; if ($http>=500) return ['status'=>0,'message'=>"Provider HTTP $http",'outcome_unknown'=>true]; if (!is_array($data)) return ['status'=>0,'message'=>'Invalid provider response','outcome_unknown'=>true];
        if (($data['status'] ?? '')==='success') return ['status'=>1,'message'=>'Order created','order_id'=>(string)($data['data']['reference'] ?? ''),'network'=>$network,'volume'=>$volume,'number'=>$recipient];
        return ['status'=>0,'message'=>self::error($data),'outcome_unknown'=>Provider::placementResponseUncertain($http,$data)];
    }
    public static function getBalance(): array
    {
        [$http,$data,$error]=self::request('GET','/balance',null,10); if ($error) return ['status'=>'error','message'=>$error]; $balance=$data['data']['balance'] ?? null; if ($http<200 || $http>=300 || !is_array($data) || ($data['status'] ?? '')!=='success' || !is_numeric($balance) || !is_finite((float)$balance)) return ['status'=>'error','message'=>'Invalid balance response']; return ['status'=>'success','data'=>['balance'=>(float)$balance]];
    }
    public static function getOrderStatus(string $reference): array
    {
        [$http,$data,$error]=self::request('GET','/order-status?'.http_build_query(['reference'=>trim($reference)])); if ($error) return ['status'=>'error','message'=>$error]; if (!is_array($data) || ($data['status'] ?? '')!=='success') return ['status'=>'error','message'=>self::error($data),'_raw'=>$data]; $inner=is_array($data['data'] ?? null) ? $data['data'] : []; return ['status'=>'success','data'=>['status'=>$inner['status'] ?? '','order_id'=>$reference,'message'=>$inner['message'] ?? '','_raw'=>$data]];
    }
}
