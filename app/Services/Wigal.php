<?php
declare(strict_types=1);
namespace App\Services;
use App\Core\Env;
final class Wigal
{
    public static function sendSms(string $phone,string $message): array { return Sms::sendSmsByProvider($phone,$message,'wigal'); }
    public static function sendOrderConfirmation(string $phone,string $network,string $volume,string $recipient,string $reference,string $agentSlug=''): array { return self::sendSms($phone,Sms::confirmationMessage($network,$volume,$recipient,$reference,$agentSlug)); }
    public static function sendOrderPlaced(string $phone,string $network,string $volume,string $recipient,string $reference): array { return self::sendSms($phone,"Order placed: $network $volume to $recipient. Ref: $reference. Processing now - ".setting('brand_name').'.'); }
    public static function getBalance(): array
    {
        $key=(string)Env::get('WIGAL_API_KEY',''); $username=(string)Env::get('WIGAL_USERNAME',''); if (!$key || !$username) return ['status'=>'error','message'=>'WIGAL_API_KEY or WIGAL_USERNAME not configured'];
        [$http,$data,$error]=ProviderHttp::request('GET',(string)Env::get('WIGAL_BALANCE_URL','https://frogapi.wigal.com.gh/api/v3/balance'),['API-KEY: '.$key,'USERNAME: '.$username,'Content-Type: application/json'],null,10);
        if ($error) return ['status'=>'error','message'=>$error]; if (!is_array($data)) return ['status'=>'error','message'=>'Invalid provider response']; if (!in_array(strtoupper((string)($data['status'] ?? '')),['SUCCESS','OK'],true)) return ['status'=>'error','message'=>$data['message'] ?? 'Failed'];
        $d=$data['data'] ?? []; $balance=null; foreach ($d['activebundleinvoices'] ?? [] as $invoice) { foreach ($invoice['details'] ?? [] as $detail) if (($detail['service'] ?? '')==='SMS') { $balance=($detail['quantity'] ?? 0)-($detail['used'] ?? 0); break 2; } }
        return ['status'=>'success','sms_balance'=>$balance ?? $d['bundles']['SMS'] ?? 'N/A','cash_balance'=>$d['cashbalance'] ?? 'N/A'];
    }
}
