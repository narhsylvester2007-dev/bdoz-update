<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/Services/ProviderHttp.php';

use App\Services\ProviderHttp;

$file = tempnam(sys_get_temp_dir(), 'bdoz_provider_');
if ($file === false) throw new RuntimeException('Unable to create test fixture');
try {
    if (file_put_contents($file, '{"status":"success","data":{"balance":12}}') === false) {
        throw new RuntimeException('Unable to write test fixture');
    }
    $path = str_replace('\\', '/', $file);
    $url = 'file://' . (str_starts_with($path, '/') ? '' : '/') . $path;
    set_error_handler(static function (int $number, string $message, string $file, int $line): bool {
        throw new ErrorException($message, 0, $number, $file, $line);
    });
    try {
        [$status, $data, $error] = ProviderHttp::request('GET', $url, []);
    } finally {
        restore_error_handler();
    }
    if ($status !== 0 || $error !== null || ($data['data']['balance'] ?? null) !== 12) {
        throw new RuntimeException('Provider cURL request failed: ' . ($error ?? 'unexpected response'));
    }
    echo "Provider HTTP cURL test passed\n";
} finally {
    if (!unlink($file)) fwrite(STDERR, "Unable to remove test fixture\n");
}
