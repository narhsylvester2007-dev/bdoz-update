<?php
declare(strict_types=1);
namespace App\Services;
use App\Core\{DB,Env};
final class PhoneLookup
{
    public static function networkMismatch(string $network, string $phone): ?string
    {
        $digits = preg_replace('/\D/', '', $phone);
        if (strlen($digits) === 12 && str_starts_with($digits, '233')) $digits = '0' . substr($digits, 3);
        if (strlen($digits) !== 10 || $digits[0] !== '0') return null;
        $prefix = substr($digits, 0, 3);
        $detected = null;
        foreach (['MTN'=>['054','055','059','024','025','053'], 'AT'=>['027','057','026','056'], 'TEL'=>['020','050','030']] as $net => $prefixes) {
            if (in_array($prefix, $prefixes, true)) $detected = $net;
        }
        if (!$detected || $detected === strtoupper($network)) return null;
        $names = ['MTN'=>'MTN', 'AT'=>'AirtelTigo', 'TEL'=>'Telecel'];
        return "Number $phone appears to be a {$names[$detected]} number but you selected " . ($names[strtoupper($network)] ?? $network) . '. Please check the number or change the network.';
    }

    public static function lookupName(string $raw, string $network = '', string $ip = ''): array
    {
        $phone = preg_replace('/\D/', '', $raw);
        if (str_starts_with($phone,'233') && strlen($phone)>=12) $phone='0'.substr($phone,3);
        if (str_starts_with($phone,'2330') && strlen($phone)>=13) $phone=substr($phone,3);
        $phone=substr($phone,0,10);
        if (strlen($phone)!==10 || $phone[0]!=='0') return ['success'=>false,'message'=>'need_10_digit_local'];
        if ($ip !== '') {
            $since=gmdate('Y-m-d H:i:s',time()-60);
            DB::exec('DELETE FROM phone_lookup_hits WHERE created_at < ?',[$since]);
            if ((int)DB::val('SELECT COUNT(*) FROM phone_lookup_hits WHERE ip_address = ? AND created_at >= ?',[$ip,$since])>=12) return ['success'=>false,'message'=>'rate_limited'];
            DB::insert('phone_lookup_hits',['ip_address'=>$ip,'created_at'=>DB::now()]);
        }
        $network=strtoupper(trim($network));
        if (in_array($network,['AIRTELTIGO','TIGO','ATL','ATM'],true)) $network='AT';
        if (in_array($network,['TELECEL','VODAFONE','VOD','VDF'],true)) $network='TEL';
        if (!in_array($network,['MTN','AT','TEL'],true)) {
            $prefix=substr($phone,0,3);
            $network=in_array($prefix,['024','025','053','054','055','059'],true) ? 'MTN' : (in_array($prefix,['020','050'],true) ? 'TEL' : (in_array($prefix,['026','027','056','057'],true) ? 'AT' : ''));
        }
        if ($network==='') return ['success'=>false,'message'=>'unknown_prefix'];
        $key=$phone.':'.$network;
        $cached=DB::one('SELECT payload FROM phone_lookup_cache WHERE cache_key = ? AND expires_at > ?',[$key,DB::now()]);
        if ($cached) { $data=json_decode($cached['payload'],true); if (is_array($data)) return $data; }
        $secret=trim((string)Env::get('PAYSTACK_SECRET_KEY','')); if ($secret==='') return ['success'=>false,'message'=>'missing_PAYSTACK_SECRET_KEY'];
        $codes=['MTN'=>['MTN','mtn'],'AT'=>['ATL','ATM','atl'],'TEL'=>['VOD','VDF','vod']]; $err=null;
        foreach ($codes[$network] as $code) foreach ([$phone,'233'.substr($phone,1)] as $account) {
            $url=(string)Env::get('PAYSTACK_RESOLVE_URL','https://api.paystack.co/bank/resolve');
            $url.=(str_contains($url,'?')?'&':'?').http_build_query(['account_number'=>$account,'bank_code'=>$code]);
            $ctx=stream_context_create(['http'=>['header'=>"Authorization: Bearer $secret\r\n",'timeout'=>8,'ignore_errors'=>true]]);
            try {
                $response=@file_get_contents($url,false,$ctx); $data=json_decode((string)$response,true);
                if (!is_array($data)) { $err='paystack_http_'.(preg_match('/\s(\d{3})\b/',$http_response_header[0] ?? '',$m)?$m[1]:'0'); continue; }
                if (!empty($data['status']) && !empty($data['data']['account_name'])) {
                    $result=['success'=>true,'name'=>trim((string)$data['data']['account_name']),'network'=>strtolower($network),'source'=>'paystack'];
                    DB::exec('DELETE FROM phone_lookup_cache WHERE cache_key = ?',[$key]);
                    DB::insert('phone_lookup_cache',['cache_key'=>$key,'payload'=>json_encode($result),'expires_at'=>gmdate('Y-m-d H:i:s',time()+1800)]);
                    return $result;
                }
                $err=$data['message'] ?? 'not_resolved';
            } catch (\Throwable $e) { $err=(new \ReflectionClass($e))->getShortName(); }
        }
        return ['success'=>false,'message'=>$err ?: 'not_resolved'];
    }
}