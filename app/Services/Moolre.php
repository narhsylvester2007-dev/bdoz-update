<?php
declare(strict_types=1);
namespace App\Services;
use App\Core\Env;

final class Moolre
{
    public static $transport = null;
    private static function config(): array
    {
        $mode=strtolower((string)Env::get('MOOLRE_MODE','live'));
        return ['user'=>Env::get('MOOLRE_API_USER') ?: Env::get('MOOLRE_USERNAME',''),'key'=>Env::get('MOOLRE_API_KEY') ?: Env::get('MOOLRE_PRIVATE_API_KEY',''),'pubkey'=>Env::get('MOOLRE_API_PUBKEY') ?: Env::get('MOOLRE_PUBLIC_API_KEY',''),'account'=>Env::get('MOOLRE_ACCOUNT_NUMBER',''),'base'=>rtrim((string)Env::get('MOOLRE_BASE_URL',$mode==='sandbox'?'https://sandbox.moolre.com':'https://api.moolre.com'),'/')];
    }
    private static function request(string $path,array $payload=[],bool $private=false): array
    {
        $c=self::config();$key=$private?$c['key']:$c['pubkey'];if(!$c['user'] || !$key || !$c['account']) return ['status'=>0,'message'=>'Moolre credentials are not configured','_http'=>0];
        $headers=['Content-Type: application/json','Accept: application/json','X-API-USER: '.$c['user'],($private?'X-API-KEY: ':'X-API-PUBKEY: ').$key];$url=$c['base'].$path;
        try {
            if(self::$transport!==null) return (self::$transport)('POST',$url,$headers,$payload,30);
            $ch=curl_init($url);curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_POST=>true,CURLOPT_HTTPHEADER=>$headers,CURLOPT_POSTFIELDS=>json_encode($payload),CURLOPT_TIMEOUT=>30]);
            $body=curl_exec($ch);$error=curl_error($ch);$http=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);
            if($body===false) return ['status'=>0,'message'=>$error ?: 'Moolre request failed','_http'=>$http];
            $data=json_decode((string)$body,true);if(!is_array($data)) return ['status'=>0,'message'=>'Invalid JSON response: '.substr((string)$body,0,100),'_http'=>$http];
            $data['_http']=$http;return $data;
        } catch(\Throwable $e) { return ['status'=>0,'message'=>$e->getMessage(),'_http'=>0]; }
    }
    private static function paymentUrl(array $data): string
    {
        foreach(['payment_url','paymentLink','link','url','redirect','callback'] as $key) if(!empty($data[$key]) && is_string($data[$key])) return $data[$key];
        return isset($data['data']) && is_array($data['data']) ? self::paymentUrl($data['data']) : '';
    }
    private static function success(array $data): bool { return ($data['status'] ?? null)===1 || ($data['status'] ?? null)==='success'; }
    public static function initiatePayment(string $payer,string $amount='1.00',string $currency='GHS',string $externalref='ORDER-1001',string $reference='Test transaction'): array
    {
        $c=self::config();return self::request('/open/transact/payment',['type'=>1,'channel'=>'1','currency'=>$currency,'payer'=>$payer,'amount'=>$amount,'externalref'=>$externalref,'otpcode'=>'','reference'=>$reference,'sessionid'=>'','accountnumber'=>$c['account']],true);
    }
    public static function createPaymentId(string $phone,string $name='',string $currency='GHS',string $externalref='ORDER-1001'): array
    {
        $c=self::config();return self::request('/open/account/create',['type'=>2,'phone'=>$phone,'name'=>$name,'currency'=>$currency,'externalref'=>$externalref,'accountnumber'=>$c['account']]);
    }
    public static function createBankAccountNumber(string $currency, float $amount, string $firstName, string $lastName, string $phone, string $email, string $uref): array
    {
        $c=self::config();return self::request('/open/account/create',['type'=>9,'currency'=>$currency,'amount'=>$amount,'firstname'=>$firstName,'lastname'=>$lastName,'phone'=>$phone,'email'=>$email,'uref'=>$uref,'accountnumber'=>$c['account']]);
    }
    public static function createPaymentLink(float|string $amount,string $reference,string $email,?string $callback=null,?array $metadata=null,?string $payer=null,string $channel='13',string $currency='GHS'): array
    {
        $c=self::config();$ref=substr(trim(preg_replace('/[^A-Za-z0-9-]/','-',$reference),'-'),0,40) ?: 'ORDER';$amount=is_numeric($amount)?number_format((float)$amount,2,'.',''):(string)$amount;$payer=trim($payer ?: $email ?: 'customer@example.com');
        $data=['type'=>1,'channel'=>$channel,'currency'=>$currency,'amount'=>$amount,'payer'=>$payer,'externalref'=>$ref,'accountnumber'=>$c['account']];if($callback){$data['callback']=$callback;$data['redirect']=$callback;}if($metadata)$data['metadata']=$metadata;
        $result=self::request('/open/transact/payment',$data);
        if(self::success($result)) return ['status'=>1,'message'=>$result['message'] ?? 'Payment initiated','data'=>$result['data'] ?? $result,'payment_url'=>self::paymentUrl($result)];
        if(($result['_http'] ?? 0)===0) return $result;
        $result=self::request('/embed/link',['type'=>1,'amount'=>$amount,'email'=>$payer,'externalref'=>$ref,'callback'=>$callback,'redirect'=>$callback,'currency'=>$currency,'accountnumber'=>$c['account']]);
        return ['status'=>self::success($result)?1:0,'message'=>$result['message'] ?? $result['msg'] ?? 'Payment initiated','data'=>$result['data'] ?? $result,'payment_url'=>self::paymentUrl($result)];
    }
    public static function paymentStatus(string $reference): array
    {
        $c=self::config();return self::request('/open/transact/status',['type'=>1,'idtype'=>'externalref','id'=>$reference,'accountnumber'=>$c['account']]);
    }
    public static function verifyTransaction(string $reference): array
    {
        $result=self::paymentStatus($reference);if(self::success($result)) return ['status'=>1,'message'=>$result['message'] ?? 'Transaction verified','data'=>$result['data'] ?? []];return ['status'=>0,'message'=>$result['message'] ?? $result['msg'] ?? 'Failed to verify transaction'];
    }
    public static function getBalance(): array
    {
        $data=self::request('/open/wallet-balance');return self::success($data)?['status'=>'success','data'=>['balance'=>(float)($data['data']['balance'] ?? 0)]]:['status'=>'error','message'=>$data['message'] ?? $data['msg'] ?? 'Failed to get balance'];
    }
}
