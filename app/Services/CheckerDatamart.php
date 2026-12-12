<?php
declare(strict_types=1);
namespace App\Services;
use App\Core\Env;

final class CheckerDatamart
{
    public static $transport = null;
    private static function request(string $method, string $path, ?array $payload=null): array
    {
        $key=(string)Env::get('DATAMART_API_KEY','');
        if (!$key) return ['status'=>'error','message'=>'DATAMART_API_KEY not configured'];
        $base=rtrim((string)Env::get('DATAMART_CHECKER_URL','https://api.datamartgh.shop/api/checkers'),'/');
        $headers=['Content-Type: application/json','x-api-key: '.$key];
        try {
            if (self::$transport !== null) return (self::$transport)($method,$base.$path,$headers,$payload);
            $ch=curl_init($base.$path);
            curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_CUSTOMREQUEST=>$method,CURLOPT_HTTPHEADER=>$headers,CURLOPT_TIMEOUT=>$method==='POST'?30:15]);
            if ($payload!==null) curl_setopt($ch,CURLOPT_POSTFIELDS,json_encode($payload));
            $body=curl_exec($ch); $error=curl_error($ch); $code=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE); curl_close($ch);
            if ($body===false) return ['status'=>'error','message'=>$error ?: 'Provider request failed','outcome_unknown'=>$method==='POST'];
            $result=json_decode((string)$body,true);
            if (!is_array($result)) return ['status'=>'error','message'=>'Invalid provider response','outcome_unknown'=>$method==='POST'];
            if ($method==='POST' && $code>=500) $result['outcome_unknown']=true;
            return $result;
        } catch (\Throwable $e) { return ['status'=>'error','message'=>$e->getMessage(),'outcome_unknown'=>$method==='POST']; }
    }
    public static function purchase(string $type,string $phone,string $ref): array
    {
        return self::request('POST','/purchase',['checkerType'=>$type,'phoneNumber'=>$phone,'ref'=>$ref,'skipSms'=>false]);
    }
    public static function status(string $reference): array
    {
        return self::request('GET','/order-status/'.rawurlencode($reference));
    }
}
