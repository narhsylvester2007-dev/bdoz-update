<?php
declare(strict_types=1);
define('BASE_PATH', dirname(__DIR__));
spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'App\\')) {
        $file = BASE_PATH . '/app/' . str_replace('\\', '/', substr($class, 4)) . '.php';
        if (is_file($file)) require $file;
    }
});
use App\Core\{DB, Settings};
use App\Services\{MembershipVerificationException, PmuCatalog, PmuMembership, PmuSettlement, ProviderHttp};
function check(bool $value, string $message): void { if (!$value) throw new RuntimeException($message); }
function fails(callable $fn, string $class): void { try { $fn(); } catch (Throwable $e) { check($e instanceof $class, 'Wrong exception: ' . get_class($e)); return; } throw new RuntimeException('Expected ' . $class); }

putenv('PMU_PARTNER_API_KEY=' . str_repeat('x', 32));
ProviderHttp::$transport = static function ($method, $url, $headers, $payload, $timeout) {
    check($method === 'POST' && $url === PmuMembership::URL && in_array('Authorization: Bearer ' . str_repeat('x', 32), $headers, true), 'verification request');
    check($payload === ['memberId'=>'PMU-1'] && $timeout === 10, 'verification payload');
    return [200, ['eligible'=>true], null];
};
check(PmuMembership::verify(' PMU-1 ') === true, 'eligible');
ProviderHttp::$transport = static fn() => [200, ['eligible'=>false], null];
check(PmuMembership::verify('PMU-1') === false, 'ineligible');
foreach ([[401, ['eligible'=>true], null], [302, ['eligible'=>true], null], [200, ['eligible'=>1], null], [200, [], null], [0, null, 'timeout']] as $response) {
    ProviderHttp::$transport = static fn() => $response;
    fails(static fn() => PmuMembership::verify('PMU-1'), MembershipVerificationException::class);
}
fails(static fn() => PmuMembership::verify(''), InvalidArgumentException::class);
putenv('PMU_PARTNER_API_KEY=');
fails(static fn() => PmuMembership::verify('PMU-1'), MembershipVerificationException::class);

$now = DB::now();
$admin = DB::insert('users', ['username'=>'pmu_admin','email'=>'pmu_admin@example.test','password_hash'=>'x','role'=>'admin','created_at'=>$now]);
foreach ([['1GB','base',4], ['1GB','api',5], ['10GB','base',40], ['10GB','api',50], ['2GB','base',8], ['2GB','api',10]] as [$volume,$type,$price]) {
    DB::insert('bundle_prices', ['owner_id'=>$admin,'network'=>'MTN','volume'=>$volume,'price_type'=>$type,'price'=>$price,'is_active'=>1,'updated_at'=>$now]);
}
$bundle = PmuCatalog::bundle('MTN', '1GB');
check($bundle !== null && $bundle['price'] === 5.0 && $bundle['fee'] === 0.15 && $bundle['charge'] === 5.15, 'catalog price/fee');
check(array_column(PmuCatalog::bundles(), 'volume') === ['1GB','2GB','10GB'], 'numeric sorting');
DB::exec("UPDATE bundle_prices SET price = 3.99 WHERE volume = '1GB' AND price_type = 'api'");
check(PmuCatalog::bundle('MTN', '1GB') === null, 'below cost');
DB::exec("UPDATE bundle_prices SET price = 5, is_active = 0 WHERE volume = '1GB' AND price_type = 'api'");
check(PmuCatalog::bundle('MTN', '1GB') === null, 'inactive');
Settings::set('network_disabled_MTN', '1');
check(PmuCatalog::bundles() === [], 'disabled network');
Settings::set('network_disabled_MTN', '0');

$tx = DB::insert('transactions', ['user_id'=>$admin,'reference'=>'PMUB_TEST','paystack_ref'=>'PMUB_TEST','network'=>'MTN','volume'=>'1GB','recipient'=>'0241234567','amount'=>10,'status'=>'awaiting_payment','price_type'=>'pmu','payment_method'=>'paystack','created_at'=>$now,'updated_at'=>$now]);
DB::insert('pmu_purchases', ['transaction_id'=>$tx,'member_id'=>'PMU-1','charge_pesewas'=>1030,'request_id'=>'test-request','method'=>'card','payment_state'=>'awaiting_payment','created_at'=>$now]);
$calls = 0;
PmuSettlement::$placeOrder = static function () use (&$calls) { $calls++; return ['status'=>1,'order_id'=>'provider-1','provider'=>'elsbee']; };
foreach ([[1000,'GHS'], [1030,'USD'], ['1030','GHS'], [true,'GHS'], [null,'GHS']] as [$amount,$currency]) check(PmuSettlement::settle('PMUB_TEST',$amount,$currency)['status'] === 'error', 'invalid payment accepted');
check($calls === 0, 'invalid payment submitted');
check(PmuSettlement::settle('PMUB_TEST', 1030, 'GHS')['order_status'] === 'pending', 'settlement accepted');
check(PmuSettlement::settle('PMUB_TEST', 1030, 'GHS')['order_status'] === 'pending' && $calls === 1, 'settlement idempotence');
foreach ([[['status'=>0,'outcome_unknown'=>false], 'failed'], [['status'=>0], 'on_hold'], [['status'=>1,'order_id'=>''], 'on_hold']] as [$result,$expected]) {
    DB::update('transactions', ['status'=>'awaiting_payment','datawax_order'=>null], 'id = ?', [$tx]);
    DB::update('pmu_purchases', ['payment_state'=>'awaiting_payment'], 'transaction_id = ?', [$tx]);
    $calls = 0;
    PmuSettlement::$placeOrder = static function () use (&$calls, $result) { $calls++; return $result; };
    check(PmuSettlement::settle('PMUB_TEST', 1030, 'GHS')['order_status'] === $expected, 'provider outcome');
    check(PmuSettlement::settle('PMUB_TEST', 1030, 'GHS')['order_status'] === $expected && $calls === 1, 'no repeat submission');
}
echo "PMU service tests passed\n";
