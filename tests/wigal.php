<?php
declare(strict_types=1);
define('BASE_PATH', dirname(__DIR__));
spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'App\\')) {
        require BASE_PATH . '/app/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    }
});
use App\Services\{ProviderHttp, Sms, Wigal};

function expectWigal(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}
putenv('WIGAL_API_KEY=test');
putenv('WIGAL_USERNAME=test');
$response = [200, ['status'=>'SUCCESS','data'=>['cashBalance'=>0,'bundles'=>['SMS'=>82]]], null];
ProviderHttp::$transport = static function () use (&$response): array { return $response; };
$result = Wigal::getBalance();
expectWigal($result['sms_balance'] === 82 && $result['cash_balance'] === 0, 'Documented balance summary');
$response[1]['data'] = ['activeBundleInvoices'=>[
    ['details'=>[['service'=>'SMS','quantity'=>20,'used'=>5]]],
    ['details'=>[['service'=>'SMS','quantity'=>10,'used'=>2]]],
]];
expectWigal(Wigal::getBalance()['sms_balance'] === 23.0, 'Sum multiple SMS bundles');
$response[0] = 503;
expectWigal(Wigal::getBalance()['status'] === 'error', 'HTTP failures cannot succeed');
$response = [200, ['status'=>'SUCCESS','data'=>null], null];
expectWigal(Wigal::getBalance()['status'] === 'error', 'Reject invalid balance response');
putenv('WIGAL_BASE_URL=data://text/plain,' . rawurlencode('{"status":"ACCEPTD"}'));
expectWigal(Sms::sendSmsByProvider('0241234567', 'Hello', 'wigal')['status'] === 'error', 'SMS requires a successful HTTP response');
echo "Wigal balance tests passed\n";
