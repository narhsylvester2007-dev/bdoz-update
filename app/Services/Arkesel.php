<?php
declare(strict_types=1);
namespace App\Services;
use App\Core\Env;
final class Arkesel
{
    public static function sendSms(string $phone,string $message): array
    {
        $key=trim((string)Env::get('ARKESEL_API_KEY','')); if (!$key) return ['status'=>'error','message'=>'ARKESEL_API_KEY not configured'];
        $phone=trim($phone); if (str_starts_with($phone,'0') && strlen($phone)===10) $phone='233'.substr($phone,1);
        [$status,$data,$error]=SmsHttp::request((string)Env::get('ARKESEL_BASE_URL','https://sms.arkesel.com/api/v2/sms/send'),['api-key: '.$key],['sender'=>Env::get('ARKESEL_SENDER_ID','BestData'),'message'=>$message,'recipients'=>[$phone]]);
        return ($data['status'] ?? '')==='success' ? ['status'=>'success'] : ['status'=>'error','message'=>$data['message'] ?? ($error ?: 'Failed')];
    }
    public static function getBalance(): array
    {
        $key=trim((string)Env::get('ARKESEL_API_KEY','')); if (!$key) return ['status'=>'error','message'=>'ARKESEL_API_KEY not configured'];
        [$status,$data,$error]=SmsHttp::request((string)Env::get('ARKESEL_BALANCE_URL','https://sms.arkesel.com/api/v2/clients/balance-details'),['api-key: '.$key]);
        return ($data['status'] ?? '')==='success' ? ['status'=>'success','sms_balance'=>$data['data']['sms_balance'] ?? 'N/A','main_balance'=>$data['data']['main_balance'] ?? 'N/A'] : ['status'=>'error','message'=>$data['message'] ?? ($error ?: 'Failed')];
    }
    public static function sendOrderConfirmation(string $phone,string $network,string $volume,string $recipient,string $reference,string $agentSlug=''): array { return self::sendSms($phone,Sms::confirmationMessage($network,$volume,$recipient,$reference,$agentSlug)); }
    public static function sendOrderPlaced(string $phone,string $network,string $volume,string $recipient,string $reference): array { return self::sendSms($phone,"Order placed: $network $volume to $recipient. Ref: $reference. Processing now - Best Data Offer Zone."); }
}