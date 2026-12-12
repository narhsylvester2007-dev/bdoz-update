<?php
declare(strict_types=1);
namespace App\Services;
final class SmsHttp
{
    public static function request(string $url, array $headers, ?array $payload = null): array
    {
        $headers[]='Content-Type: application/json';
        $http=['method'=>$payload === null ? 'GET' : 'POST','header'=>implode("\r\n",$headers),'timeout'=>15,'ignore_errors'=>true];
        if ($payload !== null) $http['content']=json_encode($payload);
        try {
            $raw=@file_get_contents($url,false,stream_context_create(['http'=>$http]));
            $code=preg_match('/\s(\d{3})\b/',$http_response_header[0] ?? '',$m)?(int)$m[1]:0;
            $data=json_decode((string)$raw,true);
            return [$code,is_array($data)?$data:[], $raw === false ? 'Request failed' : ''];
        } catch (\Throwable $e) { return [0,[],$e->getMessage()]; }
    }
}