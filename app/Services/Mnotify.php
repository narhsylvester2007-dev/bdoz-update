<?php
declare(strict_types=1);
namespace App\Services;
use App\Core\Env;
final class Mnotify
{
    public static function sendSms(string|array $phone,string $message): array
    {
        $key=trim((string)Env::get('MNOTIFY_API_KEY','')); if (!$key) return ['status'=>'error','message'=>'MNOTIFY_API_KEY not configured'];
        $url=(string)Env::get('MNOTIFY_BASE_URL','https://api.mnotify.com/api/sms/quick'); $url.=(str_contains($url,'?')?'&':'?').http_build_query(['key'=>$key]);
        [$status,$data,$error]=SmsHttp::request($url,[],['recipient'=>array_map('trim',(array)$phone),'sender'=>Env::get('MNOTIFY_SENDER_ID','BestData'),'message'=>$message,'is_schedule'=>false,'schedule_date'=>'']);
        if (($data['status'] ?? '')==='success' || str_starts_with((string)($data['code'] ?? ''),'200')) return ['status'=>'success','raw_response'=>['status_code'=>$status,'json'=>$data]];
        return ['status'=>'error','message'=>$data['message'] ?? ($error ?: json_encode($data)),'raw_response'=>['status_code'=>$status,'json'=>$data]];
    }
    public static function sendOrderConfirmation(string $phone,string $network,string $volume,string $recipient,string $reference,string $agentSlug=''): array { return self::sendSms($phone,Sms::confirmationMessage($network,$volume,$recipient,$reference,$agentSlug)); }
    public static function sendOrderPlaced(string $phone,string $network,string $volume,string $recipient,string $reference): array { return self::sendSms($phone,"Order placed: $network $volume to $recipient. Ref: $reference. Processing now - BestDataOfferZone."); }
}