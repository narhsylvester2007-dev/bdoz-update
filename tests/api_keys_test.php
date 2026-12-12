<?php
declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));
spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'App\\')) {
        $file = BASE_PATH . '/app/' . str_replace('\\', '/', substr($class, 4)) . '.php';
        if (is_file($file)) require $file;
    }
});

use App\Core\{App, Auth, DB, Request, Session, Settings};
use App\Services\ProviderHttp;

$name = 'api_keys_test_' . bin2hex(random_bytes(16)) . '.sqlite';
$database = BASE_PATH . '/storage/' . $name;
register_shutdown_function(static function () use ($database): void {
    $pdo = new ReflectionProperty(DB::class, 'pdo');
    $pdo->setAccessible(true);
    $pdo->setValue(null, null);
    if (is_file($database) && !unlink($database)) {
        fwrite(STDERR, "Could not remove test database: $database\n");
    }
});
putenv('DATABASE_URL=sqlite:///storage/' . $name);
$_SERVER['HTTP_HOST'] = 'localhost';
exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(BASE_PATH . '/bin/migrate.php') . ' 2>&1', $output, $status);
if ($status !== 0) throw new RuntimeException(implode("\n", $output));

function check(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

function request(string $method, string $path, array $post = [], array $headers = []): \App\Core\Response
{
    return App::$router->dispatch(new Request($method, $path, [], $post, [], $headers + $_SERVER));
}

try {
    App::boot();
    $ids = [];
    foreach (['first', 'second'] as $name) {
        $ids[] = DB::insert('users', [
            'username' => $name, 'email' => $name . '@example.test',
            'password_hash' => password_hash('password', PASSWORD_BCRYPT),
            'role' => 'agent', 'is_active' => 1, 'is_approved' => 1,
            'api_key' => bin2hex(random_bytes(32)), 'created_at' => DB::now(),
        ]);
    }
    $guest = request('POST', '/api-key/regenerate');
    check($guest->status === 302 && ($guest->headers['Location'] ?? '') === '/landing', 'Guest must not regenerate keys');

    Auth::login(DB::one('SELECT * FROM users WHERE id = ?', [$ids[0]]));
    $original = DB::val('SELECT api_key FROM users WHERE id = ?', [$ids[0]]);
    $other = DB::val('SELECT api_key FROM users WHERE id = ?', [$ids[1]]);
    $response = request('POST', '/api-key/regenerate', [], ['HTTP_ACCEPT' => 'application/json']);
    check($response->status === 400 && DB::val('SELECT api_key FROM users WHERE id = ?', [$ids[0]]) === $original, 'CSRF must block key rotation');

    $csrf = Session::csrfToken();
    $response = request('POST', '/api-key/regenerate', ['_csrf' => $csrf], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
    $body = json_decode($response->body, true);
    $key = DB::val('SELECT api_key FROM users WHERE id = ?', [$ids[0]]);
    check($response->status === 200 && ($body['status'] ?? null) === 1 && ($body['api_key'] ?? '') === $key && $key !== $original && strlen($key) === 64, 'Key rotation must return and save a new key');
    check(($response->headers['Cache-Control'] ?? '') === 'no-store' && DB::val('SELECT api_key FROM users WHERE id = ?', [$ids[1]]) === $other, 'Rotation must not affect other users or permit caching');

    request('POST', '/api-key/webhook', ['_csrf' => $csrf, 'webhook_url' => 'ftp://invalid.test']);
    check(DB::val('SELECT webhook_url FROM users WHERE id = ?', [$ids[0]]) === null, 'Invalid URL must not be saved');
    parse_str('_csrf=' . $csrf . '&webhook_url=https%3A%2F%2Fexample.test%2Fhook&order.failed=1', $form);
    request('POST', '/api-key/webhook', $form);
    $user = DB::one('SELECT * FROM users WHERE id = ?', [$ids[0]]);
    check($user['webhook_url'] === 'https://example.test/hook' && $user['webhook_events'] === 'order.failed' && strlen($user['webhook_secret']) === 64, 'Saving webhook must generate a secret and preserve selected events');
    $secret = $user['webhook_secret'];
    request('POST', '/api-key/webhook', ['_csrf' => $csrf, 'webhook_url' => 'https://example.test/new']);
    $user = DB::one('SELECT * FROM users WHERE id = ?', [$ids[0]]);
    check($user['webhook_secret'] === $secret && $user['webhook_events'] === 'order.completed', 'Editing webhook must preserve secret and apply default event');

    $page = request('GET', '/api-docs');
    check($page->status === 200 && str_contains($page->body, $key) && str_contains($page->body, $secret) && str_contains($page->body, $csrf), 'Documentation must display current key, secret, and CSRF fields');
    check(($page->headers['Cache-Control'] ?? '') === 'no-store', 'Documentation must not be cached');
    request('POST', '/api-key/webhook-secret/regenerate', ['_csrf' => $csrf]);
    check(DB::val('SELECT webhook_secret FROM users WHERE id = ?', [$ids[0]]) !== $secret, 'Secret must rotate');
    request('POST', '/api-key/webhook', ['_csrf' => $csrf, 'webhook_url' => '']);
    check(DB::val('SELECT webhook_url FROM users WHERE id = ?', [$ids[0]]) === null, 'Webhook URL must be removable');

    DB::update('users', ['phone' => '0241111111'], 'id = ?', [$ids[0]]);
    DB::update('users', ['phone' => '0242222222'], 'id = ?', [$ids[1]]);
    DB::insert('wallets', ['user_id' => $ids[0], 'balance' => 12.5, 'commission_balance' => 3, 'updated_at' => DB::now()]);
    DB::insert('wallets', ['user_id' => $ids[1], 'balance' => 99, 'updated_at' => DB::now()]);
    $unauthorized = request('GET', '/api/v1/balance');
    check($unauthorized->status === 401, 'API must require a key even with an active session');
    check(request('GET', '/api/v1/balance', [], ['HTTP_X_API_KEY' => $original])->status === 401, 'Rotated API keys must stop working');
    $headers = ['HTTP_X_API_KEY' => $key];
    $balance = request('GET', '/api/v1/balance', [], $headers);
    $data = json_decode($balance->body, true);
    check($balance->status === 200 && $data['top_up_balance'] == 12.5 && $data['commission_balance'] == 3, 'API balance must belong to key owner');
    check(request('GET', '/api/v1/balance/+233241111111', [], $headers)->status === 200, 'API must normalize own phone');
    check(request('GET', '/api/v1/balance/0242222222', [], $headers)->status === 404, 'API must not disclose another user balance');
    $queryRequest = new Request('GET', '/api/v1/user', ['api_key' => $key], [], [], $_SERVER);
    $info = json_decode(App::$router->dispatch($queryRequest)->body, true);
    check(($info['username'] ?? '') === 'first', 'Query-string key must authenticate');
    $admin = DB::insert('users', [
        'username' => 'admin', 'email' => 'admin@example.test', 'password_hash' => 'unused',
        'role' => 'admin', 'is_active' => 1, 'is_approved' => 1, 'created_at' => DB::now(),
    ]);
    foreach ([['1GB', 'api', 10, 1], ['2GB', 'api', 20, 0], ['3GB', 'customer', 30, 1]] as [$volume, $tier, $price, $active]) {
        DB::insert('bundle_prices', ['owner_id' => $admin, 'network' => 'MTN', 'volume' => $volume, 'price_type' => $tier, 'price' => $price, 'is_active' => $active, 'updated_at' => DB::now()]);
    }
    $bundles = json_decode(request('GET', '/api/v1/bundles', [], $headers)->body, true);
    check(count($bundles['bundles']) === 1 && $bundles['bundles'][0]['volume'] === '1GB' && $bundles['bundles'][0]['price'] == 10, 'API must return only active API-tier bundles');
    DB::insert('checker_prices', ['checker_type' => 'BECE', 'price' => 15, 'is_active' => 1, 'updated_at' => DB::now()]);
    $prices = json_decode(request('GET', '/api/v1/checker/prices', [], $headers)->body, true);
    check($prices['prices'][0]['type'] === 'BECE' && $prices['prices'][0]['price'] == 15, 'API must return active checker prices');
    Settings::set('smm_service_42', '42|12|Followers|instagram|10|5000');
    $services = json_decode(request('GET', '/api/v1/smm/services', [], $headers)->body, true);
    check($services['services'][0]['service_id'] === '42', 'API must expose configured SMM services');
    foreach ($ids as $id) {
        DB::insert('transactions', [
            'user_id' => $id, 'reference' => 'TEST_' . $id, 'network' => 'MTN', 'volume' => '1GB',
            'recipient' => '0241111111', 'amount' => 10, 'status' => 'pending', 'created_at' => DB::now(), 'updated_at' => DB::now(),
        ]);
    }
    $transactions = json_decode(request('GET', '/api/v1/transactions', [], $headers)->body, true);
    check(count($transactions['transactions']) === 1 && $transactions['transactions'][0]['reference'] === 'TEST_' . $ids[0], 'API transactions must be scoped to key owner');
    $networks = json_decode(request('GET', '/api/v1/networks', [], $headers)->body, true);
    check(count($networks['networks']) === 3 && $networks['networks'][1]['slug'] === 'AT', 'API must return network mapping');
    DB::exec('UPDATE wallets SET balance = 100 WHERE user_id = ?', [$ids[0]]);
    putenv('ELSBEE_API_KEY=mock-key');
    $providerOutcome = 'success';
    $submissions = 0;
    ProviderHttp::$transport = static function (string $method, string $url, array $headers, ?array $payload, int $timeout) use (&$providerOutcome, &$submissions, $ids): array {
        if ($method === 'GET' && str_contains($url, '/plans')) {
            return [200, ['status' => 'success', 'data' => [['id' => 'plan1', 'size' => '1GB', 'network' => 'MTN']]], null];
        }
        if ($method === 'GET') return [200, ['success' => true, 'data' => ['status' => 'processing']], null];
        $submissions++;
        if ($providerOutcome === 'success') return [200, ['success' => true, 'order_id' => 'provider-1'], null];
        if ($providerOutcome === 'missing-wallet') {
            DB::exec('DELETE FROM wallets WHERE user_id = ?', [$ids[0]]);
            return [400, ['success' => false, 'message' => 'Unavailable'], null];
        }
        if ($providerOutcome === 'rejected') return [400, ['success' => false, 'message' => 'Unavailable'], null];
        return [0, null, 'Timed out'];
    };
    $post = ['network' => 'MTN', 'volume' => '1GB', 'customer_number' => '0243333333'];
    check(request('POST', '/api/v1/buy', $post)->status === 401, 'API purchases must require a key');
    $invalid = request('POST', '/api/v1/buy', ['network' => 'MTN', 'volume' => '1GB', 'customer_number' => '0203333333'], $headers);
    check($invalid->status === 400 && $submissions === 0, 'API must reject mismatched networks');
    $placed = request('POST', '/api/v1/buy', $post, $headers);
    $placedBody = json_decode($placed->body, true);
    check($placed->status === 200 && ($placedBody['status'] ?? 0) === 1 && DB::val('SELECT balance FROM wallets WHERE user_id = ?', [$ids[0]]) == 90 && $submissions === 1, 'Successful purchase must debit once');
    check(request('POST', '/api/v1/buy', $post, $headers)->status === 400 && $submissions === 1, 'Active duplicate must not be submitted');
    $status = request('GET', '/api/v1/order/' . $placedBody['reference'], [], $headers);
    check((json_decode($status->body, true)['order_status'] ?? '') === 'processing', 'Order status must refresh the owned order');
    check(request('GET', '/api/v1/order/TEST_' . $ids[1], [], $headers)->status === 404, 'Order status must not reveal other users orders');
    $providerOutcome = 'rejected';
    $post['customer_number'] = '0244444444';
    check(request('POST', '/api/v1/buy', $post, $headers)->status === 400 && DB::val('SELECT balance FROM wallets WHERE user_id = ?', [$ids[0]]) == 90, 'Definite provider rejection must refund');
    $providerOutcome = 'unknown';
    $alias = ['operator' => 'MTN', 'bundleCode' => '1GB', 'msisdn' => '0245555555'];
    $uncertain = request('POST', '/api/v1/order', $alias, $headers);
    $uncertainRef = json_decode($uncertain->body, true)['reference'] ?? '';
    check($uncertain->status === 202 && DB::val('SELECT balance FROM wallets WHERE user_id = ?', [$ids[0]]) == 80 && DB::val('SELECT status FROM transactions WHERE reference = ?', [$uncertainRef]) === 'on_hold', 'Uncertain provider response must remain charged and on hold');
    $providerOutcome = 'missing-wallet';
    $post['customer_number'] = '0246666666';
    $refundFailed = false;
    try {
        request('POST', '/api/v1/buy', $post, $headers);
    } catch (RuntimeException $e) {
        $refundFailed = str_contains($e->getMessage(), 'wallet not found');
    }
    check($refundFailed && DB::val('SELECT status FROM transactions WHERE recipient = ?', ['0246666666']) === 'on_hold', 'Missing refund wallet must roll back failure state');
    DB::insert('wallets', ['user_id' => $ids[0], 'balance' => 70, 'updated_at' => DB::now()]);
    for ($i = (int) DB::val('SELECT COUNT(*) FROM api_order_hits WHERE user_id = ?', [$ids[0]]); $i < 60; $i++) {
        DB::insert('api_order_hits', ['user_id' => $ids[0], 'created_at' => DB::now()]);
    }
    check(request('POST', '/api/v1/buy', $post, $headers)->status === 429, 'Order rate limit must be enforced');
    ProviderHttp::$transport = null;
    DB::update('users', ['is_active' => 0], 'id = ?', [$ids[0]]);
    check(request('GET', '/api/v1/user', [], $headers)->status === 401, 'Inactive users must not authenticate');
    echo "API key and API order tests passed\n";
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}
