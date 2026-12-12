<?php
declare(strict_types=1);
namespace App\Services;
use App\Core\Env;

final class Paystack
{
    public static $transport = null;
    private static function request(string $method,string $path,?array $body=null,int $timeout=20): array
    {
        $secret=trim((string)Env::get('PAYSTACK_SECRET_KEY',''));
        if (!$secret) return ['status'=>false,'message'=>'Paystack secret key is not configured'];
        $url=rtrim((string)Env::get('PAYSTACK_BASE_URL','https://api.paystack.co'),'/').$path;
        $headers=['Authorization: Bearer '.$secret,'Content-Type: application/json','Accept: application/json'];
        try {
            if (self::$transport !== null) return (self::$transport)($method,$url,$headers,$body,$timeout);
            $ch=curl_init($url);curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_CUSTOMREQUEST=>$method,CURLOPT_HTTPHEADER=>$headers,CURLOPT_TIMEOUT=>$timeout,CURLOPT_FOLLOWLOCATION=>false]);
            if ($body!==null) curl_setopt($ch,CURLOPT_POSTFIELDS,json_encode($body));
            $raw=curl_exec($ch);$error=curl_error($ch);$http=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);
            if ($raw===false) return ['status'=>false,'message'=>$error ?: 'Paystack request failed','_http'=>$http];
            $result=json_decode((string)$raw,true);if (!is_array($result)) $result=['status'=>false,'message'=>substr((string)$raw,0,200)];
            $result['_http']=$http;return $result;
        } catch (\Throwable $e) { return ['status'=>false,'message'=>$e->getMessage()]; }
    }
    public static function normalizeLocalPhone(string $phone): string
    {
        $digits=preg_replace('/\D/','',$phone);return strlen($digits)===12 && str_starts_with($digits,'233')?'0'.substr($digits,3):$digits;
    }
    public static function detectMomoProvider(string $phone): ?string
    {
        $phone=self::normalizeLocalPhone($phone);if(strlen($phone)!==10 || $phone[0]!=='0') return null;
        $prefix=substr($phone,0,3);
        if(in_array($prefix,['054','055','059','024','025','053'],true)) return 'mtn';
        if(in_array($prefix,['027','057','026','056'],true)) return 'tgo';
        if(in_array($prefix,['020','050','030'],true)) return 'vod';return null;
    }
    public static function chargeMobileMoney(string $email,int $pesewas,string $reference,string $phone,?string $provider=null): array
    {
        $phone=self::normalizeLocalPhone($phone);$provider=strtolower($provider ?: self::detectMomoProvider($phone) ?: 'mtn');
        if(in_array($provider,['telecel','vodafone','tel'],true)) $provider='vod';
        if(in_array($provider,['airteltigo','at','atl'],true)) $provider='tgo';
        return self::request('POST','/charge',['email'=>$email,'amount'=>(string)$pesewas,'currency'=>'GHS','reference'=>$reference,'mobile_money'=>['phone'=>$phone,'provider'=>$provider]],25);
    }
    public static function submitMobileMoneyOtp(string $reference,string $otp): array { return self::request('POST','/charge/submit_otp',['reference'=>$reference,'otp'=>$otp]); }
    public static function initializeCard(string $email,int $pesewas,string $reference,?string $callback=null): array
    {
        $data=['email'=>$email,'amount'=>(string)$pesewas,'currency'=>'GHS','reference'=>$reference,'channels'=>['card']];if($callback) $data['callback_url']=$callback;
        return self::request('POST','/transaction/initialize',$data);
    }
    public static function verifyTransaction(string $reference,int $timeout=5): array { return self::request('GET','/transaction/verify/'.rawurlencode($reference),null,$timeout); }
    public static function createTransferRecipient(string $name,string $number,string $bankCode): array
    {
        return self::request('POST','/transferrecipient',['type'=>'mobile_money','name'=>$name,'account_number'=>$number,'bank_code'=>$bankCode,'currency'=>'GHS'],30);
    }
    public static function transfer(int $pesewas,string $recipient,string $reference,string $reason): array
    {
        return self::request('POST','/transfer',['source'=>'balance','amount'=>$pesewas,'recipient'=>$recipient,'reason'=>$reason,'reference'=>$reference],30);
    }
    public static function verifySignature(string $body,string $signature): bool
    {
        $secret=trim((string)Env::get('PAYSTACK_SECRET_KEY',''));return $secret!=='' && $signature!=='' && hash_equals(hash_hmac('sha512',$body,$secret),strtolower($signature));
    }
}
