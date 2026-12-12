<?php
declare(strict_types=1);
namespace App\Services;
use App\Core\Env;
final class WithdrawalDatamart
{
    public static $transport=null;
    public static function send(float $amount,string $phone,string $network,string $ref,string $name): array
    {
        $key=(string)Env::get('DATAMART_API_KEY','');$secret=(string)Env::get('DATAMART_SIGNING_SECRET','');
        if (!$key || !$secret) return ['status'=>'error','message'=>'DataMart withdrawal credentials not configured','definitive'=>true];
        $network=['AT'=>'AIRTELTIGO','TEL'=>'TELECEL'][$network] ?? $network;
        $data=['amount'=>$amount,'phoneNumber'=>$phone,'network'=>$network,'clientRef'=>$ref,'recipientName'=>$name];$body=json_encode($data,JSON_UNESCAPED_SLASHES);$path='/api/developer/v1/withdrawals';$ts=(string)(int)(microtime(true)*1000);$sig=hash_hmac('sha256',$ts.'.POST.'.$path.'.'.$body,$secret);
        $url=rtrim((string)Env::get('DATAMART_BASE_URL','https://api.datamartgh.shop'),'/').$path;
        $headers=['Content-Type: application/json','X-API-Key: '.$key,'X-Idempotency-Key: '.$ref,'X-Signature: '.$sig,'X-Timestamp: '.$ts];
        try {
            if(self::$transport!==null) return (self::$transport)('POST',$url,$headers,$data);
            $ch=curl_init($url);curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_POST=>true,CURLOPT_HTTPHEADER=>$headers,CURLOPT_POSTFIELDS=>$body,CURLOPT_TIMEOUT=>30]);$raw=curl_exec($ch);$error=curl_error($ch);$http=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);
            if($raw===false) return ['status'=>'error','message'=>$error ?: 'Request failed','definitive'=>false];
            $out=json_decode((string)$raw,true);if(!is_array($out)) return ['status'=>'error','message'=>'Invalid DataMart response','definitive'=>false];
            $out['definitive']=$http>=400 && $http<500;return $out;
        } catch(\Throwable $e) { return ['status'=>'error','message'=>$e->getMessage(),'definitive'=>false]; }
    }
}
