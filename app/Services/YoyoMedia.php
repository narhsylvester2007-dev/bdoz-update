<?php
declare(strict_types=1);
namespace App\Services;
use App\Core\Env;

final class YoyoMedia
{
    public static $transport = null;
    private static function post(array $data): array
    {
        $key=trim((string)Env::get('YOYOMEDIA_API_KEY',''));
        if ($key==='') return ['error'=>'YoyoMedia API key is not configured'];
        $data['key']=$key;
        $url=(string)Env::get('YOYOMEDIA_API_URL','https://yoyomedia.in/api/v2');
        try {
            if (self::$transport !== null) return (self::$transport)($url,$data,30);
            $ch=curl_init($url); curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>http_build_query($data),CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>30,CURLOPT_FOLLOWLOCATION=>false]);
            $raw=curl_exec($ch); $error=curl_error($ch); curl_close($ch);
            if ($raw===false) return ['error'=>$error ?: 'Provider request failed'];
            $result=json_decode((string)$raw,true);
            return is_array($result) ? $result : ['error'=>'Unexpected response from provider'];
        } catch (\Throwable $e) { return ['error'=>$e->getMessage()]; }
    }
    public static function getServices(): array { $d=self::post(['action'=>'services']); return array_is_list($d) ? ['status'=>'success','data'=>$d] : ['status'=>'error','message'=>$d['error'] ?? 'Unexpected response']; }
    public static function placeOrder(string $serviceId,int $quantity,string $link=''): array
    {
        $p=['action'=>'add','service'=>$serviceId,'quantity'=>(string)$quantity]; if ($link!=='') $p['link']=$link; $d=self::post($p);
        return isset($d['order']) ? ['status'=>'success','order_id'=>(string)$d['order']] : ['status'=>'error','message'=>(string)($d['error'] ?? 'Unexpected response from provider')];
    }
    public static function getOrderStatus(string $orderId): array
    {
        $d=self::post(['action'=>'status','order'=>$orderId]); if (isset($d['error'])) return ['status'=>'error','message'=>$d['error']];
        $raw=strtolower((string)($d['status'] ?? '')); $map=['pending'=>'pending','in progress'=>'processing','processing'=>'processing','completed'=>'completed','partial'=>'completed','canceled'=>'failed','cancelled'=>'failed','fail'=>'failed','failed'=>'failed'];
        return ['status'=>'success','data'=>['status'=>$map[$raw] ?? 'pending','raw_status'=>$raw,'charge'=>$d['charge'] ?? '0','start_count'=>$d['start_count'] ?? '0','remains'=>$d['remains'] ?? '0','currency'=>$d['currency'] ?? 'USD']];
    }
}
