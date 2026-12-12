<?php
declare(strict_types=1);
namespace App\Services;
use App\Core\Env;
final class BrownDataHub
{
    private static function request(string $method,string $path,?array $payload=null,int $timeout=15): array
    {
        $key=(string)Env::get('BROWNDATAHUB_API_KEY',''); if (!$key) return [0,null,'BROWNDATAHUB_API_KEY not configured'];
        $base=trim((string)Env::get('BROWNDATAHUB_BASE_URL','https://browndatahub.com/api/v1')); if (!preg_match('#^https?://#i',$base)) $base='https://'.$base;
        return ProviderHttp::request($method,rtrim($base,'/').$path,['Authorization: Bearer '.$key,'Content-Type: application/json','Accept: application/json'],$payload,$timeout);
    }
    public static function getBundles(?string $network=null): array
    {
        $mapped=['MTN'=>'MTN','AT'=>'AT','TEL'=>'TELECEL'][strtoupper($network ?? '')] ?? strtoupper($network ?? '');
        [$http,$data,$error]=self::request('GET',$network ? '/plans/'.rawurlencode($mapped) : '/networks');
        if ($error) return ['status'=>'error','message'=>$error]; if (!is_array($data)) return ['status'=>'error','message'=>'Invalid JSON response']; if (($data['status'] ?? '')!=='success') return ['status'=>'error','message'=>$data['message'] ?? 'Failed'];
        $payload=$data['data'] ?? []; if (!is_array($payload)) $payload=[];
        if (!$network) { $networks=[]; foreach ($payload as $key=>$v) if (is_array($v)) $networks[]=['id'=>$v['id'] ?? $key,'network'=>$v['network'] ?? $key,'plan_count'=>$v['plan_count'] ?? 0]; return ['status'=>'success','data'=>['networks'=>$networks]]; }
        $bundles=[]; foreach ($payload as $plan) if (is_array($plan) && ($plan['is_active'] ?? true)) $bundles[]=['plan_id'=>(string)($plan['id'] ?? ''),'plan_name'=>(string)($plan['name'] ?? $plan['volume'] ?? $plan['data_size'] ?? $plan['size'] ?? ''),'price'=>(float)($plan['price'] ?? 0),'network'=>strtoupper($network)];
        if (!$bundles) foreach ($payload as $group) if (is_array($group)) { foreach ($group as $plan) if (is_array($plan) && ($plan['is_active'] ?? true)) { $name=(string)($plan['name'] ?? $plan['volume'] ?? $plan['data_size'] ?? $plan['size'] ?? ''); $price=(float)($plan['price'] ?? 0); if ($name && $price>0) $bundles[]=['plan_id'=>(string)($plan['id'] ?? ''),'plan_name'=>$name,'price'=>$price,'network'=>strtoupper($network)]; } break; }
        return ['status'=>'success','data'=>['bundles'=>$bundles]];
    }
    private static function planId(string $network,string $volume): string
    {
        $bundles=self::getBundles($network)['data']['bundles'] ?? []; foreach ($bundles as $b) if (trim($b['plan_name'])===trim($volume)) return $b['plan_id']; foreach ($bundles as $b) if (trim($b['plan_id'])===trim($volume)) return $b['plan_id']; $n=preg_replace('/[^0-9.]/','',$volume); foreach ($bundles as $b) if ($n!=='' && preg_replace('/[^0-9.]/','',$b['plan_name'])===$n) return $b['plan_id']; return trim($volume);
    }
    public static function placeOrder(string $network,string $volume,string $recipient,string $reference=''): array
    {
        if (!Env::get('BROWNDATAHUB_API_KEY')) return ['status'=>0,'message'=>'BROWNDATAHUB_API_KEY not configured','outcome_unknown'=>false];
        $id=self::planId($network,$volume); $payload=['plan_id'=>ctype_digit($id) ? (int)$id : $id,'number'=>$recipient]; if ($reference) $payload['reference']=$reference;
        [$http,$data,$error]=self::request('POST','/order',$payload,30); if ($error) return ['status'=>0,'message'=>$error,'outcome_unknown'=>true]; if ($http>=500) return ['status'=>0,'message'=>"Provider HTTP $http",'outcome_unknown'=>true]; if (!is_array($data)) return ['status'=>0,'message'=>'Invalid provider response','outcome_unknown'=>true];
        if (($data['status'] ?? '')==='success') return ['status'=>1,'message'=>'Order created','order_id'=>(string)($data['data']['order_id'] ?? $data['data']['reference'] ?? ''),'network'=>$network,'volume'=>$volume,'number'=>$recipient];
        return ['status'=>0,'message'=>$data['message'] ?? 'Order failed','outcome_unknown'=>Provider::placementResponseUncertain($http,$data)];
    }
    public static function getBalance(): array { [$http,$data,$error]=self::request('GET','/balance',null,10); if ($error) return ['status'=>'error','message'=>$error]; $balance=$data['data']['balance'] ?? null; if ($http<200 || $http>=300 || !is_array($data) || ($data['status'] ?? '')!=='success' || !is_numeric($balance) || !is_finite((float)$balance)) return ['status'=>'error','message'=>'Invalid balance response']; return ['status'=>'success','data'=>['balance'=>(float)$balance]]; }
    public static function getOrderStatus(string $id): array { [$http,$data,$error]=self::request('GET','/order/'.rawurlencode($id)); if ($error) return ['status'=>'error','message'=>$error]; if (!is_array($data)) return ['status'=>'error','message'=>'Invalid JSON response','_raw'=>$data]; if (($data['status'] ?? '')!=='success') return ['status'=>'error','message'=>$data['message'] ?? 'Failed','_raw'=>$data]; $inner=$data['data'] ?? []; $status=strtolower((string)($inner['status'] ?? '')); return ['status'=>'success','data'=>['status'=>$status==='delivered' ? 'completed' : $status,'order_id'=>$inner['order_id'] ?? $inner['reference'] ?? $id,'message'=>$inner['api_response'] ?? '','_raw'=>$data]]; }
}
