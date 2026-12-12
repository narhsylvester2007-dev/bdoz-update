<?php
declare(strict_types=1);
namespace App\Services;

final class ProviderHttp
{
    public static $transport = null;
    /** Returns HTTP status, parsed JSON and a transport error. */
    public static function request(string $method, string $url, array $headers, ?array $payload = null, int $timeout = 15): array
    {
        try {
            if (self::$transport !== null) return (self::$transport)($method, $url, $headers, $payload, $timeout);
            if (!function_exists('curl_init')) return [0, null, 'cURL is not available'];
            $ch = curl_init($url);
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_CUSTOMREQUEST=>$method, CURLOPT_HTTPHEADER=>$headers, CURLOPT_TIMEOUT=>$timeout, CURLOPT_FOLLOWLOCATION=>false]);
            if ($payload !== null) {
                $form = false; foreach ($headers as $header) if (stripos($header, 'application/x-www-form-urlencoded') !== false) $form = true;
                curl_setopt($ch, CURLOPT_POSTFIELDS, $form ? http_build_query($payload) : json_encode($payload));
            }
            $raw = curl_exec($ch); $error = curl_error($ch); $http = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
            if ($raw === false) return [$http, null, $error ?: 'Provider request failed'];
            return [$http, json_decode((string) $raw, true), null];
        } catch (\Throwable $e) { return [0, null, $e->getMessage()]; }
    }
}
