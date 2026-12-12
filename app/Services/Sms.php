<?php
declare(strict_types=1);
namespace App\Services;
use App\Core\{Env,Settings};
final class Sms
{
    public static function sendSms(string $phone,string $message,string $configKey='sms_provider_delivery'): array
    {
        $provider=strtolower(trim(Settings::get($configKey,'arkesel'))) ?: 'arkesel'; $first=self::sendSmsByProvider($phone,$message,$provider);
        if (($first['status'] ?? '')==='success') return $first;
        foreach (['wigal','arkesel','mnotify'] as $fallback) if ($fallback!==$provider) { $result=self::sendSmsByProvider($phone,$message,$fallback); if (($result['status'] ?? '')==='success') return $result; }
        return $first;
    }
    public static function sendSmsByProvider(string $phone,string $message,string $provider): array
    {
        if ($provider==='mnotify') return Mnotify::sendSms($phone,$message);
        if ($provider!=='wigal') return Arkesel::sendSms($phone,$message);
        $key=trim((string)Env::get('WIGAL_API_KEY','')); $username=trim((string)Env::get('WIGAL_USERNAME',''));
        if (!$key || !$username) return ['status'=>'error','message'=>'WIGAL_API_KEY or WIGAL_USERNAME not configured'];
        $phone=trim($phone); if (str_starts_with($phone,'233') && strlen($phone)===12) $phone='0'.substr($phone,3);
        [$status,$data,$error]=SmsHttp::request((string)Env::get('WIGAL_BASE_URL','https://frogapi.wigal.com.gh/api/v3/sms/send'),['API-KEY: '.$key,'USERNAME: '.$username],['senderid'=>Env::get('WIGAL_SENDER_ID','BestData'),'destinations'=>[['destination'=>$phone,'msgid'=>strtoupper(bin2hex(random_bytes(6)))]],'message'=>$message,'smstype'=>'text']);
        if ($status < 200 || $status >= 300) return ['status'=>'error','message'=>$error ?: ($data['message'] ?? 'Wigal SMS returned HTTP '.$status)];
        return in_array(strtoupper((string)($data['status'] ?? '')),['ACCEPTD','ACCEPTED','SUCCESS'],true)?['status'=>'success']:['status'=>'error','message'=>$data['message'] ?? ($error ?: 'Failed')];
    }
    public static function confirmationMessage(string $network,string $volume,string $recipient,string $reference,string $agentSlug=''): string
    {
        $volume=trim($volume); if (is_numeric($volume)) $volume.='GB';
        $base=rtrim((string)Env::get('APP_URL','https://bestdataofferzone.shop'),'/');
        return "$network $volume has been sent to $recipient. Ref: $reference. Visit: $base".($agentSlug!==''?'/'.$agentSlug:'')." for more. Thank you for choosing ".setting('brand_name').'.';
    }
    public static function sendOrderConfirmation(string $phone,string $network,string $volume,string $recipient,string $reference,string $agentSlug=''): array { return self::sendSms($phone,self::confirmationMessage($network,$volume,$recipient,$reference,$agentSlug)); }
    public static function sendTopupConfirmation(string $phone,float $amount,float $newBalance,string $reference): array { return self::sendSms($phone,sprintf('GHS %.2f has been added to your %s wallet. New balance: GHS %.2f. Ref: %s.',$amount,setting('brand_name'),$newBalance,$reference),'sms_provider_topup'); }
}