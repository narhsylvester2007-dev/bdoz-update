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
        if ($error) return ['status'=>'error','message'=>$error];
        if ($http < 200 || $http >= 300) return ['status'=>'error','message'=>'Wigal balance returned HTTP '.$http];
        if (!is_array($data)) return ['status'=>'error','message'=>'Invalid provider response'];
        if (!in_array(strtoupper((string)($data['status'] ?? '')),['SUCCESS','OK'],true)) return ['status'=>'error','message'=>$data['message'] ?? 'Failed'];
        if (!is_array($data['data'] ?? null)) return ['status'=>'error','message'=>'Invalid provider response'];
        $d=$data['data'];
        $bundles=is_array($d['bundles'] ?? null) ? $d['bundles'] : [];
        $balance=$bundles['SMS'] ?? $bundles['sms'] ?? null;
        if (!is_numeric($balance)) $balance=null;
        if ($balance === null) {
            $invoices=$d['activebundleinvoices'] ?? $d['activeBundleInvoices'] ?? [];
            foreach (is_array($invoices) ? $invoices : [] as $invoice) {
                foreach (is_array($invoice['details'] ?? null) ? $invoice['details'] : [] as $detail) {
                    if (strtoupper((string)($detail['service'] ?? ''))==='SMS' && is_numeric($detail['quantity'] ?? null) && is_numeric($detail['used'] ?? 0)) {
                        $balance=($balance ?? 0)+max(0,(float)$detail['quantity']-(float)($detail['used'] ?? 0));
                    }
                }
            }
        }
        return ['status'=>'success','sms_balance'=>$balance ?? 'N/A','cash_balance'=>$d['cashbalance'] ?? $d['cashBalance'] ?? 'N/A'];
    }
}
